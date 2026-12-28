<?php

namespace App\Jobs;

use App\Jobs\Concerns\CountsAgainstItsCommit;
use App\Services\Deployments;
use App\Services\ExtractionRequests;
use App\Services\ExtractorFingerprint;
use App\Services\GameDataReleases;
use App\Services\RawPatchBackups;
use App\Support\GameDataProgress;
use App\Support\GameEra;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * Stages a newly detected patch next to the live data, then asks CI to validate it. Runs
 * in the extraction service, never in the web app.
 *
 * The extractor pipeline (`npm run refresh:data`) runs with the detected version
 * and DATA_OUT pointed at releases/<version>.staging, so the live release behind
 * the `current` symlink is never touched. It reuses the raw files of the patch
 * already downloaded or backed up ({@see RawPatchBackups}), and a job of its own
 * backs them up once the queue has nothing more urgent. On success the staging dir becomes a new
 * release (releases/<version>-<time>) and is packed into a tarball for CI to
 * download. {@see TriggerContractRun} then warms its caches, so no web request meets
 * them cold, and has CI validate it: a job of its own, so a failure there never
 * repeats the extraction. The site gets the release by a deploy, only once CI passed
 * it. Source of truth: GGPK only.
 *
 * Re-dispatching for a version already staged by this deploy's extractor skips the
 * extraction and only re-triggers the CI validation of its newest release, so the
 * watcher can safely nudge a release that never went live (a lost dispatch, a failed
 * run fixed later). A release of another extractor is never reused, and force re-runs
 * the extraction in any case. Even for the live patch that stages a release of its
 * own, which goes live the same way as a new patch.
 *
 * A patch that belongs to no configured game era (`poe.eras`) is put on hold
 * before anything is downloaded: an era change is a human call, and a new era
 * usually needs extractor changes first, so an extraction now would only stage
 * output of the old extractor that a later run would then reuse. The operator is
 * told once on Discord; once the prefix is mapped and deployed, the watcher's
 * next nudge extracts and validates it like any other release.
 */
class StageGameData implements ShouldQueue
{
    use CountsAgainstItsCommit;
    use Queueable;

    /** Of the extraction service (docker/extraction-worker.sh), which runs one job at a time. */
    public const string QUEUE = 'extraction';

    public int $tries = 5;

    /** The extractor downloads and re-encodes the whole art set; give it headroom. */
    public int $timeout = 1800;

    /**
     * Under the job's timeout, with room to pack the release: a job that times out itself is
     * killed on the spot, without recording the failure or waiting before the next try.
     */
    private const int EXTRACTION_TIMEOUT_SECONDS = 1500;

    /**
     * What the extractor and its tools print when a server they download from does not answer
     * or does not serve everything yet. Not a 404: the patch has no such file.
     */
    private const string OUTAGE = '/fetch failed|TypeError: terminated|TimeoutError'
        .'|\bCDN (5\d\d|429|403|timeout)\b|table schema: HTTP (5\d\d|429|403)\b'
        .'|\bE(CONNRESET|CONNREFUSED|TIMEDOUT|NOTFOUND|AI_AGAIN|HOSTUNREACH|NETUNREACH)\b/';

    /** Asked for by the operator, not by {@see ExtractionRequests}. */
    public bool $byHand = false;

    public function __construct(public string $version, public bool $force = false, bool $byHand = false)
    {
        $this->byHand = $byHand;
        $this->commit = config()->string('app.commit');
        $this->onQueue(self::QUEUE);
    }

