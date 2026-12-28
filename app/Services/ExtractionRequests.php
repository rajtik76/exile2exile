<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\StageGameData;
use App\Support\GameDataProgress;
use App\Support\Poe2PatchStatus;
use Illuminate\Support\Facades\Cache;

/**
 * Asks the extraction service for the data of a patch. The web app asks for a patch that is
 * not live, the service itself for data its commit can be deployed with.
 *
 * Each has a limit of its own, so a patch that keeps failing is tried again hours later. The
 * service has one per commit: with a shared limit, one that failed could use up the try of
 * the one that fixes it. Whoever asks, a patch just released is left to spread first.
 */
class ExtractionRequests
{
    /** Minimum time between two requests under the same limit. */
    private const int RETRY_INTERVAL_HOURS = 6;

    public function __construct(
        private readonly GameDataProgress $progress,
        private readonly Poe2PatchStatus $status,
    ) {}

    /** Ask for a patch seen for the first time, whatever was asked before. */
    public function request(string $version): void
    {
        $dueAt = $this->status->downloadableAt($version);
        $retryAt = now()->addHours(self::RETRY_INTERVAL_HOURS);

        Cache::put($this->key($version), now()->toIso8601String(), $retryAt);
        $this->progress->queued($dueAt, $retryAt);
        StageGameData::dispatch($version)->delay($dueAt);
    }

    /**
     * Ask again, unless the patch was asked for less than an interval ago. Staging is
     * idempotent: a release the extractor already staged only goes to CI again.
     *
     * @param  ?string  $commit  commit of the extraction service asking for itself, null for the web app
     * @param  bool  $announce  whether visitors are told of new data on its way
     */
    public function retry(string $version, ?string $commit = null, bool $announce = true): bool
    {
        $retryAt = now()->addHours(self::RETRY_INTERVAL_HOURS);

        if (! Cache::add($this->key($version, $commit), now()->toIso8601String(), $retryAt)) {
            return false;
        }

        $dueAt = $this->status->downloadableAt($version);

        if ($announce) {
            $this->progress->queued($dueAt, $retryAt);
        }

        StageGameData::dispatch($version)->delay($dueAt);

        return true;
    }

    /** Whether the commit of the extraction service asked for the patch itself within the interval. */
    public function hasAsked(string $version, string $commit): bool
    {
        return Cache::has($this->key($version, $commit));
    }

    /** Let the web app ask for the patch again right away. */
    public function forget(string $version): void
    {
        Cache::forget($this->key($version));
    }

    private function key(string $version, ?string $commit = null): string
    {
        return "poe2:stage-retry:{$version}".($commit === null ? '' : ":{$commit}");
    }
}
