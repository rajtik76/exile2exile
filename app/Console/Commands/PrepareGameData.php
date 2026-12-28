<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ExtractionRequests;
use App\Services\ExtractorFingerprint;
use App\Services\GameDataReleases;
use App\Support\GameEra;
use App\Support\Poe2PatchStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Run by the extraction service before its worker starts (docker/extraction-worker.sh):
 * when its extractor is not the one the live data comes from, asks for new data. The
 * service restarts the worker after every job and at least hourly, so data that never went
 * live is asked for again.
 */
#[Signature('poe2:prepare-game-data')]
#[Description('Ask for new game data when the live data comes from another extractor')]
class PrepareGameData extends Command
{
    public function handle(
        GameDataReleases $releases,
        ExtractorFingerprint $extractor,
        ExtractionRequests $requests,
        Poe2PatchStatus $status,
        GameEra $eras,
    ): int {
        $live = $releases->currentVersion();

        if ($live === null) {
            $this->info('No live data yet: the patch watcher asks for the first.');

            return self::SUCCESS;
        }

        $shipped = $extractor->current();

        if ($shipped === null) {
            Log::error('The live game data was not compared with the shipped extractor: its fingerprint is unknown.');
            $this->error('The fingerprint of the shipped extractor is unknown.');

            return self::FAILURE;
        }

        if (! $extractor->isOutdated($releases->currentExtractor())) {
            $this->info("The data of {$live} comes from this extractor.");

            return self::SUCCESS;
        }

        // The newest patch is about to replace the live one, unless it is on hold for its
        // era, possibly for long.
        $newest = $status->current()['version'] ?? $live;
        $version = $eras->forPatch($newest) === null ? $live : $newest;

        $this->info($requests->retry($version, $shipped)
            ? "Asked for new data of {$version}."
            : "New data of {$version} was asked for not long ago.");

        return self::SUCCESS;
    }
}