    /**
     * Seconds to wait between retries.
     *
     * A retry only ever happens because the extractor threw - typically a patch
     * CDN that has not finished propagating every bundle right after a fresh
     * release (see buildCentre.ts's fail-loud DDS check). 15 minutes gives that
     * propagation real time to catch up before trying again.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [900, 900, 900, 900];
    }

    public function handle(GameDataReleases $releases, ExtractorFingerprint $extractor, GameDataProgress $progress, RawPatchBackups $backups): void
    {
        if ($this->isInherited()) {
            $this->startOver();

            return;
        }

        try {
            $this->stage($releases, $extractor, $progress, $backups);
        } catch (Throwable $e) {
            $wait = $this->attempts() < $this->tries ? ($this->backoff()[$this->attempts() - 1] ?? null) : null;
            $progress->failed($wait === null ? null : now()->addSeconds($wait));

            throw $e;
        }
    }

    private function stage(GameDataReleases $releases, ExtractorFingerprint $extractor, GameDataProgress $progress, RawPatchBackups $backups): void
    {
        if (! GameDataReleases::isValidVersion($this->version)) {
            throw new RuntimeException("refusing to stage an invalid version: {$this->version}");
        }

        if (app(GameEra::class)->forPatch($this->version) === null) {
            $progress->clear();
            $this->holdUnmappedEra();

            return;
        }

        // Data of an unknown extractor could be neither reused nor told from another one's.
        if ($extractor->current() === null) {
            throw new RuntimeException('refusing to stage: the fingerprint of the shipped extractor is unknown');
        }

        $release = $this->force ? null : $releases->latestRelease($this->version);

        if ($release !== null && $extractor->isOutdated($releases->extractorOf($release))) {
            $release = null;
        }

        if ($release === null) {
            $progress->extracting();
            $release = $this->extract($releases, $backups);
        }

        // Before the job ends: the worker then looks for staged patches nobody has asked CI about.
        app(Deployments::class)->awaitVerdict($release);

        // For a reused release too: the run that extracted it may have died before this.
        BackUpRawPatch::dispatch($this->version);

        $checksum = $releases->checksum($release) ?? $releases->pack($release);

        TriggerContractRun::dispatch($release, $checksum)->onQueue(self::QUEUE);
    }

    /** Out of tries: this commit cannot get data of the patch, at least not while a download fails. */
    public function failed(?Throwable $exception = null): void
    {
        if ($this->isInherited()) {
            $this->startOver();

            return;
        }

        $deployments = app(Deployments::class);

        if ($this->isOutage($exception)) {
            $deployments->postpone($this->version);
        } else {
            $deployments->giveUp($this->version);
        }
    }

    private function isOutage(?Throwable $exception): bool
    {
        return $exception instanceof ProcessFailedException
            && preg_match(self::OUTAGE, $exception->result->errorOutput()) === 1;
    }

    /** Not when this commit has asked for the patch itself: CI would be asked about the pair twice. */
    private function startOver(): void
    {
        if (! $this->byHand && app(ExtractionRequests::class)->hasAsked($this->version, config()->string('app.commit'))) {
            Log::info("Data of {$this->version} was already asked for by this commit, the request of another one is dropped.");

            return;
        }

        self::dispatch($this->version, $this->force, $this->byHand);
    }

    /**
     * Leave a patch of no configured era untouched and tell the operator. The
     * watcher re-dispatches this job every few hours while the patch is not live,
     * so the Discord notice is sent once per version, not on every nudge.
     */
    private function holdUnmappedEra(): void
    {
        Log::warning("Patch {$this->version} belongs to no configured game era and is on hold; map its prefix in poe.eras to stage it.");

        if (Cache::add("poe2:unmapped-era:{$this->version}", now()->toIso8601String())) {
            SendDiscordUnmappedEraNotification::dispatch($this->version);
        }
    }

    /**
     * Extract the version into a new release and return its name.
     */
    private function extract(GameDataReleases $releases, RawPatchBackups $backups): string
    {
        $staging = $releases->stagingPath($this->version);

        File::deleteDirectory($staging);
        File::ensureDirectoryExists($staging);

        Process::path(base_path())
            ->env(['PATCH' => $this->version, 'DATA_OUT' => $staging, ...$backups->environment()])
            ->timeout(self::EXTRACTION_TIMEOUT_SECONDS)
            ->run(['npm', 'run', 'refresh:data'])
            ->throw();

        // The rename publishes the staging dir as a release only once the whole
        // extraction succeeded; a failed run leaves at most a .staging leftover.
        $release = GameDataReleases::newRelease($this->version);

        if (! File::moveDirectory($staging, $releases->releasePath($release))) {
            throw new RuntimeException("could not publish {$staging} as release {$release}");
        }

        return $release;
    }
}
