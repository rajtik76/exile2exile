<?php

declare(strict_types=1);

use App\Pob\GameItemText;
use App\Pob\IconResolver;
use App\Pob\PobImport;
use App\Pob\Uniques\PobUniqueStore;
use App\Support\Planner\PlanItemRules;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\PlanReferences;
use App\Support\Planner\PobPlanMapper;

/**
 * The modifiers a Vaal Cultivation Orb puts on a corrupted Vaal unique in place of its own:
 * read by their ids off a text that says a line is one.
 */
beforeEach(function () {
    $mod = fn (string $stat, string $text, int $min, int $max, array $tags = [], array $more = []): array => [
        'name' => null, 'domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [$text], 'tagIds' => $tags,
        'rolls' => [['stat' => $stat, 'min' => $min, 'max' => $max, 'displayMin' => $min, 'displayMax' => $max]], ...$more,
    ];
    $gloves = ['tags' => ['gloves', 'default'], 'modDomain' => 'Item', 'modDomainId' => 1, 'rarity' => 'normal', 'itemClass' => 'Gloves', 'gearCategory' => 'Gloves', 'inventoryType' => 'Gloves', 'rarities' => ['normal', 'magic', 'rare', 'unique'], 'canBeCorrupted' => true];
    $unique = fn (string $origin): array => [...$gloves, 'rarity' => 'unique', 'origin' => ['id' => $origin, 'format' => "{$origin} {0}"]];

    fakeClassCatalog([
        'resources/poe2/ggpk/items.json' => [
            'Stitched Gloves' => $gloves,
            'Fists of Stone' => [...$gloves, 'unmodifiable' => true, 'implicits' => ['HandWrapsImplicit']],
            'Acuity' => $unique('Vaal'),
            'Caress' => $unique('Ezomyte'),
        ],
        'resources/poe2/ggpk/implicit_mods.json' => [
            'HandWrapsImplicit' => $mod('evasion', 'Has +3 to Evasion Rating per 2 player levels', 3, 3, [], ['transformedFrom' => null]),
        ],
        'resources/poe2/ggpk/unique_mods.json' => [
            'UniqueLife1' => $mod('life', '+(20-30) to maximum Life', 20, 30),
            'UniqueMana1' => $mod('mana', '+(40-60) to maximum Mana', 40, 60),
            'UniqueSpeed1' => $mod('speed', '(5-10)% increased Attack Speed', 5, 10),
            'HandWrapsUniqueSpeed1' => $mod('more_speed', '(4-8)% more Attack Speed', 4, 8, [], ['transformedFrom' => 'UniqueSpeed1']),
            'UniqueMutatedVaalShield1' => $mod('shield', '+(50-100) to maximum Energy Shield', 50, 100, ['mutatedunique_vaal', 'energy_shield']),
            'UniqueMutatedVaalShield2' => $mod('shield', '+(70-100) to maximum Energy Shield', 70, 100, ['mutatedunique_vaal', 'energy_shield']),
            'UniqueMutatedVaalDamage1' => $mod('damage', '30% increased Fire Damage', -30, 30, ['mutatedunique_vaal']),
            // Worded as one of the unique's own.
            'UniqueMutatedVaalMana1' => $mod('mana', '+(40-60) to maximum Mana', 40, 60, ['mutatedunique_vaal']),
            'UniqueMutatedUnaffectedByBleed1' => $mod('bleed', 'Unaffected by Bleeding', 1, 1, ['mutatedunique_vaal']),
            'UniqueMutatedVaalLeech1' => $mod('leech', 'Leech Life 25% faster', -25, 25, ['mutatedunique_vaal']),
            'HandWrapsUniqueMutatedVaalMana1' => $mod('attack', '(15-35)% increased Attack Damage', 15, 35, ['mutatedunique_vaal'], ['generationType' => 'Suffix', 'transformedFrom' => 'UniqueMutatedVaalMana1']),
        ],
    ]);
    fakePobUniquesRoot();

    $explicits = [['id' => 'UniqueLife1'], ['id' => 'UniqueMana1'], ['id' => 'UniqueSpeed1']];

    app(PobUniqueStore::class)->write([
        'Acuity' => ['unique' => 'Acuity', 'base' => 'Stitched Gloves', 'explicits' => $explicits],
        'Caress' => ['unique' => 'Caress', 'base' => 'Stitched Gloves', 'explicits' => $explicits],
    ], 'repo@sha');
});

/**
 * @param  list<string>  $lines  as Path of Building writes them
 * @return array<string, mixed>
 */
