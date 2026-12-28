<?php

namespace App\Jobs;

use App\Jobs\Concerns\CountsAgainstItsCommit;
use App\Services\Deployments;
use App\Services\ExtractorFingerprint;
use App\Services\GameDataReleases;
use App\Services\GithubWorkflows;
use App\Services\ReleaseValidations;
use App\Support\GameDataProgress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

use function Illuminate\Support\php_binary;

/**
 * Asks GitHub Actions to validate a staged game-data release together with the commit this
 * service runs, once the commit's own code has built the release's caches.
 *
 * The data-contract workflow downloads the tarball from the web app, verifies the
 * checksum, runs the commit's Contract suite against it, and on green has the pair
 * deployed. No-ops when no dispatch token is configured (e.g. locally).
 */
class TriggerContractRun implements ShouldQueue
{
    use CountsAgainstItsCommit;
    use Queueable;

    /** How long the caches of a release may take to build. */
    private const int WARM_TIMEOUT_SECONDS = 600;

    public int $tries = 5;

    /** Over the warm-up, with room to call GitHub. */
    public int $timeout = 660;

    public function __construct(
        public string $release,
        public string $checksum,
    ) {
        $this->commit = config()->string('app.commit');
    }

    /**
     * Seconds to wait between retries.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(
        GameDataProgress $progress,
        GithubWorkflows $github,
        GameDataReleases $releases,
        ExtractorFingerprint $extractor,
        Deployments $deployments,
        ReleaseValidations $validations,
    ): void {
        // Queued by the container of another commit: this one asks for data of its own. Before
        // the warm-up, as this commit's code need not be able to read the other one's data.
        if ($extractor->isOutdated($releases->extractorOf($this->release))) {
            Log::info("Release {$this->release} comes from another extractor, CI is not asked to validate it.");

            return;
        }

        if ($this->isInherited()) {
            $this->startOver();

            return;
        }

        $this->warm($releases->releasePath($this->release));

        if (! $github->isConfigured()) {
            $progress->clear();
            Log::info('Skipping contract-run dispatch: no GitHub dispatch token configured.');

            return;
        }

        $commit = $deployments->commit();
        $serving = $deployments->serving();

        if ($serving?->commit === $commit && $serving->release === $this->release) {
            $progress->clear();

            return;
        }

        $github->dispatch(config()->string('services.github.workflow'), [
            'commit' => $commit,
            'release' => $this->release,
            'sha256' => $this->checksum,
        ]);

        $validations->ask($commit, $this->release);

        // A deploy that reuses the data the site has is no refresh of it.
        if ($serving?->release !== $this->release) {
            $progress->checking($this->release);
        }
    }

    /**
     * Out of tries. Only a failed warm-up counts against the commit: with GitHub out of reach
     * the pair stays unanswered, and the service asks again in hours.
     */
    public function failed(?Throwable $exception): void
    {
        if ($this->isInherited()) {
            $this->startOver();

            return;
        }

        $deployments = app(Deployments::class);

        if (! $exception instanceof HttpClientException) {
            $deployments->giveUp($this->release);
        }

        if ($deployments->serving()?->release !== $this->release) {
            app(GameDataProgress::class)->failed();
        }
    }

    private function startOver(): void
    {
        self::dispatch($this->release, $this->checksum)->onQueue($this->queue);
    }

    /** In a process of its own: decoding the data takes more memory than a worker has. */
    private function warm(string $root): void
    {
        Process::path(base_path())
            ->timeout(self::WARM_TIMEOUT_SECONDS)
            ->run([php_binary(), 'artisan', 'poe2:warm-game-data', "--root={$root}"])
            ->throw();
    }
}
