<?php

declare(strict_types=1);

use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\EquippedItem;
use App\Pob\IconResolver;
use App\Pob\Uniques\PobUniqueStore;
use App\Support\Planner\PlanItemRules;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobPlanMapper;

/**
 * Gloves of a Martial Artist with Way of the Stonefist: a PoB export has them on Fists of
 * Stone, each of their mods the one the game puts in its place.
 */
beforeEach(function () {
    $mod = fn (string $stat, string $text, int $min, int $max, array $more = []): array => [
        'name' => null, 'domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [$text],
        'rolls' => [['stat' => $stat, 'min' => $min, 'max' => $max, 'displayMin' => $min, 'displayMax' => $max]], ...$more,
    ];
    $gloves = ['rarity' => 'normal', 'itemClass' => 'Gloves', 'gearCategory' => 'Gloves', 'inventoryType' => 'Gloves', 'rarities' => ['normal', 'magic', 'rare', 'unique'], 'maxSockets' => 1, 'socketCap' => 3, 'canBeCorrupted' => true];

    fakeGameData(files: [
        'resources/poe2/ggpk/items.json' => [
            'Stitched Gloves' => $gloves,
            'Fists of Stone' => [...$gloves, 'unmodifiable' => true, 'implicits' => ['HandWrapsImplicit']],
            'Viper Cap' => [...$gloves, 'itemClass' => 'Helmet', 'gearCategory' => 'Helmet', 'inventoryType' => 'Helm'],
        ],
        'resources/poe2/ggpk/implicit_mods.json' => [
            'HandWrapsImplicit' => $mod('evasion_per_level', 'Has +3 to Evasion Rating per 2 player levels', 3, 3, ['transformedFrom' => null]),
        ],
        'resources/poe2/ggpk/unique_mods.json' => [
            'HandWrapsImplicit' => $mod('evasion_per_level', 'Has +3 to Evasion Rating per 2 player levels', 3, 3, ['transformedFrom' => null]),
            'UniqueSpeed1' => $mod('attack_speed', '(10-15)% increased Attack Speed', 10, 15),
            'HandWrapsUniqueSpeed1' => $mod('more_attack_speed', '(4-8)% more Attack Speed', 4, 8, ['transformedFrom' => 'UniqueSpeed1']),
            'UniqueMana1' => $mod('mana', '+(40-60) to maximum Mana', 40, 60),
            'CorruptionLife1' => $mod('life', '+(20-30) to maximum Life', 20, 30),
        ],
        'resources/poe2/ggpk/corruptions.json' => ['CorruptionLife1'],
    ]);
    fakePobUniquesRoot();

    app(PobUniqueStore::class)->write([
        'Caress' => ['unique' => 'Caress', 'base' => 'Stitched Gloves', 'explicits' => [['id' => 'UniqueSpeed1', 'rolls' => [[12, 15]]], ['id' => 'UniqueMana1']]],
        'Crown' => ['unique' => 'Crown', 'base' => 'Viper Cap', 'explicits' => [['id' => 'UniqueMana1']]],
    ], 'repo@sha');
});

/**
 * @param  list<string>  $mods
 * @param  list<string>  $enchants
 * @return array<string, mixed>
 */
function importedGloves(string $baseType, array $mods, array $enchants = [], string $rarity = 'UNIQUE'): array
{
    $gloves = new EquippedItem(slot: 'Gloves', rarity: $rarity, name: 'Caress', baseType: $baseType, itemLevel: null, implicitsCount: 0, mods: $mods, enchants: $enchants);
    $snapshot = new BuildSnapshot(level: 80, class: 'Monk', ascendancy: null, classId: 3, treeVersion: '0.5', passiveNodes: [], skillGroups: [], items: [$gloves]);

    return app(PobPlanMapper::class)->map($snapshot)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['gloves'];
}

