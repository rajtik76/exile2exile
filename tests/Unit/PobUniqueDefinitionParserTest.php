<?php

use App\Pob\Uniques\PobUniqueDefinitionParser;

/**
 * @param  list<string>  $blocks
 * @return array<string, array<string, mixed>>
 */
function parseExport(array $blocks): array
{
    $lua = "return {\n[[\n".implode("\n]],[[\n", $blocks)."\n]],\n}";

    return array_column((new PobUniqueDefinitionParser)->parse($lua), null, 'unique');
}

test('the current version keeps its mods, its variant groups become choices', function () {
    $byrnabas = parseExport([<<<'LUA'
        Byrnabas
        Wide Belt
        Version: Pre 0.1.1
        Version: Current
        Variant: Lightning
        Variant: Cold
        Base Implicits: false
        Implicits: 2
        {version:1}BeltImplicitCharmSlots1
        {version:2}BeltImplicitCharmSlots2
        UniqueIncreasedMana9
        {version:1}UniqueLightningResist7[20,30]
        {version:2}{variant:1}{group:1}UniqueByrnabasLightningVariation1
        {version:2}{variant:2}{group:1}UniqueByrnabasColdVariation1
        LUA])['Byrnabas'];

    expect($byrnabas)->toBe([
        'unique' => 'Byrnabas',
        'base' => 'Wide Belt',
        'baseImplicits' => false,
        'implicits' => [['id' => 'BeltImplicitCharmSlots2']],
        'explicits' => [
            ['id' => 'UniqueIncreasedMana9'],
            ['id' => 'UniqueByrnabasLightningVariation1', 'when' => ['group1' => ['1']]],
            ['id' => 'UniqueByrnabasColdVariation1', 'when' => ['group1' => ['2']]],
        ],
        'choices' => [['id' => 'group1', 'label' => 'Variant', 'options' => [['id' => '1', 'label' => 'Lightning'], ['id' => '2', 'label' => 'Cold']]]],
    ]);
});

test('a variant that stands for an old version goes, its lines with it', function () {
    $ring = parseExport([<<<'LUA'
        Safrin's Resolve
        Ring
        Variant: Pre 0.5.0
        Variant: Current
        Sockets: J
        UniqueAllAttributes9
        {variant:1}UniqueFireResistanceNoPenalty1
        {variant:2}UniqueColdAndLightningResPerFireResItem1
        LUA])["Safrin's Resolve"];

    expect($ring['jewelSockets'])->toBe(1)
        ->and($ring['explicits'])->toBe([['id' => 'UniqueAllAttributes9'], ['id' => 'UniqueColdAndLightningResPerFireResItem1']])
        ->and($ring)->not->toHaveKey('choices');
});

test('alt variants are choices of their own, a line listed once for each', function () {
    $belt = parseExport([<<<'LUA'
        Mageblood
        Utility Belt
        Has Alt Variant: true
        Variant: Legacy of Ruby
        Variant: Legacy of Topaz
        {variant:1}Legacy of Ruby
        {variant:2}UniqueTopazLegacy1[10,20]
        LUA])['Mageblood'];

    expect(array_column($belt['choices'], 'id'))->toBe(['variant', 'alt1'])
        ->and($belt['explicits'])->toBe([
            ['text' => 'Legacy of Ruby', 'when' => ['variant' => ['1']]],
            ['text' => 'Legacy of Ruby', 'when' => ['alt1' => ['1']]],
            ['id' => 'UniqueTopazLegacy1', 'rolls' => [[10, 20]], 'when' => ['variant' => ['2']]],
            ['id' => 'UniqueTopazLegacy1', 'rolls' => [[10, 20]], 'when' => ['alt1' => ['2']]],
        ]);
});

test('one name on several bases is one unique, its base a choice', function () {
    $spectrum = parseExport([
        "Grand Spectrum\nRuby\nUniqueMaximumLifePerStackableJewel1",
        "Grand Spectrum\nEmerald\nUniqueMaximumSpiritPerStackableJewel1",
    ])['Grand Spectrum'];

    expect($spectrum['base'])->toBe('Ruby')
        ->and($spectrum['choices'])->toBe([['id' => 'base', 'label' => 'Base', 'options' => [
            ['id' => 'Ruby', 'label' => 'Ruby', 'base' => 'Ruby'],
            ['id' => 'Emerald', 'label' => 'Emerald', 'base' => 'Emerald'],
        ]]])
        ->and($spectrum['explicits'])->toBe([
            ['when' => ['base' => ['Ruby']], 'id' => 'UniqueMaximumLifePerStackableJewel1'],
            ['when' => ['base' => ['Emerald']], 'id' => 'UniqueMaximumSpiritPerStackableJewel1'],
        ]);
});

test('the base of the current version, the item flags left out', function () {
    $braid = parseExport([<<<'LUA'
        Midnight Braid
        {version:1}Rawhide Belt
        {version:2}Linen Belt
        Version: Pre 1.0.0
        Version: Current
        Corrupted
        UniqueIncreasedMana9
        LUA])['Midnight Braid'];

    expect($braid['base'])->toBe('Linen Belt')
        ->and($braid['explicits'])->toBe([['id' => 'UniqueIncreasedMana9']]);
});

test('jewel sockets alone, no mods', function () {
    expect(parseExport(["Tabula Rasa\nGarment\nSockets: J J J J J J"])['Tabula Rasa'])
        ->toBe(['unique' => 'Tabula Rasa', 'base' => 'Garment', 'baseImplicits' => true, 'jewelSockets' => 6, 'explicits' => []]);
});

test('a jewel keeps the size of its radius', function () {
    $jewel = parseExport([<<<'LUA'
        Heroic Tragedy
        Timeless Jewel
        Limited to: 1 Historic
        Radius: Very Large
        Passives in radius are Conquered by the Kalguur
        Historic
        LUA])['Heroic Tragedy'];

    expect($jewel['radius'])->toBe('Very Large')
        ->and($jewel['explicits'][0])->toBe(['text' => 'Passives in radius are Conquered by the Kalguur']);
});
