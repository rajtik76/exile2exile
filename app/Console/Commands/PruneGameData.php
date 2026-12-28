<?php

namespace App\Console\Commands;

use App\Services\Deployments;
use App\Services\GameDataReleases;
use App\Services\ReleaseValidations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Sweeps the game-data release store on a schedule: releases no deployment serves, waits
 * for or may go back to, the records of old deployments and verdicts, and what dead
 * extractions left behind.
 */
#[Signature('poe2:prune-game-data')]
#[Description('Remove superseded game-data releases and the leftovers a release cycle drops')]
class PruneGameData extends Command
{
    public function handle(GameDataReleases $releases, Deployments $deployments, ReleaseValidations $validations): int
    {
        $deployments->prune();
        $kept = $deployments->kept();
        $validations->prune(array_values(array_filter(array_column($kept, 'commit'))));

        ['releases' => $removed, 'staging' => $staging, 'artifacts' => $artifacts] = $releases->prune([
            ...array_column($kept, 'release'),
            ...$validations->preparedReleases(),
        ]);

        foreach ([...$removed, ...$staging, ...$artifacts] as $name) {
            $this->line("removed {$name}");
        }

        $this->info(sprintf(
            'Pruned %d release(s), %d stale staging dir(s), %d orphaned artifact(s).',
            count($removed),
            count($staging),
            count($artifacts),
        ));

        return self::SUCCESS;
    }
}
