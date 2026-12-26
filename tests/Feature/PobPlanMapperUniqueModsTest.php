<?php

declare(strict_types=1);

use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\EquippedItem;
use App\Pob\IconResolver;
use App\Pob\Uniques\PobUniqueStore;
use App\Pob\Uniques\VariantSelection;
use App\Support\Planner\Matching\UniqueModMatcher;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobPlanMapper;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * PobPlanMapper reads a unique's rendered PoB lines (each at its exact rolled value) off its
 * definition: every mod by GGPK mod id at its raw value. Real-world case: pobb.in/E23x6r3rboyN's
 * Constricting Command, whose item text also carries "Bonded: ..." lines from a socketed
 * rune that are not the unique's own mods and must not be matched or reported.
 */

/**
 * @return array<string, mixed>
 */
function uniqueMod(string $stat, string $text, int $min, int $max, ?float $displayMin = null, ?float $displayMax = null): array
{
    return ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [$text], 'rolls' => [['stat' => $stat, 'min' => $min, 'max' => $max, 'displayMin' => $displayMin ?? $min, 'displayMax' => $displayMax ?? $max]]];
}

beforeEach(function () {
    fakeGameData(
        files: [
            'resources/poe2/ggpk/items.json' => [
                'Constricting Command' => ['icon' => 'Uniques/ConstrictingCommand.png', 'rarity' => 'unique', 'category' => 'Helmet'],
            ],
            'resources/poe2/ggpk/unique_mods.json' => [
                'UniqueIncreasedLife1' => uniqueMod('base_maximum_life', '+(80-120) to maximum Life', 80, 120),
                'UniqueAllAttributes1' => uniqueMod('additional_all_attributes', '+(10-15) to all Attributes', 10, 15),
                // A per-minute stat shown per second: 480-720 raw is 8-12 shown.
                'UniqueLifeRegeneration1' => uniqueMod('base_life_regeneration_rate_per_minute', '(8-12) Life Regeneration per second', 480, 720, 8, 12),
                'UniquePinPrimed1' => uniqueMod('pin_primed_enemies', 'Pin Enemies which are Primed for Pinning', 1, 1),
                'UniqueSurroundedEnemies1' => uniqueMod('surrounded_enemies_required', 'Require (2-4) fewer enemies to be Surrounded', 2, 4),
                'UniqueIncreasedMana1' => uniqueMod('base_maximum_mana', '+(40-60) to maximum Mana', 40, 60),
                'UniqueColdResist1' => uniqueMod('base_cold_damage_resistance_%', '+(30-40)% to Cold Resistance', 30, 40),
            ],
        ],
        icons: ['Uniques/ConstrictingCommand.png'],
    );

    fakePobUniquesRoot();

    app(PobUniqueStore::class)->write([
        'Constricting Command' => [
            'unique' => 'Constricting Command',
            'base' => 'Viper Cap',
            'explicits' => [
                ['id' => 'UniqueIncreasedLife1'],
                ['id' => 'UniqueAllAttributes1'],
                ['id' => 'UniqueLifeRegeneration1'],
                ['id' => 'UniquePinPrimed1'],
                ['id' => 'UniqueSurroundedEnemies1'],
            ],
        ],
    ], 'repo@sha');
});

/** Minimal single-item snapshot, mirroring the real pobb.in/E23x6r3rboyN helmet slot. */
function snapshotWithHelmet(EquippedItem $helmet): BuildSnapshot
{
    return new BuildSnapshot(
        level: 80,
        class: 'Witch',
        ascendancy: null,
        classId: 3,
        treeVersion: '0.5',
        passiveNodes: [],
        skillGroups: [],
        items: [$helmet],
    );
}

/**
 * @param  list<string>  $mods
 * @return array<string, mixed>
 */
