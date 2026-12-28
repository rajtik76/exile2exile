<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ValidationVerdict;
use App\Jobs\ReturnExtractionService;
use App\Services\Deployments;
use App\Services\ExtractionRequests;
use App\Services\ExtractorFingerprint;
use App\Services\GameDataReleases;
use App\Services\ReleaseValidations;
use App\Support\Deployment;
use App\Support\GameEra;
use App\Support\Poe2PatchStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Decides what the extraction service does next for its commit. Run before its worker
 * starts (docker/extraction-worker.sh), which is after every job and at least hourly.
 *
 * A commit the site does not run yet needs data approved together with it: of the newest
 * patch, or, when that fails, of the patch the site is on, so that a patch nothing can
 * handle yet does not hold every deploy up. A commit that got none, or that was approved
 * and still is not what the site runs, gives way to the one that is. One whose data could
 * not be downloaded stays and is tried again, as nothing is wrong with it.
 */
#[Signature('poe2:prepare-game-data')]
#[Description('Have the data of this commit extracted and validated, so that it can be deployed')]
class PrepareGameData extends Command
{
    public function __construct(
        private readonly GameDataReleases $releases,
        private readonly ReleaseValidations $validations,
        private readonly ExtractorFingerprint $extractor,
        private readonly ExtractionRequests $requests,
        private readonly Poe2PatchStatus $status,
        private readonly GameEra $eras,
    ) {
        parent::__construct();
    }

    public function handle(Deployments $deployments): int
    {
        $serving = $deployments->serving();

        if ($serving === null) {
            $this->info('No live data yet: the patch watcher asks for the first.');

            return self::SUCCESS;
        }

        if ($this->extractor->current() === null) {
            Log::error('No game data was prepared: the fingerprint of the shipped extractor is unknown.');
            $this->error('The fingerprint of the shipped extractor is unknown.');

            return self::FAILURE;
        }

        try {
            $commit = $deployments->commit();
        } catch (RuntimeException $e) {
            Log::error("No game data was prepared: {$e->getMessage()}");
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($commit === $serving->commit
            ? $this->refresh($commit, $serving)
            : $this->prepare($commit, $serving));

        return self::SUCCESS;
    }

    /** The site runs this commit. New patches are the watcher's to ask for, except one it cannot know was missed. */
    private function refresh(string $commit, Deployment $serving): string
    {
        $live = GameDataReleases::versionOf($serving->release);
        $version = $this->newestPatch() ?? $live;

        $isUntried = $version !== $live && $this->validations->verdictOnPatch($commit, $version) === null;
        $missed = $isUntried && $this->isStaged($version);

        // The commit that gave way may have used up the watcher's try of a patch this one has
        // not had. Only now, as that commit's worker would have taken the next try as well.
        if (Cache::pull($this->returnKey($commit)) !== null && $isUntried) {
            $this->requests->forget($version);
        }

        if (! $missed && ! $this->extractor->isOutdated($this->releases->extractorOf($serving->release))) {
            return "The site runs this commit on data of {$live}.";
        }

        return $this->requestData($commit, $version);
    }

    /** The site runs another commit. */
    private function prepare(string $commit, Deployment $serving): string
    {
        $approvedAt = $this->validations->approvedAt($commit);

        if ($approvedAt !== null) {
            return $approvedAt->addMinutes(Deployments::ROLLOUT_MINUTES)->isFuture()
                ? 'This commit is approved and about to be deployed.'
                : $this->giveWay($commit, $serving);
        }

        $postponed = [];

        foreach (array_unique(array_filter([$this->newestPatch(), GameDataReleases::versionOf($serving->release)])) as $version) {
            $verdict = $this->validations->verdictOnPatch($commit, $version);

            if ($verdict === ValidationVerdict::Postponed) {
                $postponed[] = $version;
            } elseif ($verdict !== ValidationVerdict::Rejected) {
                return $this->requestData($commit, $version);
            }
        }

        foreach ($postponed as $version) {
            if ($this->request($commit, $version)) {
                return "Asked again for data of {$version}, which could not be downloaded.";
            }
        }

        return $postponed === []
            ? $this->giveWay($commit, $serving)
            : 'The data could not be downloaded, it is asked for again in some hours.';
    }

    private function requestData(string $commit, string $version): string
    {
        return $this->request($commit, $version)
            ? "Asked for data of {$version}."
            : "Data of {$version} was asked for not long ago.";
    }

    private function request(string $commit, string $version): bool
    {
        return $this->requests->retry($version, $commit, announce: ! $this->isStaged($version));
    }

    private function giveWay(string $commit, Deployment $serving): string
    {
        if ($serving->commit === null) {
            return 'This commit cannot be deployed, and the commit of the site is unknown.';
        }

        if (Cache::add("poe2:return-extraction:{$commit}", true, now()->addHour())) {
            Cache::put($this->returnKey($serving->commit), true, now()->addDay());
            Log::warning("The extraction service goes back from commit {$commit} to {$serving->commit}, which the site runs.");
            ReturnExtractionService::dispatch($commit, $serving->commit);
        }

        return "Going back to commit {$serving->commit}.";
    }

    /** Marks the commit the service goes back to, until that one has started. */
    private function returnKey(string $commit): string
    {
        return "poe2:extraction-returned:{$commit}";
    }

    /** The newest patch GGG released, or null while it is on hold for its era, possibly for long. */
    private function newestPatch(): ?string
    {
        $newest = $this->status->current()['version'] ?? null;

        return $this->eras->forPatch($newest) === null ? null : $newest;
    }

    /** Whether this extractor has the patch extracted already. */
    private function isStaged(string $version): bool
    {
        $release = $this->releases->latestRelease($version);

        return $release !== null && ! $this->extractor->isOutdated($this->releases->extractorOf($release));
    }
}
