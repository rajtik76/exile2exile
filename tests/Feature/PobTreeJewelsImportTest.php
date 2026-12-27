<?php

declare(strict_types=1);

use App\Models\SharedTree;
use App\Pob\Uniques\PobUniqueStore;
use App\Tree\TreeJewels;

/**
 * The jewels of a passive tree from a Path of Building export: what the game allows comes
 * with its item, to be edited; anything else a player typed there stays as text, and never
 * makes a tree that cannot be saved.
 */
beforeEach(function () {
    fakePobUniquesRoot();

    $jewel = ['rarity' => 'normal', 'itemClass' => 'Jewel', 'gearCategory' => 'Jewel', 'modDomain' => 'Item', 'tags' => ['jewel', 'default'], 'socketCap' => 0, 'width' => 1, 'height' => 1, 'rarities' => ['magic', 'rare', 'unique']];
    $affix = fn (string $id, string $type, string $line): array => [
        'id' => $id, 'name' => $id, 'domain' => 'Item', 'group' => $id, 'type' => $type, 'tier' => 1, 'level' => 1,
        'stats' => [$line], 'rolls' => [['stat' => $id, 'min' => 5, 'max' => 10]], 'families' => [$id],
        'spawnWeights' => [['tag' => 'jewel', 'weight' => 1], ['tag' => 'default', 'weight' => 0]],
    ];

    $namesPassive = fn (string ...$stats): array => [
        'domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [], 'statsMarkup' => [],
        'rolls' => array_map(static fn (string $stat): array => $stat === 'radius' ? ['stat' => $stat, 'min' => 1000, 'max' => 1000] : ['stat' => $stat, 'min' => 0, 'max' => 0, 'passive' => true], $stats),
    ];

    fakeClassCatalog([
        'public/tree/current/data.json' => ['nodes' => [
            '700' => ['skill' => 700, 'name' => 'Jewel Socket', 'isJewelSocket' => true],
            '701' => ['skill' => 701, 'name' => 'Jewel Socket', 'isJewelSocket' => true],
            '3' => ['skill' => 3, 'name' => 'Ancestral Bond', 'isKeystone' => true],
            '4' => ['skill' => 4, 'name' => 'Blood Magic', 'isKeystone' => true],
            '1' => ['skill' => 1, 'name' => 'Beef', 'isNotable' => true, 'recipe' => ['Ire', 'Fear', 'Guilt']],
            '2' => ['skill' => 2, 'name' => 'Raw Power', 'isNotable' => true, 'recipe' => ['Ire', 'Ire', 'Guilt']],
        ], 'skillOverrides' => [], 'classes' => []],
        'resources/poe2/ggpk/items.json' => ['Ruby' => $jewel, 'Diamond' => $jewel, 'Red Nightmare' => ['rarity' => 'unique', 'limit' => 1]],
        'resources/poe2/ggpk/gems.json' => ['SkillGemSpark' => ['name' => 'Spark', 'type' => 'active', 'origins' => ['uncut']]],
        'resources/poe2/ggpk/mods.json' => [
            $affix('JewelArmour1', 'prefix', '(5-10)% increased Armour'),
            $affix('JewelDamage1', 'prefix', '(5-10)% increased Damage'),
            $affix('JewelLife1', 'prefix', '(5-10)% increased Life'),
        ],
        'resources/poe2/ggpk/unique_mods.json' => [
            'JewelUniqueAllocateDisconnectedPassivesAroundKeystone' => $namesPassive('keystone', 'radius'),
            'UniqueJewelGrantedPassive1' => $namesPassive('notable1'),
            'UniqueJewelGrantedPassive2' => $namesPassive('notable2'),
            'UniqueJewelGrantedPassive3' => $namesPassive('notable3'),
            'UniqueVivisectionPriceDamage1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ['(10-20)% less Damage'], 'rolls' => [['stat' => 'damage', 'min' => -20, 'max' => -10, 'displayMin' => 10, 'displayMax' => 20]]],
            'UniqueRed1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ['(5-10)% increased Fire Damage'], 'rolls' => [['stat' => 'fire', 'min' => 5, 'max' => 10, 'displayMin' => 5, 'displayMax' => 10]]],
        ],
    ]);
    app(PobUniqueStore::class)->write([['unique' => 'Red Nightmare', 'base' => 'Ruby', 'explicits' => [['id' => 'UniqueRed1']]]], 'test');
});