function importedHelmet(array $mods, ?PobPlanMapper $mapper = null): array
{
    $helmet = new EquippedItem(slot: 'Helmet', rarity: 'UNIQUE', name: 'Constricting Command', baseType: 'Viper Cap', itemLevel: null, implicitsCount: 0, mods: $mods);

    return ($mapper ?? app(PobPlanMapper::class))->map(snapshotWithHelmet($helmet))['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['helmet'];
}

test('it reads every mod at the raw value its line shows, a decimal per-second value included', function () {
    $slot = importedHelmet([
        'Bonded: +10 to maximum Life',
        '+110 to maximum Life',
        '+13 to all Attributes',
        '11.9 Life Regeneration per second',
        'Pin Enemies which are Primed for Pinning',
        'Require 4 fewer enemies to be Surrounded',
    ]);

    expect($slot['base'])->toBe(['type' => 'unique', 'id' => 'Constricting Command'])
        ->and($slot['uniqueMods'])->toBe([
            ['id' => 'UniqueIncreasedLife1', 'values' => [110]],
            ['id' => 'UniqueAllAttributes1', 'values' => [13]],
            ['id' => 'UniqueLifeRegeneration1', 'values' => [714]],
            ['id' => 'UniquePinPrimed1', 'values' => [1]],
            ['id' => 'UniqueSurroundedEnemies1', 'values' => [4]],
        ]);
});

test('a mod past its range keeps the value its line shows', function () {
    $mapper = app(PobPlanMapper::class);
    $slot = importedHelmet(['+132 to maximum Life', '-6 to all Attributes', '15 Life Regeneration per second'], $mapper);

    expect(array_column($slot['uniqueMods'], 'values', 'id'))->toMatchArray([
        'UniqueIncreasedLife1' => [132],
        'UniqueAllAttributes1' => [-6],
        'UniqueLifeRegeneration1' => [900],
    ])->and($slot['stats'])->toBe([]);
});

test('a mod no line shows keeps the top of its range; a line no mod shows stays as text', function () {
    $mapper = app(PobPlanMapper::class);
    $slot = importedHelmet(['Bonded: +10 to maximum Mana', '+14% to Fire Resistance', '+110 to maximum Life'], $mapper);

    expect(array_column($slot['uniqueMods'], 'values', 'id'))->toBe([
        'UniqueIncreasedLife1' => [110],
        'UniqueAllAttributes1' => [15],
        'UniqueLifeRegeneration1' => [720],
        'UniquePinPrimed1' => [1],
        'UniqueSurroundedEnemies1' => [4],
    ])
        ->and(array_column($slot['stats'], 'text'))->toBe(['+14% to Fire Resistance'])
        ->and($mapper->droppedMods())->toBe([]);
});

test('a unique with no definition at all keeps no mods and reports nothing dropped', function () {
    File::deleteDirectory(config()->string('poe.pob_uniques.storage_path'));

    $mapper = app(PobPlanMapper::class);
    $slot = importedHelmet(['+110 to maximum Life', 'Some future wording'], $mapper);

    expect($slot['uniqueMods'])->toBe([])
        ->and($mapper->droppedMods())->toBe([]);
});

test("PoB's variant pick becomes the unique's option, its mods those of the option", function () {
    app(PobUniqueStore::class)->write([
        'Constricting Command' => [
            'unique' => 'Constricting Command',
            'base' => 'Viper Cap',
            'explicits' => [
                ['id' => 'UniqueIncreasedMana1'],
                ['id' => 'UniqueIncreasedLife1', 'when' => ['group1' => ['1']]],
                ['id' => 'UniqueColdResist1', 'when' => ['group1' => ['2']]],
            ],
            'choices' => [['id' => 'group1', 'label' => 'Variant', 'options' => [['id' => '1', 'label' => 'Life'], ['id' => '2', 'label' => 'Cold']]]],
        ],
    ], 'repo@sha');

    $helmet = new EquippedItem(
        slot: 'Helmet', rarity: 'UNIQUE', name: 'Constricting Command', baseType: 'Viper Cap', itemLevel: null, implicitsCount: 0,
        mods: ['+43 to maximum Mana', '+35% to Cold Resistance'],
        variantSelection: new VariantSelection(version: 3, groups: [1 => 2]),
    );
    $slot = app(PobPlanMapper::class)->map(snapshotWithHelmet($helmet))['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['helmet'];

    expect($slot['picks'])->toBe(['group1' => '2'])
        ->and($slot['uniqueMods'])->toBe([
            ['id' => 'UniqueIncreasedMana1', 'values' => [43]],
            ['id' => 'UniqueColdResist1', 'values' => [35]],
        ]);
});

test('a unique only a definition knows, GGPK lacking it, is still a unique, shown by its base', function () {
    fakeGameData(
        files: [
            'resources/poe2/ggpk/items.json' => [
                'Wide Belt' => ['icon' => 'Belts/Belt03.png', 'rarity' => 'normal', 'itemClass' => 'Belt', 'gearCategory' => 'Belt'],
            ],
            'resources/poe2/ggpk/unique_mods.json' => [
                'UniqueIncreasedMana1' => uniqueMod('base_maximum_mana', '+(40-60) to maximum Mana', 40, 60),
            ],
        ],
        icons: ['Belts/Belt03.png'],
    );

    app(PobUniqueStore::class)->write([
        'Byrnabas' => ['unique' => 'Byrnabas', 'base' => 'Wide Belt', 'explicits' => [['id' => 'UniqueIncreasedMana1']]],
    ], 'repo@sha');

    $belt = new EquippedItem(slot: 'Belt', rarity: 'UNIQUE', name: 'Byrnabas', baseType: 'Wide Belt', itemLevel: null, implicitsCount: 0, mods: ['+43 to maximum Mana']);

    $slot = app(PobPlanMapper::class)->map(snapshotWithHelmet($belt))['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['belt'];
    $icons = app(IconResolver::class);
    $reference = $icons->resolveReference('unique', 'Byrnabas');

    expect($slot['base'])->toBe(['type' => 'unique', 'id' => 'Byrnabas'])
        ->and($slot['uniqueMods'])->toBe([['id' => 'UniqueIncreasedMana1', 'values' => [43]]])
        ->and($reference['category'] ?? null)->toBe('Unique Belt')
        ->and($reference['icon'] ?? null)->toContain('Belts/Belt03.png')
        ->and(array_column($icons->searchReferences('Byrnabas', ['unique'], ['Belt']), 'id'))->toBe(['Byrnabas'])
        ->and($icons->searchReferences('Byrnabas', ['unique'], ['Helmet']))->toBe([])
        ->and($icons->resolveReference('unique', 'Nobody Knows This'))->toBeNull();
});

test('a line with a range of its own reads its number along the mod\'s shown range', function () {
    app(PobUniqueStore::class)->write([
        'Constricting Command' => ['unique' => 'Constricting Command', 'base' => 'Viper Cap', 'explicits' => [
            // 600-720 per minute is 10-12 per second.
            ['id' => 'UniqueLifeRegeneration1', 'rolls' => [[600, 720]]],
        ]],
    ], 'repo@sha');

    expect(importedHelmet(['10 Life Regeneration per second'])['uniqueMods'])
        ->toBe([['id' => 'UniqueLifeRegeneration1', 'values' => [600]]]);
});

test('a mod whose lines show another count of ranges than it rolls reads no number into a roll', function () {
    Storage::disk('game-data')->put('resources/poe2/ggpk/unique_mods.json', (string) json_encode([
        'UniqueTwoRolls1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ['Adds (10-20) to (30-40) Fire Damage'], 'rolls' => [
            ['stat' => 'a', 'min' => 10, 'max' => 20, 'displayMin' => 10, 'displayMax' => 20],
            ['stat' => 'b', 'min' => 30, 'max' => 40, 'displayMin' => 30, 'displayMax' => 40],
        ]],
    ]));
    app(PobUniqueStore::class)->write([
        'Constricting Command' => ['unique' => 'Constricting Command', 'base' => 'Viper Cap', 'explicits' => [
            // Its first roll fixed: one roll rolls, the line still shows two ranges.
            ['id' => 'UniqueTwoRolls1', 'rolls' => [[15, 15], [30, 40]]],
        ]],
    ], 'repo@sha');

    expect(importedHelmet(['Adds 15 to 33 Fire Damage'])['uniqueMods'])
        ->toBe([['id' => 'UniqueTwoRolls1', 'values' => [15, 40]]]);
});

test('a mod whose description breaks inside a stat reads its lines as the game shows them', function () {
    Storage::disk('game-data')->put('resources/poe2/ggpk/unique_mods.json', (string) json_encode([
        'UniqueSpellsRemoveLifeFromNearbyMinion1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ["Spells you cast remove 100% of your maximum Life from a nearby \nMinion to deal (40-60)% more Damage"], 'rolls' => [
            ['stat' => 'a', 'min' => 100, 'max' => 100, 'displayMin' => 100, 'displayMax' => 100],
            ['stat' => 'b', 'min' => 40, 'max' => 60, 'displayMin' => 40, 'displayMax' => 60],
        ]],
    ]));
    app(PobUniqueStore::class)->write([
        'Constricting Command' => ['unique' => 'Constricting Command', 'base' => 'Viper Cap', 'explicits' => [['id' => 'UniqueSpellsRemoveLifeFromNearbyMinion1']]],
    ], 'repo@sha');
    $mapper = app(PobPlanMapper::class);

    expect(importedHelmet(['Spells you cast remove 100% of your maximum Life from a nearby', 'Minion to deal 50% more Damage'], $mapper)['uniqueMods'])
        ->toBe([['id' => 'UniqueSpellsRemoveLifeFromNearbyMinion1', 'values' => [100, 50]]])
        ->and($mapper->droppedMods()['helmet'] ?? [])->toBe([]);
});

