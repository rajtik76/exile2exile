<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Models\SharedTree;
use App\Pob\Uniques\PobUniqueStore;
use App\Support\Planner\PlanSchema;
use App\Tree\TreeJewelRules;
use App\Tree\TreeJewels;

/**
 * The jewels of a passive tree as an author saves them, on /tree and in a phase of a plan:
 * what a jewel shows as text, and the item it was made as, held to the game's rules.
 */
beforeEach(function () {
    $affix = fn (string $id, string $type, string $stat): array => [
        'id' => $id, 'name' => $id, 'domain' => 'Item', 'group' => $id, 'type' => $type, 'tier' => 1, 'level' => 1,
        'stats' => ["#% increased {$stat}"], 'rolls' => [['stat' => $id, 'min' => 5, 'max' => 10]], 'families' => [$id],
        'spawnWeights' => [['tag' => 'jewel', 'weight' => 1], ['tag' => 'default', 'weight' => 0]],
    ];

    fakeGameData([
        'public/tree/current/data.json' => [
            'nodes' => [
                '700' => ['name' => 'Jewel Socket', 'isJewelSocket' => true],
                '701' => ['name' => 'Jewel Socket', 'isJewelSocket' => true],
                '702' => ['name' => 'Sinister Jewel Socket', 'isJewelSocket' => true, 'sinister' => true],
                '703' => ['name' => 'Crystalline Phylactery', 'isNotable' => true, 'containJewelSocket' => true],
                '800' => ['name' => 'Plain'],
            ],
            'skillOverrides' => [],
            'classes' => [],
        ],
        'resources/poe2/ggpk/items.json' => [
            'Metadata/Items/Jewels/JewelStr' => ['name' => 'Ruby', 'rarity' => 'normal', 'itemClass' => 'Jewel', 'gearCategory' => 'Jewel', 'modDomain' => 'Item', 'tags' => ['jewel', 'default'], 'socketCap' => 0, 'width' => 1, 'height' => 1, 'rarities' => ['magic', 'rare', 'unique']],
            'Time-Lost Ruby' => ['rarity' => 'normal', 'itemClass' => 'Jewel', 'gearCategory' => 'Jewel', 'modDomain' => 'Item', 'tags' => ['radius_jewel', 'jewel', 'default'], 'socketCap' => 0, 'width' => 1, 'height' => 1, 'rarities' => ['magic', 'rare', 'unique']],
            'Metadata/Items/Jewels/JewelTimeless' => ['name' => 'Timeless Jewel', 'rarity' => 'normal', 'itemClass' => 'Jewel', 'gearCategory' => 'Jewel', 'modDomain' => 'Item', 'tags' => ['jewel', 'default'], 'socketCap' => 0, 'width' => 1, 'height' => 1, 'rarities' => ['unique']],
            'Red Nightmare' => ['rarity' => 'unique', 'limit' => 1],
            'Iron Ring' => ['rarity' => 'normal', 'itemClass' => 'Ring', 'gearCategory' => 'Ring', 'modDomain' => 'Item', 'tags' => ['ring', 'default'], 'socketCap' => 0, 'width' => 1, 'height' => 1],
        ],
        'resources/poe2/ggpk/mods.json' => [
            $affix('JewelArmour1', 'prefix', 'Armour'),
            $affix('JewelDamage1', 'prefix', 'Damage'),
            $affix('JewelLife1', 'prefix', 'Life'),
        ],
    ]);

    fakePobUniquesRoot();
    $unique = fn (string $name, string $base): array => ['unique' => $name, 'base' => $base, 'explicits' => [['text' => 'A line of its own']]];
    app(PobUniqueStore::class)->write([$unique('Red Nightmare', 'Metadata/Items/Jewels/JewelStr'), $unique('Plain Band', 'Iron Ring'), $unique('Heroic Tragedy', 'Metadata/Items/Jewels/JewelTimeless'), $unique('Undying Hate', 'Metadata/Items/Jewels/JewelTimeless')], 'test');
});

/** A jewel of the tree made in the editor: its text and its item. */
function madeJewel(array $item = []): array
{
    return [
        'name' => 'Ruby',
        'rarity' => 'MAGIC',
        'baseType' => 'Metadata/Items/Jewels/JewelStr',
        'mods' => ['7% increased Armour'],
        'item' => [
            'rarity' => 'magic',
            'base' => ['type' => 'base', 'id' => 'Metadata/Items/Jewels/JewelStr'],
            'stats' => [jewelAffix('JewelArmour1')],
            ...$item,
        ],
    ];
}

