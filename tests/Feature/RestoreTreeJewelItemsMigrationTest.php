<?php

declare(strict_types=1);

use App\Pob\Uniques\PobUniqueStore;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    fakePobUniquesRoot();

    $jewel = ['rarity' => 'normal', 'itemClass' => 'Jewel', 'gearCategory' => 'Jewel', 'modDomain' => 'Item', 'tags' => ['jewel', 'default'], 'rarities' => ['magic', 'rare', 'unique']];

    fakeGameData([
        'resources/poe2/ggpk/items.json' => ['Ruby' => $jewel, 'Red Nightmare' => ['rarity' => 'unique', 'limit' => 1]],
        'resources/poe2/ggpk/mods.json' => [[
            'id' => 'JewelArmour1', 'name' => 'Armoured', 'domain' => 'Item', 'group' => 'Armour', 'type' => 'prefix', 'tier' => 1, 'level' => 1,
            'stats' => ['(5-10)% increased Armour'], 'rolls' => [['stat' => 'armour', 'min' => 5, 'max' => 10]], 'families' => ['Armour'], 'spawnWeights' => [['tag' => 'jewel', 'weight' => 1]],
        ]],
        'resources/poe2/ggpk/unique_mods.json' => [
            'UniqueRed1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ['(5-10)% increased Fire Damage'], 'rolls' => [['stat' => 'fire', 'min' => 5, 'max' => 10, 'displayMin' => 5, 'displayMax' => 10]]],
        ],
    ]);
    app(PobUniqueStore::class)->write([['unique' => 'Red Nightmare', 'base' => 'Ruby', 'explicits' => [['id' => 'UniqueRed1']]]], 'test');
});

/** @return array<string, mixed> */
function textJewel(string $name = 'Doom Heart', string $rarity = 'RARE', array $mods = ['7% increased Armour', 'Wins every fight']): array
{
    return ['name' => $name, 'rarity' => $rarity, 'baseType' => 'Ruby', 'mods' => $mods, 'icon' => null];
}

/**
 * The stored jewels of a plan and of a tree after the migration, the same before it.
 *
 * @param  array<int, array<string, mixed>>  $jewels
 * @return array{plan: array<int, array<string, mixed>>, tree: array<int, array<string, mixed>>}
 */
function migratedJewels(array $jewels, ?string $patch = null): array
{
    $patch ??= sameEraPatch();
    $allocation = ['allocated' => array_keys($jewels), 'jewels' => $jewels];
    $row = ['game_patch' => $patch, 'edit_token' => str_repeat('a', 64), 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'];
    DB::table('build_plans')->insert([...$row, 'slug' => 'jewelPlan001', 'title' => 'Plan', 'schema_version' => 7, 'data' => json_encode(['sections' => ['single' => ['tree' => ['allocation' => $allocation]], 'act-1' => ['items' => []]]])]);
    DB::table('shared_trees')->insert([...$row, 'slug' => 'jewelTree001', 'build' => json_encode(['className' => 'Witch', ...$allocation])]);

    (require database_path('migrations/2026_12_27_230000_restore_items_of_tree_jewels.php'))->up();

    expect(DB::table('build_plans')->value('updated_at'))->toStartWith('2026-01-01')
        ->and(DB::table('shared_trees')->value('updated_at'))->toStartWith('2026-01-01');

    return [
        'plan' => json_decode((string) DB::table('build_plans')->value('data'), true)['sections']['single']['tree']['allocation']['jewels'],
        'tree' => json_decode((string) DB::table('shared_trees')->value('build'), true)['jewels'],
    ];
}

test('a jewel stored as text gets its item, its text kept', function () {
    foreach (migratedJewels([700 => textJewel(), 701 => textJewel('Red Nightmare', 'UNIQUE', ['7% increased Fire Damage'])]) as $jewels) {
        expect(array_diff_key($jewels[700], ['item' => 1]))->toEqual(textJewel())
            ->and($jewels[700]['item'])->toMatchArray(['rarity' => 'rare', 'base' => ['type' => 'base', 'id' => 'Ruby'], 'name' => 'Doom Heart'])
            ->and(array_column($jewels[700]['item']['stats'], 'text', 'modId'))->toBe(['JewelArmour1' => '7% increased Armour', '' => 'Wins every fight'])
            ->and($jewels[701]['item']['uniqueMods'])->toBe([['id' => 'UniqueRed1', 'values' => [7]]]);
    }
});

test('a jewel that has its item, or is none the game has, stays as it is', function () {
    $edited = [...textJewel(), 'item' => ['rarity' => 'magic', 'base' => ['type' => 'base', 'id' => 'Ruby'], 'stats' => []]];
    $unknown = ['baseType' => 'Invented Jewel'] + textJewel();
    $before = [700 => $edited, 701 => $unknown, 702 => ['name' => 'Name alone']];

    foreach (migratedJewels($before) as $jewels) {
        expect($jewels)->toEqual($before);
    }
});

test('the jewels of an older era stay text', function () {
    foreach (migratedJewels([700 => textJewel()], olderEraPatch()) as $jewels) {
        expect($jewels[700])->toEqual(textJewel());
    }
});
