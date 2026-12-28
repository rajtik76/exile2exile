<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\StageGameData;
use App\Support\GameDataProgress;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Asks the extraction service for the data of a patch. The web app asks for a patch that is
 * not live, the service itself for data another extractor built.
 *
 * Each has a limit of its own, so a patch that keeps failing is tried again hours later. The
 * two deploy separately: with a shared limit, a new web app could use up the try of the new
 * extractor while the old service still takes the jobs.
 */
class ExtractionRequests
{
    /** Minimum time between two requests under the same limit. */
    private const int RETRY_INTERVAL_HOURS = 6;

    public function __construct(private readonly GameDataProgress $progress) {}

    /** Ask for a patch seen for the first time, whatever was asked before. */
    public function request(string $version, DateTimeInterface $dueAt): void
    {
        $retryAt = now()->addHours(self::RETRY_INTERVAL_HOURS);

        Cache::put($this->key($version), now()->toIso8601String(), $retryAt);
        $this->progress->queued($dueAt, $retryAt);
        StageGameData::dispatch($version)->delay($dueAt);
    }

    /**
     * Ask again, unless the patch was asked for less than an interval ago. Staging is
     * idempotent: a release the extractor already staged only goes to CI again.
     *
     * @param  ?string  $extractor  fingerprint of the extraction service asking for itself, null for the web app
     */
    public function retry(string $version, ?string $extractor = null): bool
    {
        $retryAt = now()->addHours(self::RETRY_INTERVAL_HOURS);

        if (! Cache::add($this->key($version, $extractor), now()->toIso8601String(), $retryAt)) {
            return false;
        }

        $this->progress->queued(now(), $retryAt);
        StageGameData::dispatch($version);

        return true;
    }

    private function key(string $version, ?string $extractor = null): string
    {
        return "poe2:stage-retry:{$version}".($extractor === null ? '' : ":{$extractor}");
    }
}
