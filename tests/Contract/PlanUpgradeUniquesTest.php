<?php

declare(strict_types=1);

use App\Pob\GameData\GameDataStore;
use App\Pob\GameData\StatNames;
use App\Support\Planner\PlanItemRules;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\PlanSchema;

/**
 * Uniques of a plan of version 8 brought to the current one on the real data.
 */
function upgradedUnique(string $id, array $item): array
{
    return PlanSchema::normalize(['mode' => 'single', 'sections' => ['single' => ['items' => ['slots' => ['helmet' => ['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => $id], ...$item]]]]]], 8)['sections']['single']['items']['slots']['helmet'];
}

const UNKNOWN_LINE = ['modId' => null, 'text' => 'A line no unique has', 'values' => []];

test('a line of text nothing is known of brings no mods of the definition', function () {
    $item = upgradedUnique('Constricting Command', ['stats' => [UNKNOWN_LINE], 'absentLines' => ['UniqueIncreasedLife49'], 'uniqueMods' => []]);

    expect($item['uniqueMods'])->toBe([])
        ->and($item['absentLines'])->toBe(['UniqueIncreasedLife49'])
        ->and(array_column($item['stats'], 'text'))->toBe(['A line no unique has']);
});

test('an option by its name brings its own mod, beside a line of text too', function (array $stats) {
    $keystone = (string) array_search('Blood Magic', new StatNames(new GameDataStore)->of('local_vivisection_random_keystone_index'), true);
    $item = upgradedUnique('Flesh Crucible', ['picks' => ['keystone' => 'Blood Magic'], 'stats' => $stats, 'uniqueMods' => []]);

    expect($item['picks'])->toBe(['keystone' => $keystone])
        ->and($item['uniqueMods'])->toEqual([['id' => 'UniqueRandomKeystoneFromTable1', 'values' => [(int) $keystone]]]);
})->with(['alone' => [[]], 'with a line of text' => [[UNKNOWN_LINE]]]);

test('an option offered no more stays as its line, and the item can be saved', function (string $unique, array $picks, string $line) {
    $item = upgradedUnique($unique, ['picks' => $picks, 'uniqueMods' => []]);

    expect($item['picks'])->toBe([])
        ->and($item['uniqueMods'])->toBe([])
        ->and($item['absentLines'])->toHaveCount(1)
        ->and(array_column($item['stats'], 'text'))->toBe([$line])
        ->and(app(PlanItemRules::class)->errors('jewel', $item))->toBe([]);
})->with([
    'a skill' => ['Prism of Belief', ['skill' => 'Abyssal Apparition', 'level' => '2'], '+2 to Level of all Abyssal Apparition Skills'],
    'a keystone' => ['Flesh Crucible', ['keystone' => 'Trarthan Ingenuity'], 'Trarthan Ingenuity'],
]);

test('a line keeps the mod it is worded as, whatever the game calls that', function () {
    $ids = array_filter(array_keys(new GameDataStore()->load('ggpk/unique_mods.json')), static fn (string $id): bool => preg_match('/^\w+$/', $id) !== 1);
    $ids[] = "AbyssModRingAmuletAmanamuPrefixMinionDamageIfYou'veHitRecently";

    foreach ($ids as $id) {
        expect(PlanItemSchema::canonicalItem(['stats' => [['text' => 'A line', 'wordedAs' => $id]]])['stats'][0]['wordedAs'] ?? null)->toBe($id);
    }
});