/**
 * The jewels /tree gets from an export, each item text in a socket of its own from 700 on.
 *
 * @return array<int, array<string, mixed>>
 */
function importedJewels(string ...$texts): array
{
    $items = '';
    $sockets = '';

    foreach ($texts as $index => $text) {
        $id = $index + 1;
        $node = 700 + $index;
        $items .= "<Item id=\"{$id}\">".htmlspecialchars($text, ENT_XML1).'</Item>';
        $sockets .= "<Socket nodeId=\"{$node}\" itemId=\"{$id}\"/>";
    }

    $xml = "<PathOfBuilding2><Build level=\"90\" className=\"Witch\"/><Tree activeSpec=\"1\"><Spec classId=\"1\" treeVersion=\"1_0\" nodes=\"700,701\"><Sockets>{$sockets}</Sockets></Spec></Tree><Skills/><Items>{$items}</Items></PathOfBuilding2>";
    $response = test()->postJson('/tree/allocation', ['code' => strtr(base64_encode((string) gzcompress($xml)), '+/', '-_')])->assertSuccessful();

    // Whatever the text was, the tree it makes is one that can be saved.
    test()->post(route('shared.store'), [...$response->json(), 'className' => 'Witch'])->assertValid();
    expect(SharedTree::count())->toBe(1);

    return $response->json('jewels');
}

function jewelText(string $rarity, string $name, array $mods, string $base = 'Ruby', int $implicits = 0): string
{
    return implode("\n", ["Rarity: {$rarity}", $name, $base, 'Item Level: 80', "Implicits: {$implicits}", ...$mods]);
}

test('a rare jewel comes with its item, its affixes matched', function () {
    $jewel = importedJewels(jewelText('RARE', 'Doom Heart', ['{tags:defences}{prefix}{range:0.4}(5-10)% increased Armour', '7% increased Damage']))[700];

    expect($jewel['mods'])->toBe(['7% increased Armour', '7% increased Damage'])
        ->and($jewel['item']['base'])->toBe(['type' => 'base', 'id' => 'Ruby'])
        ->and(array_column($jewel['item']['stats'], 'modId'))->toBe(['JewelArmour1', 'JewelDamage1']);
});

test('a line no modifier has stays on the item as text', function () {
    $jewel = importedJewels(jewelText('RARE', 'Doom Heart', ['7% increased Armour', '{custom}Wins every fight']))[700];

    expect(array_column($jewel['item']['stats'], 'text', 'modId'))->toBe(['JewelArmour1' => '7% increased Armour', '' => 'Wins every fight']);
});

test('a prefix past what a jewel takes stays on it as text', function () {
    $jewel = importedJewels(jewelText('RARE', 'Doom Heart', ['7% increased Armour', '7% increased Damage', '7% increased Life']))[700];

    expect(array_filter(array_column($jewel['item']['stats'], 'modId')))->toHaveCount(2)
        ->and($jewel['item']['stats'])->toHaveCount(3);
});

test('a line switched off in Path of Building is no part of the jewel', function () {
    $jewel = importedJewels(jewelText('RARE', 'Doom Heart', ['7% increased Armour', '{disabled}{prefix}8% increased Damage']))[700];

    expect($jewel['mods'])->toBe(['7% increased Armour'])
        ->and($jewel['item']['stats'])->toHaveCount(1);
});

