<?php

declare(strict_types=1);

use App\Pob\GameData\UniqueModCatalog;
use App\Pob\IconResolver;
use App\Pob\Uniques\ManualUniqueStore;
use Illuminate\Support\Facades\Storage;

/**
 * The hand-kept unique definitions (resources/manual-uniques.json) against the REAL
 * extracted data: each under a key of item-extractor's unique list, on a base the data
 * has, naming mods the data has. poe2-toolkit refuses a definition that does not fit.
 */
it('keeps hand-kept unique definitions that fit the extracted data', function () {
    $icons = app(IconResolver::class);
    $shown = array_column(json_decode((string) Storage::disk('game-data')->get('resources/poe2/ggpk/uniques.json'), true), 'name');

    foreach ((new ManualUniqueStore)->read() as $key => $definition) {
        $ids = UniqueModCatalog::idsOf($definition);

        expect($shown)->toContain($key)
            ->and($definition['unique'])->toBe($key)
            ->and($icons->basesNamed($definition['base']))->not->toBe([], "{$key}: unknown base {$definition['base']}")
            ->and(array_keys($icons->uniqueModRecords($definition)))->toEqualCanonicalizing($ids);
    }
});
