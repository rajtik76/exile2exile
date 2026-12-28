<?php

declare(strict_types=1);

namespace App\Support;

use App\Http\Controllers\SharedTreeController;
use App\Pob\GameData\GameDataStore;
use App\Pob\ModCatalogue;
use App\Pob\Reference\LeagueReference;
use App\Tree\CachedTreeIndex;

/**
 * The schema of every cached game-data index, by the namespace its keys start with. Two
 * commits may cache the same data in different shapes, and each needs its own.
 */
final class GameDataCacheSchemas
{
    /**
     * @return array<string, string>
     */
    public static function current(): array
    {
        return [
            'icons.' => GameDataStore::CACHE_SCHEMA,
            'mods.' => ModCatalogue::CACHE_SCHEMA,
            'ggg.tree.' => CachedTreeIndex::CACHE_SCHEMA,
            'ggg.ref.' => LeagueReference::CACHE_SCHEMA,
            'tree.summary:' => (string) SharedTreeController::SUMMARY_VERSION,
        ];
    }
}
