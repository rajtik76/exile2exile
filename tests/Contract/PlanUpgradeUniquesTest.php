<?php

declare(strict_types=1);

use App\Models\BuildPlan;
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

test('a runeforged base is the one whose implicits the item has, none where it has none', function (string $base, array $lines, string $id) {
    $item = upgradedUnique('Trephina', ['runeforgedBase' => $base, 'stats' => array_map(static fn (string $line): array => ['modId' => null, 'text' => $line, 'values' => []], $lines)]);

    expect(basename((string) $item['runeforgedBase']))->toBe($id);
})->with([
    'no line of any' => ['Runemastered Torment Club', [], 'FourOneHandMace13VerisiumUnique6'],
    'a line of one' => ['Runemastered Torment Club', ['+1.8 metres to Melee Strike Range'], 'FourOneHandMace13VerisiumUnique3'],
    'the line all of them have' => ['Runemastered Revered Vestments', ['Immune to Curses'], 'FourBodyStrInt11VerisiumUnique3'],
    'bases that differ in their skill alone' => ['Runemastered Venerable Defender', [], 'FourShieldStrDexUnique1VerisiumUnique1'],
    'nothing tells' => ['Runemastered Runic Fork', [], 'Runemastered Runic Fork'],
]);

/** The plan of a client from before the current version: its jewel in the tree by names. */
function namedPlan(array $overrides = []): array
{
    $data = PlanSchema::blank();
    $data['tabs'] = PlanSchema::baseTabs();
    $data['sections']['act-1']['items']['slots'] = ['ring1' => ['rarity' => 'rare', 'base' => ['type' => 'base', 'id' => 'Two-Stone Ring']]];

    return ['title' => 'Named', ...$data, 'description' => 'From an older tab.', ...$overrides];
}

test('a plan from a tab that says no version is brought to the current one', function () {
    $this->post(route('planner.store'), namedPlan())->assertSessionHasNoErrors();
    $plan = BuildPlan::sole();

    expect($plan->schema_version)->toBe(PlanSchema::CURRENT_VERSION)
        ->and($plan->data['sections']['act-1']['items']['slots']['ring1']['base']['id'])->toStartWith('Metadata/');
});

test('a draft no server upgraded is upgraded before it is checked', function () {
    $keystone = (string) array_search('Blood Magic', new StatNames(new GameDataStore)->of('local_vivisection_random_keystone_index'), true);
    $plan = namedPlan(['schemaVersion' => 8]);
    $plan['sections']['act-1']['items']['slots']['helmet'] = ['rarity' => 'rare', 'base' => ['type' => 'base', 'id' => 'Gold Circlet']];
    $plan['sections']['act-1']['tree']['allocation'] = ['allocated' => [], 'jewels' => [28475 => ['name' => 'Flesh Crucible', 'baseType' => 'Ruby', 'item' => ['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => 'Flesh Crucible'], 'picks' => ['keystone' => 'Blood Magic'], 'uniqueMods' => []]]]];

    $this->post(route('planner.store'), $plan)->assertSessionHasNoErrors();

    expect(BuildPlan::sole()->data['sections']['act-1']['tree']['allocation']['jewels'][28475]['item']['picks'])->toBe(['keystone' => $keystone]);
});
