<?php

declare(strict_types=1);

use App\Pob\IconResolver;
use App\Pob\PobImport;
use App\Pob\Uniques\PobUniqueDefinitionParser;
use App\Pob\Uniques\PobUniqueStore;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobPlanMapper;
use App\Tree\ClassCatalog;

/*
 * A unique with PoB variants: PoB exports every variant's lines tagged {variant:N} plus the
 * item's own pick, and only the picked variant's lines are the item's mods. Its definition
 * (trimmed copies of PoB's Export/Uniques entries: sceptre.lua Guiding Palm, jewel.lua
 * Grand Spectrum) offers the variants as a choice, and one name on several bases as one.
 */
beforeEach(function () {
    $mod = static fn (string $text, array $rolls): array => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [$text], 'rolls' => $rolls];
    $roll = static fn (int $min, int $max): array => ['stat' => 's', 'min' => $min, 'max' => $max];

    fakeGameData(
        files: [
            'resources/poe2/ggpk/items.json' => [
                'Guiding Palm' => ['icon' => 'Uniques/GuidingPalm.png', 'rarity' => 'unique', 'category' => 'Sceptre'],
                'Grand Spectrum' => ['icon' => 'Uniques/GrandSpectrum.png', 'rarity' => 'unique', 'category' => 'Jewel'],
                'Shrine Sceptre' => ['icon' => 'Bases/ShrineSceptre.png', 'itemClass' => 'Sceptre', 'gearCategory' => 'Sceptre'],
            ],
            'resources/poe2/ggpk/unique_mods.json' => [
                'UniqueAlliesFire1' => $mod('Allies in your Presence deal (15-23) to (28-35) added Attack Fire Damage', [$roll(15, 23), $roll(28, 35)]),
                'UniqueAlliesCold1' => $mod('Allies in your Presence deal (15-23) to (28-35) added Attack Cold Damage', [$roll(15, 23), $roll(28, 35)]),
                'UniqueAllAttributes1' => $mod('+(5-10) to all Attributes', [$roll(5, 10)]),
                'UniqueLifePerSpectrum1' => $mod('2% increased Maximum Life per socketed Grand Spectrum', [$roll(2, 2)]),
                'UniqueResistancePerSpectrum1' => $mod('+6% to all Elemental Resistances per socketed Grand Spectrum', [$roll(6, 6)]),
            ],
            ClassCatalog::PATH => [catalogClass(9, 'Druid')],
        ],
        icons: ['Uniques/GuidingPalm.png', 'Uniques/GrandSpectrum.png', 'Bases/ShrineSceptre.png'],
    );

    fakePobUniquesRoot();

    $parsed = (new PobUniqueDefinitionParser)->parse(<<<'LUA'
        return {
        [[
        Guiding Palm
        Shrine Sceptre
        Variant: Fire
        Variant: Cold
        Base Implicits: false
        Implicits: 2
        {variant:1}Grants Skill: Level (1-20) Purity of Fire
        {variant:2}Grants Skill: Level (1-20) Purity of Ice
        {variant:1}UniqueAlliesFire1
        {variant:2}UniqueAlliesCold1
        UniqueAllAttributes1
        ]],[[
        Grand Spectrum
        Ruby
        Limited to: 3
        UniqueLifePerSpectrum1
        ]],[[
        Grand Spectrum
        Sapphire
        Limited to: 3
        UniqueResistancePerSpectrum1
        ]],
        }
        LUA);

    app(PobUniqueStore::class)->write(array_column($parsed, null, 'unique'), 'repo@sha');
});

function guidingPalmExport(int $selectedVariant): string
{
    return '<?xml version="1.0"?><PathOfBuilding2>'
        .'<Build level="90" className="Druid"/>'
        .'<Tree activeSpec="1"><Spec classId="0" treeVersion="0_5" nodes=""/></Tree>'
        .'<Skills activeSkillSet="1"><SkillSet id="1"/></Skills>'
        .'<Items activeItemSet="1"><Item id="1">Rarity: UNIQUE'."\n"
        ."Guiding Palm\nShrine Sceptre\n"
        ."Variant: Fire\nVariant: Cold\nSelected Variant: {$selectedVariant}\n"
        ."LevelReq: 65\nImplicits: 2\n"
        ."{variant:1}Grants Skill: Level 20 Purity of Fire\n"
        ."{variant:2}Grants Skill: Level 20 Purity of Ice\n"
        ."{variant:1}Allies in your Presence deal 20 to 30 added Attack Fire Damage\n"
        ."{variant:2}Allies in your Presence deal 21 to 33 added Attack Cold Damage\n"
        .'+8 to all Attributes</Item>'
        .'<ItemSet id="1"><Slot name="Weapon 1" itemId="1"/></ItemSet></Items>'
        .'</PathOfBuilding2>';
}

test('an imported unique keeps only its own variant\'s lines', function () {
    $item = (new PobImport)->fromXml(guidingPalmExport(2))->items[0];

    expect($item->mods)->toBe([
        'Grants Skill: Level 20 Purity of Ice',
        'Allies in your Presence deal 21 to 33 added Attack Cold Damage',
        '+8 to all Attributes',
    ])
        ->and($item->variantSelection?->toArray())->toBe(['variant' => 2]);
});

test('the plan keeps the imported variant as its option and reads the rolls of that option\'s mods', function () {
    $mapper = app(PobPlanMapper::class);
    $slot = $mapper->map((new PobImport)->fromXml(guidingPalmExport(2)))['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['weapon1'];

    expect($slot['base'])->toBe(['type' => 'unique', 'id' => 'Guiding Palm'])
        ->and($slot['picks'])->toBe(['variant' => '2'])
        ->and($slot['uniqueMods'])->toBe([
            ['id' => 'UniqueAlliesCold1', 'values' => [21, 33]],
            ['id' => 'UniqueAllAttributes1', 'values' => [8]],
        ])
        ->and($mapper->droppedMods())->toBe([]);
});

test('a unique\'s lines follow its options, each choice its first option by default', function () {
    $definition = app(IconResolver::class)->uniqueDefinition('Guiding Palm');

    expect($definition['choices'])->toBe([['id' => 'variant', 'label' => 'Variant', 'options' => [['id' => '1', 'label' => 'Fire'], ['id' => '2', 'label' => 'Cold']]]])
        ->and(app(IconResolver::class)->resolveReference('unique', 'Guiding Palm')['tooltip'])
        ->toBe("Allies in your Presence deal (15-23) to (28-35) added Attack Fire Damage\n+(5-10) to all Attributes");
});

test('a name PoB has on several bases is one unique, its base an option', function () {
    $icons = app(IconResolver::class);
    $found = $icons->searchReferences('Grand Spectrum', ['unique']);

    expect(array_column($found, 'id'))->toBe(['Grand Spectrum'])
        ->and($found[0]['baseType'])->toBe('Ruby')
        ->and(array_column($found[0]['definition']['choices'][0]['options'], 'base'))->toBe(['Ruby', 'Sapphire'])
        ->and($found[0]['tooltip'])->toBe('2% increased Maximum Life per socketed Grand Spectrum');
});
