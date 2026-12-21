<?php

use Illuminate\Support\Facades\DB;

function renameUniqueKeysMigration(): object
{
    return require database_path('migrations/2026_12_21_111312_rename_unique_keys_to_in_game_names.php');
}

/**
 * @param  array<string, mixed>  $data
 */
function insertPlanData(string $slug, string $patch, array $data): void
{
    DB::table('build_plans')->insert(['slug' => $slug, 'edit_token' => str_repeat('a', 64), 'title' => 'Plan', 'schema_version' => 4, 'game_patch' => $patch, 'data' => json_encode($data), 'created_at' => now(), 'updated_at' => now()]);
}

/**
 * @return array<string, mixed>
 */
function planData(string $slug): array
{
    return json_decode((string) DB::table('build_plans')->where('slug', $slug)->value('data'), true);
}

test('a live plan names its uniques by the name the game shows', function () {
    insertPlanData('livePlan0001', sameEraPatch(), [
        'description' => 'Wear {{unique:Kingsguard|Kingsguard}} and {{unique:Grand Spectrum, Ruby|Grand Spectrum}}.',
        'sections' => ['single' => ['items' => ['slots' => [
            'body' => ['base' => ['type' => 'unique', 'id' => 'Kingsguard'], 'name' => 'Kingsguard'],
            'ring1' => ['base' => ['type' => 'unique', 'id' => "Sekhema's Resolve Fire"], 'name' => ''],
            'belt' => ['base' => ['type' => 'base', 'id' => 'Kingsguard'], 'name' => 'Kingsguard'],
        ]]]],
    ]);

    renameUniqueKeysMigration()->up();

    $data = planData('livePlan0001');
    $slots = $data['sections']['single']['items']['slots'];

    expect($data['description'])->toBe('Wear {{unique:The Biting Gale|The Biting Gale}} and {{unique:Grand Spectrum, Ruby|Grand Spectrum}}.')
        ->and($slots['body'])->toBe(['base' => ['type' => 'unique', 'id' => 'The Biting Gale'], 'name' => 'The Biting Gale'])
        ->and($slots['ring1']['base']['id'])->toBe("Safrin's Resolve")
        ->and($slots['belt'])->toBe(['base' => ['type' => 'base', 'id' => 'Kingsguard'], 'name' => 'Kingsguard']);
});

test('a plan of an older era keeps the names its archived data uses', function () {
    insertPlanData('oldPlan00001', olderEraPatch(), [
        'sections' => ['single' => ['items' => ['slots' => [
            'body' => ['base' => ['type' => 'unique', 'id' => 'Kingsguard'], 'name' => 'Kingsguard'],
        ]]]],
    ]);

    renameUniqueKeysMigration()->up();

    expect(planData('oldPlan00001')['sections']['single']['items']['slots']['body']['base']['id'])->toBe('Kingsguard');
});
