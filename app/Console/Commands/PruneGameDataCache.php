<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\GameDataCachePruner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Drops the cached game-data indices of every data version and cache schema other than
 * the live ones. Scheduled rather than run at container start or activation, so a
 * container still serving the previous deploy never loses the entries it reads.
 */
#[Signature('poe2:prune-game-data-cache')]
#[Description('Remove cached game-data indices of superseded data versions and schemas')]
class PruneGameDataCache extends Command
{
    public function handle(GameDataCachePruner $pruner): int
    {
        $deleted = $pruner->prune();

        if ($deleted === null) {
            $this->warn('Live game-data version unknown, nothing pruned.');

            return self::SUCCESS;
        }

        $this->info(sprintf('Pruned %d stale game-data cache entries.', $deleted));

        return self::SUCCESS;
    }
}
