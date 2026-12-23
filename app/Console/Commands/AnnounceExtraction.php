<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ExtractorFingerprint;
use App\Services\GameDataReleases;
use App\Support\GameDataProgress;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Run at container start: when this deploy's extractor is not the one the live data comes
 * from, the watcher's next tick re-extracts it, and the footer says so until then. It only
 * announces: a job dispatched here could still go to the outgoing container's worker,
 * which has the old extractor.
 */
#[Signature('poe2:announce-extraction')]
#[Description('Show that the live game data is about to be re-extracted, when it is')]
class AnnounceExtraction extends Command
{
    public function handle(GameDataReleases $releases, ExtractorFingerprint $extractor, GameDataProgress $progress): int
    {
        $live = $releases->currentVersion();

        if ($live === null || $progress->isRunning() || ! $extractor->isOutdated($releases->currentExtractor())) {
            return self::SUCCESS;
        }

        // Already tried with this extractor: the next try is hours away, not the next tick.
        if (Cache::has(WatchPoe2Patch::retryKey($live, $extractor))) {
            return self::SUCCESS;
        }

        $progress->queued(now()->addMinutes(WatchPoe2Patch::INTERVAL_MINUTES));
        $this->info("The data of {$live} will be re-extracted.");

        return self::SUCCESS;
    }
}