test('Megalomaniac shows the notables it allocates and has them picked', function () {
    $jewel = importedJewels(jewelText('UNIQUE', 'Megalomaniac', ['{enchant}Allocates Raw Power', '{enchant}Allocates Beef', 'Corrupted'], 'Diamond', 2))[700];

    expect($jewel['mods'])->toBe(['Allocates Raw Power', 'Allocates Beef'])
        ->and($jewel['item']['picks'])->toEqual(['notable1' => 'Beef', 'notable2' => 'Raw Power'])
        ->and($jewel['item']['stats'])->toBe([]);
});

test('Prism of Belief has both its skill and its levels picked', function () {
    $jewel = importedJewels(jewelText('UNIQUE', 'Prism of Belief', ['+2 to Level of all Spark Skills'], 'Diamond'))[700];

    expect($jewel['item']['picks'])->toEqual(['skill' => 'Spark', 'level' => '2']);
});

test('From Nothing has its keystone picked off a line broken in two', function () {
    $jewel = importedJewels(jewelText('UNIQUE', 'From Nothing', ['Passives in Radius of Blood Magic can be Allocated', 'without being connected to your tree'], 'Diamond'))[700];

    expect($jewel['item']['picks'])->toBe(['keystone' => 'Blood Magic'])
        ->and($jewel['item']['stats'])->toBe([]);
});

test('a jewel the game does not allow stays as text', function (string $text) {
    $jewel = importedJewels($text)[700];

    expect($jewel)->not->toHaveKey('item')
        ->and($jewel['mods'])->not->toBe([]);
})->with([
    'an unknown base' => fn () => jewelText('RARE', 'Doom Heart', ['7% increased Armour'], 'Philosopher Stone'),
    'a normal jewel with a line' => fn () => "Rarity: NORMAL\nRuby\nImplicits: 0\nWins every fight",
    'a unique value past any number the game has' => fn () => jewelText('UNIQUE', 'Red Nightmare', ['99999999999% increased Fire Damage']),
]);

test('a unique of an invented name is no unique of the game', function () {
    $jewel = importedJewels(jewelText('UNIQUE', 'My Own Jewel', ['Wins every fight']))[700];

    expect($jewel['name'])->toBe('My Own Jewel')
        ->and($jewel['item']['base']['type'] ?? 'text')->not->toBe('unique');
});

test('two of a jewel limited to one are kept as text', function () {
    $red = jewelText('UNIQUE', 'Red Nightmare', ['7% increased Fire Damage']);
    $jewels = importedJewels($red, $red);

    expect($jewels[700])->not->toHaveKey('item')->and($jewels[701])->not->toHaveKey('item');
});

test('text of any length is cut to what can be saved', function () {
    $jewel = importedJewels(jewelText('RARE', str_repeat('Long ', 100), [
        str_repeat('word ', 500),
        str_repeat('9', 400).'.5% increased Armour',
        ...array_map(fn (int $number): string => "Line {$number}", range(1, 80)),
    ]))[700];

    expect(mb_strlen($jewel['name']))->toBeLessThanOrEqual(TreeJewels::TEXTS['name'])
        ->and(count($jewel['mods']))->toBe(TreeJewels::MAX_MODS)
        ->and(max(array_map(mb_strlen(...), $jewel['mods'])))->toBeLessThanOrEqual(TreeJewels::MAX_MOD_LENGTH);
});

test('markup in an item text is kept as the text it is', function () {
    expect(importedJewels(jewelText('RARE', '<script>alert(1)</script>', ['<img src=x onerror=alert(1)>']))[700])
        ->toMatchArray(['name' => '<script>alert(1)</script>', 'mods' => ['<img src=x onerror=alert(1)>']]);
});

test('a jewel with one notable twice stays as text', function () {
    $jewel = importedJewels(jewelText('UNIQUE', 'Megalomaniac', ['{enchant}Allocates Beef', '{enchant}Allocates Beef'], 'Diamond', 2))[700];

    expect($jewel)->not->toHaveKey('item')
        ->and($jewel['mods'])->toBe(['Allocates Beef', 'Allocates Beef']);
});