function jewelAffix(string $id, int $value = 7): array
{
    return ['modId' => $id, 'text' => "{$value}% increased Something", 'type' => 'prefix', 'values' => [$value]];
}

function sharedTreePayload(array $jewels): array
{
    return ['className' => 'Witch', 'allocated' => [700, 800], 'jewels' => $jewels];
}

function planWithTreeJewels(array $jewels): array
{
    return [
        'title' => 'My Build',
        'description' => 'A witch with jewels.',
        'mode' => 'phases',
        'tabs' => PlanSchema::baseTabs(),
        'sections' => ['act-1' => ['tree' => ['allocation' => ['allocated' => [700, 800], 'jewels' => $jewels]]]],
    ];
}

test('a shared tree keeps the item a jewel was made as beside its text', function () {
    $this->post(route('shared.store'), sharedTreePayload([700 => madeJewel()]))->assertValid();

    $jewel = SharedTree::sole()->build->allocation->jewels[700];

    expect($jewel['mods'])->toBe(['7% increased Armour'])
        ->and($jewel['item']['base'])->toBe(['type' => 'base', 'id' => 'Metadata/Items/Jewels/JewelStr'])
        ->and($jewel['item']['stats'][0]['modId'])->toBe('JewelArmour1')
        ->and($jewel['item']['stats'][0]['values'])->toEqual([7]);
});

test('a plan keeps the item a jewel of a phase was made as beside its text', function () {
    $this->post(route('planner.store'), planWithTreeJewels([700 => madeJewel()]))->assertValid();

    $jewel = BuildPlan::sole()->data['sections']['act-1']['tree']['allocation']['jewels'][700];

    expect($jewel['mods'])->toBe(['7% increased Armour'])
        ->and($jewel['item']['stats'][0]['modId'])->toBe('JewelArmour1');
});

test('a jewel the game does not allow is refused on both pages', function () {
    $jewels = [700 => madeJewel(['base' => ['type' => 'base', 'id' => 'Iron Ring']])];

    $this->post(route('shared.store'), sharedTreePayload($jewels))
        ->assertInvalid(['jewels.700' => 'A jewel socket holds a jewel only.']);
    $this->post(route('planner.store'), planWithTreeJewels($jewels))
        ->assertInvalid(['sections.act-1.tree.allocation.jewels.700' => 'A jewel socket holds a jewel only.']);

    expect(SharedTree::count())->toBe(0)->and(BuildPlan::count())->toBe(0);
});

test('a jewel of text alone is saved as it is', function () {
    $imported = ['name' => 'Oblivion Glisten', 'rarity' => 'RARE', 'baseType' => 'Gone Base', 'mods' => ['A line no mod has'], 'icon' => '/icons/poe2/Jewel.png', 'radius' => 'Large'];

    $this->post(route('shared.store'), sharedTreePayload([700 => $imported]))->assertValid();

    expect(SharedTree::sole()->build->allocation->jewels[700])->toEqual($imported);
});

test('a value stored on an older scale of its roll is fitted, not refused', function () {
    $this->post(route('shared.store'), sharedTreePayload([700 => madeJewel(['stats' => [jewelAffix('JewelArmour1', -7)]])]))->assertValid();

    expect(SharedTree::sole()->build->allocation->jewels[700]['item']['stats'][0]['values'])->toEqual([7]);
});

