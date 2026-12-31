<?php

declare(strict_types=1);

use App\Pob\IconResolver;
use App\Pob\Uniques\PobUniqueStore;
use App\Support\Planner\Matching\UniqueModMatcher;

/**
 * The jewels Path of Building writes as text, whose lines are one mod of the game with a roll
 * their variant picks.
 */
beforeEach(function () {
    fakePobUniquesRoot();

    $mod = fn (array $stats, array $rolls, string $tag = ''): array => [
        'domain' => 'Atlas', 'generationType' => 'Unique', 'level' => 1, 'stats' => $stats, 'statsMarkup' => $stats,
        'rolls' => $rolls, 'spawnWeights' => $tag === '' ? [] : [['tag' => $tag, 'weight' => 1]],
    ];
    $seeded = fn (string $line, int $lowest, int $highest, int $variants): array => $mod([$line, 'Historic'], [
        ['stat' => 'local_unique_jewel_alternate_tree_seed', 'min' => $lowest, 'max' => $highest],
        ['stat' => 'local_unique_jewel_alternate_tree_keystone', 'min' => 1, 'max' => $variants],
    ]);

    fakeGameData([
        'public/tree/current/jewel-passives.json' => [['skill' => 90, 'name' => 'Deep Venom', 'stats' => []]],
        'resources/poe2/ggpk/unique_mods.json' => [
            'UniqueJewelAlternateTreeInRadiusKalguur' => $seeded("Remembrancing 8000 songworthy deeds by the line of Medved\nPassives in radius are Conquered by the Kalguur", 100, 8000, 2),
            'UniqueJewelAlternateTreeInRadiusAbyssal' => $seeded("Glorifying the defilement of 30977 souls in tribute to Kurgal\nDesecration makes this item unstable", 79, 30977, 1),
            'HistoricAbyssJewelAttributesGrantExtraStrength' => $mod(['Conquered Attribute Passive Skills also grant +(4-8) to Strength'], [['stat' => 'strength', 'min' => 4, 'max' => 8, 'displayMin' => 4, 'displayMax' => 8]], 'historic_abyss_jewel_1'),
            'HistoricAbyssJewelNotableOverride1' => $mod([], [['stat' => 'notable', 'min' => 0, 'max' => 0, 'passive' => true]], 'historic_abyss_jewel_3'),
        ],
    ]);

    $variants = fn (string ...$names): array => [['id' => 'variant', 'label' => 'Variant', 'options' => array_map(
        static fn (int $index, string $name): array => ['id' => (string) ($index + 1), 'label' => $name],
        array_keys($names),
        $names,
    )]];

    app(PobUniqueStore::class)->write([
        ['unique' => 'Heroic Tragedy', 'base' => 'Timeless Jewel', 'explicits' => [
            ['text' => 'Remembrancing (100-8000) songworthy deeds by the line of Vorana', 'when' => ['variant' => ['1']]],
            ['text' => 'Remembrancing (100-8000) songworthy deeds by the line of Medved', 'when' => ['variant' => ['2']]],
            ['text' => 'Passives in radius are Conquered by the Kalguur'],
        ], 'choices' => $variants('Vorana', 'Medved')],
        ['unique' => 'Undying Hate', 'base' => 'Timeless Jewel', 'explicits' => [
            ['text' => 'Glorifying the defilement of (79-30977) souls in tribute to Kurgal', 'when' => ['variant' => ['1']]],
            ['text' => 'Desecration makes this item unstable'],
        ], 'choices' => $variants('Kurgal')],
    ], 'test');
});

test('a timeless jewel brings its mod with the conqueror its variant picks', function () {
    expect(app(IconResolver::class)->uniqueDefinition('Heroic Tragedy')['explicits'])->toBe([
        [
            'id' => 'UniqueJewelAlternateTreeInRadiusKalguur',
            'rolls' => [[100, 8000], [1, 1]],
            'shown' => "Remembrancing (100-8000) songworthy deeds by the line of Vorana\nPassives in radius are Conquered by the Kalguur\nHistoric",
            'when' => ['variant' => ['1']],
        ],
        [
            'id' => 'UniqueJewelAlternateTreeInRadiusKalguur',
            'rolls' => [[100, 8000], [2, 2]],
            'shown' => "Remembrancing (100-8000) songworthy deeds by the line of Medved\nPassives in radius are Conquered by the Kalguur\nHistoric",
            'when' => ['variant' => ['2']],
        ],
    ]);
});

test('an imported timeless jewel keeps the number it rolled', function () {
    $lines = ['Remembrancing 4521 songworthy deeds by the line of Medved', 'Passives in radius are Conquered by the Kalguur'];
    $matcher = app(UniqueModMatcher::class);
    $picks = $matcher->inferPicks('Heroic Tragedy', [], $lines);

    expect($picks)->toBe(['variant' => '2'])
        ->and($matcher->match('Heroic Tragedy', $picks, $lines))->toBe([
            'mods' => [['id' => 'UniqueJewelAlternateTreeInRadiusKalguur', 'values' => [4521, 2]]],
            'unmatched' => [],
            'absent' => [], 'shown' => ['UniqueJewelAlternateTreeInRadiusKalguur'],
        ]);
});

test('Undying Hate offers what a desecration adds to it, none at first', function () {
    $matcher = app(UniqueModMatcher::class);
    $lines = ['Conquered Attribute Passive Skills also grant +5 to Strength', 'One Conquered Notable Passive Skill becomes Deep Venom'];
    $choices = array_column(app(IconResolver::class)->uniqueDefinition('Undying Hate')['choices'], 'options', 'id');
    $picks = $matcher->inferPicks('Undying Hate', [], $lines);

    expect(array_column($choices['desecrated1'], 'id'))->toBe(['None', 'HistoricAbyssJewelAttributesGrantExtraStrength'])
        ->and(array_column($choices['desecrated3'], 'id'))->toBe(['None', '90'])
        ->and($picks)->toBe(['desecrated1' => 'HistoricAbyssJewelAttributesGrantExtraStrength', 'desecrated3' => '90'])
        ->and(array_column($matcher->match('Undying Hate', $picks, $lines)['mods'], 'values', 'id'))->toMatchArray([
            'HistoricAbyssJewelAttributesGrantExtraStrength' => [5],
            'HistoricAbyssJewelNotableOverride1' => [90],
        ]);
});

test('a definition stays as text where the data lacks its mod', function () {
    fakeGameData();

    expect(app(IconResolver::class)->uniqueDefinition('Heroic Tragedy')['explicits'][0])->toHaveKey('text');
});