function importedVaalGloves(array $lines, string $name = 'Acuity', string $base = 'Stitched Gloves', bool $saysCorrupted = true): array
{
    $text = implode("\n", ['Rarity: UNIQUE', $name, $base, 'Implicits: 0', ...$lines, ...($saysCorrupted ? ['Corrupted'] : [])]);
    $xml = '<PathOfBuilding2><Build level="80" className="Witch" ascendClassName="None"/><Skills/><Tree activeSpec="1"><Spec treeVersion="0_5" classId="3" nodes=""/></Tree>'
        .'<Items activeItemSet="1"><Item id="1">'.htmlspecialchars($text).'</Item><ItemSet id="1"><Slot name="Gloves" itemId="1"/></ItemSet></Items></PathOfBuilding2>';
    $gloves = app(PobImport::class)->fromXml($xml)->items[0];

    return PlanItemSchema::canonicalItem(app(PobPlanMapper::class)->mapItem($gloves, 'gloves'));
}

test('a Vaal modifier is read by its id, where the item has it, and the one it replaced is gone', function () {
    $item = importedVaalGloves(['+25 to maximum Life', '{tags:mutatedunique_vaal,energy_shield}{range:0.8}+(50-100) to maximum Energy Shield', '7% increased Attack Speed']);

    expect($item['uniqueMods'])->toBe([
        ['id' => 'UniqueLife1', 'values' => [25]],
        ['id' => 'UniqueMutatedVaalShield1', 'values' => [90]],
        ['id' => 'UniqueSpeed1', 'values' => [7]],
    ])->and($item['absentLines'])->toBe(['UniqueMana1'])
        ->and($item['stats'])->toBe([]);
});

test('of Vaal modifiers worded alike the item has the one of the range its text gives, else the first it fits', function (string $line, string $id) {
    expect(array_column(importedVaalGloves(["{mutated}{$line}", '+50 to maximum Mana', '7% increased Attack Speed'])['uniqueMods'], 'id'))
        ->toBe([$id, 'UniqueMana1', 'UniqueSpeed1']);
})->with([
    'its range' => ['{range:0.5}+(70-100) to maximum Energy Shield', 'UniqueMutatedVaalShield2'],
    'no range' => ['+85 to maximum Energy Shield', 'UniqueMutatedVaalShield1'],
    'past its range' => ['+120 to maximum Energy Shield', 'UniqueMutatedVaalShield1'],
    'below zero, worded the other way around' => ['{range:0.9}(-30-30)% reduced Fire Damage', 'UniqueMutatedVaalDamage1'],
    'without Vaal in its id' => ['Unaffected by Bleeding', 'UniqueMutatedUnaffectedByBleed1'],
]);

test('a Vaal modifier worded as an own one is told by its mark alone', function () {
    $ids = fn (string $mark): array => array_column(importedVaalGloves(['+25 to maximum Life', "{$mark}+50 to maximum Mana", '7% increased Attack Speed'])['uniqueMods'], 'id');

    expect($ids(''))->toBe(['UniqueLife1', 'UniqueMana1', 'UniqueSpeed1'])
        ->and($ids('{mutated}'))->toBe(['UniqueLife1', 'UniqueMutatedVaalMana1', 'UniqueSpeed1']);
});

test('a unique whose own modifiers are all replaced has none of them', function () {
    $item = importedVaalGloves(['{mutated}+55 to maximum Energy Shield', '{mutated}+50 to maximum Mana']);

    expect(array_column($item['uniqueMods'], 'id'))->toBe(['UniqueMutatedVaalShield1', 'UniqueMutatedVaalMana1'])
        ->and($item['absentLines'])->toBe(['UniqueLife1', 'UniqueMana1', 'UniqueSpeed1']);
});

test('a line marked as a Vaal one stays text where none is worded so, or its unique takes none', function (string $name, string $line) {
    $item = importedVaalGloves(['+25 to maximum Life', "{mutated}{$line}"], $name);

    expect(array_column($item['uniqueMods'], 'id'))->toBe(['UniqueLife1'])
        ->and(array_column($item['stats'], 'text'))->toBe([$line]);
})->with([
    'an unknown one' => ['Acuity', 'Chaos Inoculation'],
    'another origin' => ['Caress', '+85 to maximum Energy Shield'],
]);

test('Fists of Stone have the Vaal modifiers of their own', function () {
    $item = importedVaalGloves(['+25 to maximum Life', '+50 to maximum Mana', '{mutated}20% increased Attack Damage'], base: 'Fists of Stone');

    expect($item['wornAs'])->toBe('Fists of Stone')
        ->and(array_column($item['uniqueMods'], 'id'))->toContain('HandWrapsUniqueMutatedVaalMana1')->not->toContain('HandWrapsUniqueSpeed1')
        ->and($item['absentLines'])->toBe(['UniqueSpeed1'])
        ->and(array_column(app(IconResolver::class)->itemDefinition($item)['explicits'], 'id'))->toBe(['UniqueLife1', 'UniqueMana1', 'HandWrapsUniqueMutatedVaalMana1']);
});