/** @return list<string> */
function gloveErrors(string $unique, array $uniqueMods, ?string $wornAs): array
{
    $item = ['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => $unique], 'uniqueMods' => $uniqueMods, ...($wornAs === null ? [] : ['wornAs' => $wornAs])];

    return app(PlanItemRules::class)->errors('gloves', $item);
}

test('a unique worn as Fists of Stone has the transformed mods at their own ranges, on that base', function () {
    $definition = app(IconResolver::class)->uniqueDefinition('Caress', 'Fists of Stone');

    expect($definition)->toMatchArray([
        'base' => 'Fists of Stone',
        'implicits' => [['id' => 'HandWrapsImplicit']],
        // A mod without a transformed one stays.
        'explicits' => [['id' => 'HandWrapsUniqueSpeed1'], ['id' => 'UniqueMana1']],
    ]);
});

test('only gloves turn into Fists of Stone, and only into such a base', function (string $unique, string $base) {
    $icons = app(IconResolver::class);

    expect($icons->uniqueDefinition($unique, $base))->toBe($icons->uniqueDefinition($unique))
        ->and(gloveErrors($unique, [], $base))->toContain("This item does not turn into {$base}.");
})->with([
    'a helmet' => ['Crown', 'Fists of Stone'],
    'an ordinary base' => ['Caress', 'Viper Cap'],
    'an unknown base' => ['Caress', 'Nothing Known'],
]);

test('the reference of gloves has what they turn into, that of another unique does not', function () {
    $icons = app(IconResolver::class);
    $gloves = $icons->resolveReference('unique', 'Caress');
    $helmet = $icons->resolveReference('unique', 'Crown');

    expect(array_keys($gloves['baseItems']))->toBe(['Stitched Gloves', 'Fists of Stone'])
        ->and(array_keys($gloves['uniqueMods']))->toContain('UniqueSpeed1', 'HandWrapsUniqueSpeed1')
        ->and(array_keys($helmet['baseItems']))->toBe(['Viper Cap']);
});

test('an import reads gloves on Fists of Stone by their transformed mods', function () {
    $gloves = importedGloves('Fists of Stone', ['7% more Attack Speed', '+50 to maximum Mana']);

    expect($gloves)->toMatchArray([
        'base' => ['type' => 'unique', 'id' => 'Caress'],
        'wornAs' => 'Fists of Stone',
        'corrupted' => false,
        'stats' => [],
    ])->and(array_column($gloves['uniqueMods'], 'values', 'id'))->toMatchArray(['HandWrapsUniqueSpeed1' => [7], 'UniqueMana1' => [50]])
        ->and(gloveErrors('Caress', $gloves['uniqueMods'], 'Fists of Stone'))->toBe([])
        ->and(gloveErrors('Caress', $gloves['uniqueMods'], null))->not->toBe([]);
});

test('an import of gloves on their own base is as before', function () {
    $gloves = importedGloves('Stitched Gloves', ['13% increased Attack Speed']);

    expect($gloves)->not->toHaveKey('wornAs')
        ->and(array_column($gloves['uniqueMods'], 'values', 'id'))->toMatchArray(['UniqueSpeed1' => [13]]);
});

test('a corruption\'s enchantment tells that transformed gloves are corrupted', function () {
    $enchant = ['+25 to maximum Life'];

    expect(importedGloves('Fists of Stone', [], $enchant)['corrupted'])->toBeTrue()
        // The export of any other item says so itself.
        ->and(importedGloves('Stitched Gloves', [], $enchant)['corrupted'])->toBeFalse();
});

test('a stored item keeps the base it is worn as only where it is a unique', function () {
    $worn = fn (string $type, string $id, mixed $wornAs): ?array => PlanItemSchema::canonicalItem(['rarity' => $type === 'unique' ? 'unique' : 'normal', 'base' => ['type' => $type, 'id' => $id], 'wornAs' => $wornAs]);

    expect($worn('unique', 'Caress', 'Fists of Stone'))->toHaveKey('wornAs', 'Fists of Stone')
        ->and($worn('unique', 'Caress', ''))->not->toHaveKey('wornAs')
        ->and($worn('unique', 'Caress', ['Fists of Stone']))->not->toHaveKey('wornAs')
        ->and($worn('base', 'Stitched Gloves', 'Fists of Stone'))->not->toHaveKey('wornAs');
});