test('a base item keeps its implicits at their rolls', function () {
    $matcher = new UniqueModMatcher(app(IconResolver::class));
    $records = [
        'Regeneration' => ['stats' => ['(2-4) Life Regeneration per second'], 'rolls' => [['stat' => 'per_minute', 'min' => 120, 'max' => 240]]],
        'Slower' => ['stats' => ['(10-20)% reduced Charm Charges used'], 'rolls' => [['stat' => 'charges', 'min' => -20, 'max' => -10]]],
        'Spirit' => ['stats' => ['+(10-15) to Spirit'], 'rolls' => [['stat' => 'spirit', 'min' => 10, 'max' => 15]]],
    ];

    expect($matcher->implicits(array_keys($records), $records, ['3.5 Life Regeneration per second', '18% reduced Charm Charges used']))->toBe([
        ['id' => 'Regeneration', 'values' => [210]],
        ['id' => 'Slower', 'values' => [-18]],
    ]);
});

test('of two mods worded alike each takes the line in its range', function () {
    $matcher = new UniqueModMatcher(app(IconResolver::class));
    $record = static fn (int $min, int $max): array => ['stats' => ["+({$min}-{$max})% to Cold Resistance"], 'rolls' => [['stat' => 'cold', 'min' => $min, 'max' => $max]]];

    expect($matcher->implicits(['Low', 'High'], ['Low' => $record(20, 30), 'High' => $record(31, 40)], ['+38% to Cold Resistance', '+25% to Cold Resistance']))->toBe([
        ['id' => 'Low', 'values' => [25]],
        ['id' => 'High', 'values' => [38]],
    ]);
});

