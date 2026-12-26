<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\EquippedItem;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobPlanMapper;

/*
 * What a player puts on an item over its own mods - a corruption's enchantment, an instilled
 * notable, a Catalyst's quality - from a Path of Building import to a stored plan.
 */

/** @return array<string, mixed> */
function corruptionMod(string $line, int $min, int $max, array $weights): array
{
    return ['domain' => 'Item', 'generationType' => 'Corrupted', 'level' => 1, 'stats' => [$line], 'rolls' => [['stat' => 'mana', 'min' => $min, 'max' => $max]], 'spawnWeights' => $weights];
}

beforeEach(function () {
    $anywhere = [['tag' => 'default', 'weight' => 1]];

    fakeGameData(files: [
        'resources/poe2/ggpk/items.json' => [
            'Gold Amulet' => ['rarity' => 'normal', 'itemClass' => 'Amulet', 'gearCategory' => 'Amulet', 'tags' => ['amulet', 'default']],
            'Iron Hat' => ['rarity' => 'normal', 'itemClass' => 'Helmet', 'gearCategory' => 'Helmet', 'tags' => ['helmet', 'default']],
        ],
        'resources/poe2/ggpk/mods.json' => [],
        'resources/poe2/ggpk/corruptions.json' => ['CorruptionUpgradeJewelMana1', 'CorruptionManaElsewhere', 'CorruptionMana', 'CorruptionUpgradeMana', 'CorruptionLifeElsewhere', 'CorruptionUpgradeLife'],
        'resources/poe2/ggpk/unique_mods.json' => [
            'CorruptionUpgradeJewelMana1' => corruptionMod('+(20-25) to maximum Mana', 20, 25, $anywhere),
            'CorruptionManaElsewhere' => corruptionMod('+(20-25) to maximum Mana', 20, 25, [['tag' => 'helmet', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]),
            'CorruptionMana' => corruptionMod('+(20-25) to maximum Mana', 20, 25, [['tag' => 'amulet', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]),
            'CorruptionUpgradeMana' => corruptionMod('+(40-50) to maximum Mana', 40, 50, [['tag' => 'default', 'weight' => 0]]),
            'CorruptionLifeElsewhere' => corruptionMod('+(20-25) to maximum Life', 20, 25, [['tag' => 'helmet', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]),
            'CorruptionUpgradeLife' => corruptionMod('+(20-25) to maximum Life', 20, 25, []),
            'UniqueMana' => corruptionMod('+(20-25) to maximum Mana', 20, 25, $anywhere),
            'GrantedPassive' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [], 'rolls' => [['stat' => 'mod_granted_passive_hash', 'min' => 0, 'max' => 0]]],
        ],
        'public/tree/current/data.json' => ['nodes' => [
            '7' => ['skill' => 7, 'name' => 'Beef', 'isNotable' => true, 'stats' => []],
            '8' => ['skill' => 8, 'name' => 'Nothing Known', 'isKeystone' => true, 'stats' => []],
        ], 'classes' => []],
        'public/tree/current/instilled-passives.json' => [
            ['skill' => 7, 'name' => 'Beef', 'stats' => []],
            // Two passives of one name.
            ['skill' => 9, 'name' => 'Twins', 'stats' => []],
            ['skill' => 10, 'name' => 'Twins', 'stats' => []],
        ],
        'public/tree/current/quality-types.json' => [
            'JewelleryQualityMana' => ['name' => 'Quality (Mana Modifiers)', 'catalyst' => 'Neural Catalyst', 'itemClasses' => ['Ring', 'Amulet'], 'tags' => ['mana'], 'implicits' => true, 'explicits' => true],
            'CurrencyJewelQualityMana' => ['name' => 'Quality (Mana Modifiers)', 'catalyst' => 'Refined Neural Catalyst', 'itemClasses' => ['Jewel'], 'tags' => ['mana'], 'implicits' => true, 'explicits' => true],
        ],
    ]);
});

/** @return array<string, mixed> */
function importedAmulet(array $enchants): array
{
    $amulet = new EquippedItem(slot: 'Amulet', rarity: 'RARE', name: 'Dusk Heart', baseType: 'Gold Amulet', itemLevel: null, implicitsCount: 0, mods: [], itemClass: 'Amulet', quality: 40, corrupted: true, enchants: $enchants, mirrored: true, qualityKind: 'Neural');
    $snapshot = new BuildSnapshot(level: 80, class: 'Witch', ascendancy: null, classId: 3, treeVersion: '0.5', passiveNodes: [], skillGroups: [], items: [$amulet]);

    return PlanSchema::canonicalize(app(PobPlanMapper::class)->map($snapshot))['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['amulet'];
}

test('an import keeps what was put on an item by mod id, a line no mod has as text', function () {
    $amulet = importedAmulet(['Allocates Beef', '+22 to maximum Mana', 'Allocates Nothing Known']);

    expect($amulet)->toMatchArray([
        'enchants' => [['id' => 'GrantedPassive', 'values' => [7]], ['id' => 'CorruptionMana', 'values' => [22]]],
        'qualityType' => 'JewelleryQualityMana',
        'mirrored' => true,
        'foil' => false,
    ])->and(array_column($amulet['stats'], 'text'))->toBe(['Allocates Nothing Known']);
});

test('of corruptions worded alike the one with the value in its range is taken', function () {
    expect(importedAmulet(['+44 to maximum Mana'])['enchants'])->toBe([['id' => 'CorruptionUpgradeMana', 'values' => [44]]]);
});

test('a corruption that weighs nothing anywhere is taken over one of other bases', function () {
    expect(importedAmulet(['+22 to maximum Life'])['enchants'])->toBe([['id' => 'CorruptionUpgradeLife', 'values' => [22]]]);
});

/** @return array<string, mixed> */
function planWithEnchanted(string $slot, array $item): array
{
    $data = PlanSchema::blank();
    $data['tabs'] = PlanSchema::baseTabs();
    $data['sections']['act-1']['items']['slots'] = [$slot => $item];

    return [...$data, 'title' => 'Enchanted', 'description' => 'What was put on its items.'];
}

test('a plan stores and names what was put on an item', function () {
    $this->post(route('planner.store'), planWithEnchanted('amulet', [
        'rarity' => 'normal',
        'base' => ['type' => 'base', 'id' => 'Gold Amulet'],
        'props' => ['quality' => 20],
        'qualityType' => 'JewelleryQualityMana',
        'mirrored' => true,
        'enchants' => [['id' => 'GrantedPassive', 'values' => [7]], ['id' => 'CorruptionMana', 'values' => [22]]],
    ]))->assertValid();

    $plan = BuildPlan::sole();

    $this->get(route('planner.show', $plan))->assertInertia(fn ($page) => $page
        ->has('plan.sections.act-1.items.slots.amulet.enchants', 2)
        ->where('references.passive:7.name', 'Beef')
        ->where('references.enchant:CorruptionMana.enchant.stats.0', '+(20-25) to maximum Mana'));

    $this->get(route('planner.markdown', $plan))
        ->assertSee('Quality (Mana Modifiers): 20%')
        ->assertSee('Mirrored')
        ->assertSee('Allocates Beef (enchantment)');
});

test('what no item can have put on it is refused', function (string $slot, array $item) {
    $this->post(route('planner.store'), planWithEnchanted($slot, $item))->assertInvalid(["sections.act-1.items.slots.{$slot}"]);
})->with([
    'a mod that is no enchantment' => ['amulet', ['base' => ['type' => 'base', 'id' => 'Gold Amulet'], 'enchants' => [['id' => 'UniqueMana', 'values' => [22]]]]],
    'a passive nothing instils' => ['amulet', ['base' => ['type' => 'base', 'id' => 'Gold Amulet'], 'enchants' => [['id' => 'GrantedPassive', 'values' => [8]]]]],
    'no value for its roll' => ['amulet', ['base' => ['type' => 'base', 'id' => 'Gold Amulet'], 'enchants' => [['id' => 'GrantedPassive', 'values' => []]]]],
    'a catalyst on a helmet' => ['helmet', ['base' => ['type' => 'base', 'id' => 'Iron Hat'], 'props' => ['quality' => 20], 'qualityType' => 'JewelleryQualityMana']],
]);

test('the editor resolves what an enchantment names', function () {
    $this->postJson(route('planner.references.resolve'), ['refs' => [['type' => 'enchant', 'id' => 'GrantedPassive'], ['type' => 'passive', 'id' => '7'], ['type' => 'enchant', 'id' => 'UniqueMana']]])
        ->assertOk()
        ->assertJsonPath('references.passive:7.name', 'Beef')
        ->assertJsonPath('references.enchant:GrantedPassive.enchant.rolls.0.stat', 'mod_granted_passive_hash')
        ->assertJsonMissingPath('references.enchant:UniqueMana');
});

test('a name two passives have says neither, and stays as text', function () {
    $amulet = importedAmulet(['Allocates Twins', 'Allocates Beef']);

    expect($amulet['enchants'])->toBe([['id' => 'GrantedPassive', 'values' => [7]]])
        ->and(array_column($amulet['stats'], 'text'))->toBe(['Allocates Twins']);
});