test('gloves with a Vaal modifier are corrupted where their text does not say so', function (string $base, string $line) {
    $item = importedVaalGloves(['+25 to maximum Life', '+50 to maximum Mana', "{mutated}{$line}"], base: $base, saysCorrupted: false);

    expect($item['corrupted'])->toBeTrue()
        ->and(app(PlanItemRules::class)->errors('gloves', $item))->toBe([]);
})->with([
    'Fists of Stone' => ['Fists of Stone', '20% increased Attack Damage'],
    'their own base' => ['Stitched Gloves', 'Unaffected by Bleeding'],
]);

test('a leech rate of either sign is read as the game and Path of Building word it', function (string $line, int $value) {
    expect(importedVaalGloves(['+25 to maximum Life', "{mutated}{$line}"])['uniqueMods'][1])
        ->toBe(['id' => 'UniqueMutatedVaalLeech1', 'values' => [$value]]);
})->with([
    'faster' => ['Leech Life 20% faster', 20],
    'slower' => ['Leech Life 20% slower', -20],
    'a range of the other word' => ['{range:0.1}Leech Life (-25-25)% slower', 20],
    'a range below zero' => ['{range:0.1}Leech Life (-25-25)% faster', -20],
]);

test('an item copied from the game says which of its modifiers are Vaal ones', function () {
    $item = app(GameItemText::class)->parse(implode("\n", [
        'Item Class: Gloves',
        'Rarity: Unique',
        'Acuity',
        'Stitched Gloves',
        '--------',
        'Item Level: 80',
        '--------',
        '{ Unique Modifier — Life }',
        '+25(20-30) to maximum Life',
        '{ Vaal Unique Modifier — Defences, Energy Shield }',
        '+90(70-100) to maximum Energy Shield',
        '--------',
        'Corrupted',
    ]));

    expect($item->vaalLines)->toBe(['+90 to maximum Energy Shield' => '+(70-100) to maximum Energy Shield'])
        ->and(array_column(app(PobPlanMapper::class)->mapItem($item, 'gloves')['uniqueMods'], 'id'))->toBe(['UniqueLife1', 'UniqueMutatedVaalShield2']);
});

test('a saved item has Vaal modifiers only where the game puts them', function (string $unique, bool $corrupted, array $ids, bool $isFit) {
    $errors = app(PlanItemRules::class)->errors('gloves', [
        'rarity' => 'unique',
        'base' => ['type' => 'unique', 'id' => $unique],
        'corrupted' => $corrupted,
        'uniqueMods' => array_map(static fn (string $id): array => ['id' => $id, 'values' => [80]], $ids),
    ]);

    expect($errors === [])->toBe($isFit);
})->with([
    'a corrupted Vaal unique' => ['Acuity', true, ['UniqueMutatedVaalShield1', 'UniqueMutatedVaalMana1'], true],
    'not corrupted' => ['Acuity', false, ['UniqueMutatedVaalShield1'], false],
    'three' => ['Acuity', true, ['UniqueMutatedVaalShield1', 'UniqueMutatedVaalShield2', 'UniqueMutatedVaalMana1'], false],
    'another origin' => ['Caress', true, ['UniqueMutatedVaalShield1'], false],
    'not one' => ['Acuity', true, ['UniqueMutatedVaalUnknown'], false],
]);

test('a page is given the Vaal modifiers its items have', function () {
    $item = ['base' => ['type' => 'unique', 'id' => 'Acuity'], 'uniqueMods' => [['id' => 'UniqueLife1', 'values' => [25]], ['id' => 'UniqueMutatedVaalShield1', 'values' => [90]], ['id' => 'UniqueMutatedVaalUnknown', 'values' => []]]];
    $map = PlanReferences::resolveMap(['sections' => [['items' => ['slots' => ['gloves' => $item]]]]], app(IconResolver::class));

    expect(array_keys($map))->toBe(['unique:Acuity', 'vaalMod:UniqueMutatedVaalShield1'])
        ->and($map['vaalMod:UniqueMutatedVaalShield1']['vaalMod']['tagIds'])->toContain('mutatedunique_vaal');
});

test('a page is given what a Vaal modifier is on Fists of Stone and off them', function (string $id, ?array $twin) {
    expect(app(IconResolver::class)->resolveReference('vaalMod', $id)['vaalTwin'])->toBe($twin);
})->with([
    'on them' => ['UniqueMutatedVaalMana1', ['id' => 'HandWrapsUniqueMutatedVaalMana1', 'values' => [35]]],
    'off them' => ['HandWrapsUniqueMutatedVaalMana1', ['id' => 'UniqueMutatedVaalMana1', 'values' => [60]]],
    'the same' => ['UniqueMutatedVaalShield1', null],
]);