test('a modifier that takes away keeps the number its line shows', function () {
    $jewel = importedJewels(jewelText('UNIQUE', 'Flesh Crucible', ['19% less Damage', 'Blood Magic'], 'Diamond'))[700];

    // The raw roll is -20 to -10, shown as 20 to 10.
    expect($jewel['item']['uniqueMods'])->toBe([['id' => 'UniqueVivisectionPriceDamage1', 'values' => [-19]]]);
});

test('a modifier keeps the marks its line has', function () {
    $jewel = importedJewels(jewelText('RARE', 'Dread Shine', [
        '{prefix}{fractured}7% increased Armour',
        '{tags:life}{crafted}{custom}Something of its own',
        '8% increased Life',
    ]))[700];

    expect(array_map(fn (array $stat): array => array_intersect_key($stat, ['text' => 1, 'fractured' => 1, 'crafted' => 1, 'desecrated' => 1]), $jewel['item']['stats']))->toBe([
        ['text' => '7% increased Armour', 'fractured' => true],
        ['text' => '8% increased Life'],
        ['text' => 'Something of its own', 'crafted' => true],
    ]);
});

test('of two lines worded alike the marked one alone is marked', function () {
    $stats = importedJewels(jewelText('RARE', 'Dread Shine', ['A line', '{crafted}A line']))[700]['item']['stats'];

    expect(array_column($stats, 'crafted'))->toBe([true]);
});

test('a unique keeps the mark of its own modifier', function () {
    $jewel = importedJewels(jewelText('UNIQUE', 'Red Nightmare', ['{desecrated}7% increased Fire Damage']))[700];

    expect($jewel['item']['uniqueMods'])->toBe([['id' => 'UniqueRed1', 'values' => [7], 'desecrated' => true]]);
});

test('a jewel with a line none of its options has stays as text, no option taken for it', function () {
    $jewel = importedJewels(jewelText('UNIQUE', 'Flesh Crucible', ['Ancestral Bond', '15% less maximum Mana'], 'Diamond'))[700];

    expect($jewel['mods'])->toBe(['Ancestral Bond', '15% less maximum Mana'])
        ->and($jewel)->not->toHaveKey('item');
});

test('a jewel known by its text alone is read into its item for the editor', function () {
    $read = fn (array $jewel) => test()->postJson(route('tree.jewelItem'), ['jewel' => $jewel])->assertOk();

    $rare = $read(['name' => 'Doom Heart', 'rarity' => 'RARE', 'baseType' => 'Ruby', 'mods' => ["7% increased Armour\n8% increased Damage", 'Wins every fight']]);

    expect($rare->json('item.base'))->toBe(['type' => 'base', 'id' => 'Ruby'])
        ->and(array_column($rare->json('item.stats'), 'text', 'modId'))->toBe(['JewelArmour1' => '7% increased Armour', 'JewelDamage1' => '8% increased Damage', '' => 'Wins every fight'])
        ->and(array_keys($rare->json('references')))->toBe(['base:Ruby'])
        ->and(array_keys($rare->json('mods')))->toBe(['JewelArmour1', 'JewelDamage1'])
        ->and($read(['name' => 'Red Nightmare', 'rarity' => 'UNIQUE', 'baseType' => 'Ruby', 'mods' => ['7% increased Fire Damage']])->json('item.uniqueMods'))->toBe([['id' => 'UniqueRed1', 'values' => [7]]])
        ->and($read(['name' => 'Invented', 'rarity' => 'RARE', 'baseType' => 'Nothing Known', 'mods' => ['A line']])->json('item'))->toBeNull()
        ->and($read(['name' => ['odd'], 'mods' => 'A line'])->json('item'))->toBeNull();
});