test('an item the game allows as a tree jewel has no errors', function (array $item) {
    expect(app(TreeJewelRules::class)->errors([700 => madeJewel($item)], [700, 800]))->toBe([]);
})->with([
    'a magic jewel' => [[]],
    'a rare jewel at its two prefixes' => [['rarity' => 'rare', 'stats' => [jewelAffix('JewelArmour1'), jewelAffix('JewelDamage1')]]],
    'a unique jewel' => [['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => 'Red Nightmare'], 'stats' => []]],
    'a unique not synced yet' => [['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => 'Brand New'], 'stats' => []]],
]);

test('an item the game does not allow as a tree jewel is refused', function (array $item) {
    expect(app(TreeJewelRules::class)->errors([700 => madeJewel($item)], [700, 800]))->toHaveKey(700);
})->with([
    'no base' => [['base' => null]],
    'an unknown base' => [['base' => ['type' => 'base', 'id' => 'Gone Base']]],
    'a unique that is no jewel' => [['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => 'Plain Band'], 'stats' => []]],
    'a unique that is no jewel, said to be on a jewel base' => [['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => 'Plain Band'], 'runeforgedBase' => 'Metadata/Items/Jewels/JewelStr', 'stats' => []]],
    'a third prefix' => [['rarity' => 'rare', 'stats' => [jewelAffix('JewelArmour1'), jewelAffix('JewelDamage1'), jewelAffix('JewelLife1')]]],
    'a rarity a jewel does not come in' => [['rarity' => 'normal', 'stats' => []]],
    'a rune socket' => [['sockets' => [['type' => 'rune', 'id' => 'Iron Rune']]]],
    'an affix on a unique' => [['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => 'Red Nightmare']]],
]);

test('a made jewel goes in a jewel socket only', function () {
    expect(app(TreeJewelRules::class)->errors([800 => madeJewel()], [700, 800]))->toBe([800 => ['A jewel goes in a jewel socket only.']])
        // A node the tree lost since the save is no reason to refuse the plan.
        ->and(app(TreeJewelRules::class)->errors([999 => madeJewel()], [700, 800]))->toBe([]);
});

test('an icon of another host, unknown keys and entries that are no jewel are not kept', function (string $icon) {
    expect(TreeJewels::canonical([
        700 => ['name' => 'Ruby', 'icon' => $icon, 'script' => 'x', 'mods' => ['A line', ['nested']]],
        701 => 'Ruby',
        702 => [],
    ]))->toBe([700 => ['name' => 'Ruby', 'mods' => ['A line']]]);
})->with(['https://evil.example/a.png', '//evil.example/a.png', '/\\evil.example/a.png']);

/** A unique jewel of the tree made in the editor. */
function madeUnique(string $unique): array
{
    return madeJewel(['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => $unique], 'stats' => []]);
}

test('a Sinister socket takes a jewel but no unique one', function () {
    $rules = app(TreeJewelRules::class);

    expect($rules->errors([702 => madeJewel()], [702]))->toBe([])
        ->and($rules->errors([702 => madeUnique('Red Nightmare')], [702]))->toBe([702 => ['A Sinister Jewel Socket takes no unique jewel.']]);
});

test('a tree holds no more of a unique jewel than its limit', function (array $first, array $second) {
    $errors = app(TreeJewelRules::class)->errors([700 => $first, 701 => $second], [700, 701]);

    expect($errors)->toHaveKey(701)
        ->and($errors[701][0])->toStartWith('Limited to 1: ');
})->with([
    'two made ones' => fn () => [madeUnique('Red Nightmare'), madeUnique('Red Nightmare')],
    'an imported one, known by its name' => fn () => [['name' => 'Red Nightmare', 'rarity' => 'UNIQUE', 'baseType' => 'Metadata/Items/Jewels/JewelStr', 'mods' => []], madeUnique('Red Nightmare')],
    'the Historic jewels together' => fn () => [madeUnique('Heroic Tragedy'), madeUnique('Undying Hate')],
]);

test('a jewel in a socket that is not allocated does not count towards a limit', function () {
    $jewels = [700 => madeUnique('Red Nightmare'), 701 => madeUnique('Red Nightmare')];

    expect(app(TreeJewelRules::class)->errors($jewels, [700]))->toBe([]);
});

test('imported jewels alone never block a save, over a limit or not', function () {
    $imported = ['name' => 'Red Nightmare', 'rarity' => 'UNIQUE', 'baseType' => 'Metadata/Items/Jewels/JewelStr', 'mods' => []];

    expect(app(TreeJewelRules::class)->errors([700 => $imported, 701 => $imported], [700, 701]))->toBe([]);
});

test('a passive that holds a jewel takes a basic one only', function () {
    $rules = app(TreeJewelRules::class);

    expect($rules->errors([703 => madeJewel()], [703]))->toBe([])
        ->and($rules->errors([703 => madeUnique('Red Nightmare')], [703]))->toHaveKey(703)
        ->and($rules->errors([703 => madeJewel(['base' => ['type' => 'base', 'id' => 'Time-Lost Ruby']])], [703]))->toHaveKey(703);
});