test('a stored line of an older version is kept within its roll', function () {
    $result = new UniqueModMatcher(app(IconResolver::class))->match('Constricting Command', [], ['+132 to maximum Life', '-6 to all Attributes'], clamp: true);

    expect(array_column($result['mods'], 'values', 'id'))->toMatchArray(['UniqueIncreasedLife1' => [120], 'UniqueAllAttributes1' => [10]]);
});

/**
 * An imported build's gloves, with a rune that makes a jewel socket, and a jewel beside them.
 *
 * @return array{slots: array<string, array<string, mixed>>, dropped: array<mixed>}
 */
function importedGlovesJewel(string $jewelSlot): array
{
    $disk = Storage::disk('game-data');
    $disk->put('resources/poe2/ggpk/items.json', (string) json_encode([
        'Stocky Mitts' => ['icon' => 'Gloves/Mitts.png', 'rarity' => 'normal', 'itemClass' => 'Gloves', 'gearCategory' => 'Gloves'],
        'Ruby' => ['icon' => 'Jewels/Ruby.png', 'rarity' => 'normal', 'itemClass' => 'Jewel', 'gearCategory' => 'Jewel'],
    ]));
    $disk->put('resources/poe2/ggpk/runes.json', (string) json_encode(['Socket Rune' => [
        'levelRequirement' => null, 'effects' => [], 'bonded' => [], 'slotClasses' => ['Gloves' => ['Gloves']], 'slotFlags' => ['Gloves' => null],
        'effectStats' => [['slot' => 'Gloves', 'stats' => [['stat' => 'dummy_display_stat_rune_create_jewel_socket', 'value' => 1]]]],
    ]]));

    $gloves = new EquippedItem(slot: 'Gloves', rarity: 'RARE', name: 'Grim Hand', baseType: 'Stocky Mitts', itemLevel: null, implicitsCount: 0, mods: [], runes: [['name' => 'Socket Rune', 'icon' => null, 'levelRequirement' => null, 'effects' => []]]);
    $jewel = new EquippedItem(slot: $jewelSlot, rarity: 'RARE', name: 'Doom Heart', baseType: 'Ruby', itemLevel: null, implicitsCount: 0, mods: [], corrupted: true, enchants: ['+1% to maximum Fire Resistance']);
    $snapshot = new BuildSnapshot(level: 80, class: 'Witch', ascendancy: null, classId: 3, treeVersion: '0.5', passiveNodes: [], skillGroups: [], items: [$gloves, $jewel]);
    $mapper = app(PobPlanMapper::class);

    return ['slots' => $mapper->map($snapshot)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'], 'dropped' => $mapper->droppedMods()];
}

test('a jewel in an item keeps the lines a corruption added to it', function () {
    ['slots' => $slots, 'dropped' => $dropped] = importedGlovesJewel('Gloves Jewel Socket 1');

    expect(array_column($slots['gloves']['jewels'][0]['stats'], 'text'))->toBe(['+1% to maximum Fire Resistance'])
        ->and($dropped)->toBe([]);
});

test('a jewel beside an item the build lacks is reported', function () {
    ['dropped' => $dropped] = importedGlovesJewel('Helmet Jewel Socket 1');

    expect(json_encode($dropped))->toContain('Doom Heart');
});
