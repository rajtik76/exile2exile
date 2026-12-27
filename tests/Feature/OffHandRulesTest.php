<?php

declare(strict_types=1);

use App\Tree\OffHandRules;
use App\Tree\TreeAllocation;

/**
 * The passives that let an off hand beside a two-handed weapon, read from the tree by
 * the stat the game gives them with, so saving a plan holds its off hands to its tree.
 */
beforeEach(function () {
    fakeGameData([
        'public/tree/current/data.json' => [
            'nodes' => [
                '32349' => ['name' => "Giant's Blood", 'statIds' => ['keystone_giants_blood']],
                '55208' => ['name' => 'Arcane Archery', 'statIds' => ['keystone_arcane_archery']],
                '800' => ['name' => 'Plain', 'stats' => ['+5 to Strength']],
            ],
            'skillOverrides' => [],
            'classes' => [],
        ],
    ]);
});

test('the off hand rules follow the allocated passives that grant them', function (array $allocated, array $rules) {
    expect(app(OffHandRules::class)->of(new TreeAllocation(allocated: $allocated)))->toBe($rules);
})->with([
    'both passives' => [[800, 32349, 55208], ['giantsBlood', 'arcaneArchery']],
    'none' => [[800], []],
]);

test('a jewel in an allocated socket gives the rule of the passive it names', function (array $allocated, array $rules) {
    $jewels = [900 => ['name' => 'Flesh Crucible', 'mods' => ['20% less Damage', "Giant's Blood"]]];

    expect(app(OffHandRules::class)->of(new TreeAllocation(allocated: $allocated, jewels: $jewels)))->toBe($rules);
})->with([
    'an allocated socket' => [[900], ['giantsBlood']],
    'a socket not allocated' => [[800], []],
]);
