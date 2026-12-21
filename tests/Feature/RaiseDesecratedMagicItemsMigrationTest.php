<?php

use Illuminate\Support\Facades\DB;

beforeEach(function () {
    fakeGameData(['resources/poe2/ggpk/mods.json' => [
        ['id' => 'BoneLife1', 'name' => 'of the Marrow', 'domain' => 'Unveiled', 'group' => 'BoneLife', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 30, 'max' => 40]], 'families' => ['BoneLife'], 'spawnWeights' => [['tag' => 'body_armour', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],
        ['id' => 'IncreasedLife1', 'name' => 'Hale', 'domain' => 'Item', 'group' => 'IncreasedLife', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 5, 'max' => 15]], 'families' => ['IncreasedLife'], 'spawnWeights' => [['tag' => 'default', 'weight' => 1]]],
    ]]);
});

/**
 * @param  array<string, mixed>  $slots
 */
function insertDesecrationPlan(string $slug, array $slots): void
{
    DB::table('build_plans')->insert(['slug' => $slug, 'edit_token' => str_repeat('a', 64), 'title' => 'Plan', 'schema_version' => 4, 'game_patch' => sameEraPatch(), 'data' => json_encode(['sections' => ['single' => ['items' => ['slots' => $slots]]]]), 'created_at' => now(), 'updated_at' => now()]);
}

/**
 * @return array<string, mixed>
 */
function desecrationPlanSlots(string $slug): array
{
    return json_decode((string) DB::table('build_plans')->where('slug', $slug)->value('data'), true)['sections']['single']['items']['slots'];
}

test('a magic item or jewel with a desecrated mod is raised to rare, the rest kept', function () {
    $mod = fn (string $id): array => ['modId' => $id, 'text' => '', 'values' => [10]];

    insertDesecrationPlan('desecrated01', [
        'body' => ['rarity' => 'magic', 'stats' => [$mod('BoneLife1')], 'jewels' => [null, ['rarity' => 'magic', 'stats' => [$mod('BoneLife1')]]]],
        'helmet' => ['rarity' => 'magic', 'stats' => [$mod('IncreasedLife1')]],
        'gloves' => ['rarity' => 'rare', 'stats' => [$mod('BoneLife1')]],
    ]);

    (require database_path('migrations/2026_12_21_165008_raise_desecrated_magic_items_to_rare.php'))->up();

    $slots = desecrationPlanSlots('desecrated01');

    expect($slots['body']['rarity'])->toBe('rare')
        ->and($slots['body']['jewels'][0])->toBeNull()
        ->and($slots['body']['jewels'][1]['rarity'])->toBe('rare')
        ->and($slots['helmet']['rarity'])->toBe('magic')
        ->and($slots['gloves']['rarity'])->toBe('rare');
});
