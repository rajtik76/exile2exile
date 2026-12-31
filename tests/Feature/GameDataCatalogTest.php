<?php

declare(strict_types=1);

use App\Pob\IconResolver;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Repository;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Storage;

// Arbitrary game data - what matters is each catalogue's lookup/guard logic
// (hover art fallback, scaling/requirement curves, tag/domain/implicit joins,
// rune stats, notable sprites), not which real GGPK entries exist.
beforeEach(function () {
    fakeGameData(
        files: [
            'resources/poe2/ggpk/gems.json' => [
                'SkillGemAlpha' => ['name' => 'Alpha', 'icon' => 'Skills/Alpha.png', 'color' => 'b', 'kind' => 'active', 'hoverImage' => 'Hover/Alpha.png', 'maxLevel' => 2, 'tier' => 5, 'origins' => ['uncut']],
                'SkillGemGamma' => ['name' => 'Gamma', 'icon' => 'Skills/Gamma.png', 'color' => 'r', 'kind' => 'active', 'weaponRequirement' => ['id' => 'Any Mace', 'itemClasses' => ['One Hand Mace', 'Two Hand Mace'], 'text' => 'One Hand Mace, Two Hand Mace'], 'origins' => []],
                // A lineage support with no skill icon, only its art as an item.
                'SupportGemReach' => ['name' => 'Reach', 'icon' => null, 'itemArt' => 'Gems/Reach.png', 'color' => 'b', 'kind' => 'support', 'lineage' => true, 'tier' => 3, 'flavourText' => "First line.\nSecond line.", 'families' => [['id' => 'Seal', 'name' => 'Seal'], ['id' => 'IncreasedAreaOfEffect', 'name' => 'Increased Area of Effect']]],
            ],
            'resources/poe2/ggpk/gem_scaling.json' => [
                'SkillGemAlpha' => [
                    'name' => 'Alpha',
                    'levels' => [['level' => 1, 'cost' => 5, 'castTime' => 0.8, 'cooldown' => null, 'reservation' => null, 'spellCritChance' => 9.0, 'attackCritChance' => null, 'stats' => [['text' => 'Deals {0} damage', 'min' => 3.0, 'max' => 5.0]]]],
                    'qualityStats' => [['text' => '{0}% increased area', 'min' => 0.0, 'max' => 10.0]],
                ],
            ],
            'resources/poe2/ggpk/gem_requirements.json' => [
                'SkillGemAlpha' => [
                    'name' => 'Alpha',
                    'levels' => [
                        '1' => ['requiredLevel' => 1, 'str' => 0, 'dex' => 0, 'int' => 10],
                        '2' => ['requiredLevel' => 52, 'str' => 0, 'dex' => 0, 'int' => 117],
                        '3' => ['requiredLevel' => 97, 'str' => 0, 'dex' => 0, 'int' => 212],
                    ],
                ],
                // Data extracted before gems carried maxLevel.
                'SkillGemGamma' => [
                    'name' => 'Gamma',
                    'levels' => [
                        '1' => ['requiredLevel' => 1, 'str' => 8, 'dex' => 0, 'int' => 0],
                        '2' => ['requiredLevel' => 30, 'str' => 60, 'dex' => 0, 'int' => 0],
                    ],
                ],
            ],
            'resources/poe2/ggpk/items.json' => [
                'Gilded Circlet' => ['icon' => 'Helmets/Circlet.png', 'itemClass' => 'Helmet', 'gearCategory' => 'Helmet', 'modDomain' => 'Item', 'modDomainId' => 1, 'tags' => ['helmet', 'int_armour'], 'implicits' => ['LightRadiusImplicitHelmet1'], 'req' => ['str' => 0, 'dex' => 0, 'int' => 33], 'inventoryType' => 'Helm', 'classFlags' => ['ARMOUR'], 'width' => 2, 'height' => 2, 'maxSockets' => 1, 'maxQuality' => 20, 'socketCap' => 3, 'qualityCap' => 30, 'socketsAs' => null, 'rarities' => ['normal', 'magic', 'rare', 'unique']],
                'Withered Wand' => ['itemClass' => 'Wand', 'gearCategory' => 'Wand', 'modDomain' => 'Item', 'grantedSkills' => [['gem' => 'SkillGemChaosbolt', 'name' => 'Chaos Bolt', 'icon' => 'Art/ChaosBolt.dds', 'maxLevel' => 20]]],
                'Lesser Life Flask' => ['itemClass' => 'LifeFlask', 'gearCategory' => 'Life Flask', 'modDomain' => 'Flask', 'flask' => ['kind' => 'life', 'recovery' => 50, 'duration' => 30, 'chargesUsed' => 10, 'chargesMax' => 60, 'buff' => null]],
                'Ruby Ring' => ['itemClass' => 'Ring', 'gearCategory' => 'Ring', 'classLabel' => 'Ring', 'classLabelMarkup' => '[Ring]', 'modDomain' => 'Item', 'tags' => ['ring', 'default'], 'dropLevel' => 8, 'implicits' => ['FireResistImplicitRing1'], 'req' => ['str' => 0, 'dex' => 0, 'int' => 0]],
                'Strider Vest' => ['icon' => 'Armours/Vest.png', 'itemClass' => 'Body Armour', 'gearCategory' => 'Body Armour', 'modDomain' => 'Item', 'tags' => ['body_armour', 'dex_armour']],
                'Painted Tower Shield' => ['itemClass' => 'TowerShield', 'gearCategory' => 'Shield', 'modDomain' => 'Item'],
                'Crest Shield' => ['itemClass' => 'CrestShield', 'gearCategory' => 'Shield', 'modDomain' => 'Item'],
                'Leather Targe' => ['itemClass' => 'Targe', 'gearCategory' => 'Shield', 'modDomain' => 'Item'],
                'Basket Trap' => ['itemClass' => 'TrapTool', 'gearCategory' => 'Trap', 'modDomain' => 'Item', 'twoHanded' => true],
                'Temple Maul' => ['itemClass' => 'Two Hand Mace', 'gearCategory' => 'Mace', 'modDomain' => 'Item', 'twoHanded' => true],
                'Big Mana Flask' => ['icon' => 'Flasks/Mana.png', 'itemClass' => 'ManaFlask', 'gearCategory' => 'Mana Flask', 'modDomain' => 'Flask', 'tags' => ['flask', 'mana_flask']],
                'Desert Soul Core' => ['icon' => 'Runes/Desert.png', 'itemClass' => 'SoulCore'],
                'Thornguard' => ['icon' => 'Uniques/Thornguard.png', 'rarity' => 'unique', 'category' => 'Body Armour', 'flavourText' => ['Guarded by thorns.', 'Forever.']],
            ],
            'resources/poe2/ggpk/implicit_mods.json' => [
                'LightRadiusImplicitHelmet1' => ['name' => null, 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+1 to Light Radius'], 'rolls' => [['stat' => 'local_light_radius', 'min' => 1, 'max' => 1]]],
                'FireResistImplicitRing1' => ['name' => null, 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+(20-30)% to Fire Resistance'], 'statsMarkup' => ['+(20-30)% to [Fire] Resistance'], 'rolls' => [['stat' => 'base_fire_damage_resistance_%', 'min' => 20, 'max' => 30]]],
            ],
            'resources/poe2/ggpk/runes.json' => [
                'Desert Soul Core' => ['levelRequirement' => 20, 'effects' => ['Adds 4 to 6 Fire damage'], 'bonded' => [], 'type' => 'Soul Core', 'icon' => 'Runes/Desert.png'],
                'Lesser Desert Rune' => ['levelRequirement' => null, 'effects' => ['Armour: +10% to Fire Resistance'], 'bonded' => ['Armour: +20 to maximum Life'], 'type' => 'Rune'],
                // A warping rune: its body armour slot gives the item the soul tag.
                "Medved's Tending" => ['levelRequirement' => null, 'effects' => ['Body Armours: Allows Soul Modifiers'], 'bonded' => [], 'type' => 'Rune', 'slotClasses' => ['Body Armours' => ['Body Armour']], 'slotFlags' => ['Body Armours' => null], 'itemTags' => [['slot' => 'Body Armours', 'tags' => ['soul']]]],
            ],
            'public/tree/current/data.json' => [
                'nodes' => [
                    ['id' => 1, 'name' => 'Painted Notable', 'isNotable' => true, 'icon' => 'Art/Notable.dds', 'stats' => ['+10 to Strength']],
                    ['id' => 2, 'name' => 'Blank Notable', 'isNotable' => true, 'stats' => ['+10 to Dexterity']],
                ],
            ],
            // Frame map without the notable's art path and a zero-size sheet, so both
            // sprite fallbacks (missing frame, unparsed sheet) stay exercised.
            'public/tree/current/assets/skills.json' => [
                'frames' => ['notableActive:Art/Other.dds' => ['frame' => ['x' => 0, 'y' => 0, 'w' => 38, 'h' => 38]]],
                'sheet' => ['w' => 0, 'h' => 0],
            ],
        ],
        icons: [
            'Skills/Alpha.png', 'Skills/Gamma.png', 'Hover/Alpha.png', 'Gems/Reach.png',
            'Tooltip/Title.png', 'Tooltip/TitleLineage.png', 'Tooltip/HoverEmpty.png', 'Tooltip/Separator.png',
            'Helmets/Circlet.png', 'Runes/Desert.png',
        ],
    );
});

it('shows the item art of a gem without a skill icon', function () {
    $resolver = new IconResolver;

    expect($resolver->gemIcon('SupportGemReach'))->toBe('/icons/poe2/Gems/Reach.png')
        ->and($resolver->gemIcon('SkillGemAlpha'))->toBe('/icons/poe2/Skills/Alpha.png');
});

it('exposes per-level gem scaling, or null when the gem has no resolved stat set', function () {
    $resolver = new IconResolver;

    expect($resolver->gemScaling('SkillGemAlpha'))
        ->name->toBe('Alpha')
        ->levels->toHaveCount(1)
        ->and($resolver->gemScaling('SkillGemGamma'))->toBeNull()
        ->and($resolver->gemScaling(null))->toBeNull();
});

it("passes a gem's requirement curve as the extractor writes it, or null without one", function () {
    $resolver = new IconResolver;

    expect($resolver->gemRequirement('SkillGemAlpha')['levels'][2] ?? null)
        ->toBe(['requiredLevel' => 52, 'str' => 0, 'dex' => 0, 'int' => 117])
        ->and($resolver->gemRequirement('SkillGemUnknown'))->toBeNull()
        ->and($resolver->gemRequirement(null))->toBeNull();
});

it("passes a gem reference the extractor's own entry for tooltip-core", function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('gem', 'SupportGemReach')['gem'] ?? null)
        ->toMatchArray([
            'name' => 'Reach',
            'kind' => 'support',
            'lineage' => true,
            'tier' => 3,
            'flavourText' => "First line.\nSecond line.",
            'families' => [['id' => 'Seal', 'name' => 'Seal'], ['id' => 'IncreasedAreaOfEffect', 'name' => 'Increased Area of Effect']],
        ])
        ->not->toHaveKey('color')
        // Art as web paths of shipped files; art the release lacks is null.
        ->and($resolver->resolveReference('gem', 'SupportGemReach')['gem']['itemArt'] ?? null)->toBe('/icons/poe2/Gems/Reach.png')
        ->and($resolver->resolveReference('gem', 'SkillGemAlpha')['gem']['hoverImage'] ?? null)->toBe('/icons/poe2/Hover/Alpha.png')
        ->and($resolver->resolveReference('gem', 'SkillGemGamma')['gem']['weaponRequirement']['text'] ?? null)
        ->toBe('One Hand Mace, Two Hand Mace');
});

it("exposes a base's mod tags, domain and implicits, empty/null for uniques and unknowns", function () {
    $resolver = new IconResolver;

    expect($resolver->itemTags('Gilded Circlet'))->toBe(['helmet', 'int_armour'])
        ->and($resolver->itemTags('Thornguard'))->toBe([])
        ->and($resolver->itemTags(null))->toBe([])
        // By its number where the data has one, by its name on data from before it.
        ->and($resolver->itemModDomain('Gilded Circlet'))->toBe(1)
        ->and($resolver->itemModDomain('Big Mana Flask'))->toBe('Flask')
        ->and($resolver->itemModDomain('Thornguard'))->toBeNull()
        ->and($resolver->itemModDomain(null))->toBeNull()
        ->and($resolver->itemImplicits('Gilded Circlet'))->toBe(['+1 to Light Radius'])
        ->and($resolver->itemImplicits('Strider Vest'))->toBe([])
        ->and($resolver->itemImplicits(null))->toBe([]);
});

it('derives the shared mod domain and tag union of an equipment category', function () {
    $resolver = new IconResolver;

    expect($resolver->categoryDomain(['Mana Flask']))->toBe('Flask')
        ->and($resolver->categoryDomain(['Body Armour']))->toBe('Item')
        ->and($resolver->categoryDomain(['No Such Category']))->toBeNull()
        ->and($resolver->categoryDomain([]))->toBeNull()
        ->and($resolver->categoryTags(['Body Armour']))->toBe(['body_armour', 'dex_armour'])
        ->and($resolver->categoryTags(['No Such Category']))->toBe([])
        ->and($resolver->categoryTags([]))->toBe([]);
});

it('tells normal bases apart from uniques and unknown names', function () {
    $resolver = new IconResolver;

    expect($resolver->isBaseType('Gilded Circlet'))->toBeTrue()
        ->and($resolver->isBaseType('Thornguard'))->toBeFalse()
        ->and($resolver->isBaseType('Not An Item'))->toBeFalse()
        ->and($resolver->isBaseType(null))->toBeFalse();
});

it("exposes a base's attribute requirements and item class", function () {
    $resolver = new IconResolver;

    expect($resolver->itemRequirements('Gilded Circlet'))->toBe(['str' => 0, 'dex' => 0, 'int' => 33])
        ->and($resolver->itemRequirements('Strider Vest'))->toBeNull()
        ->and($resolver->itemRequirements(null))->toBeNull()
        ->and($resolver->itemClass('Gilded Circlet'))->toBe('Helmet')
        ->and($resolver->itemClass('Not An Item'))->toBeNull()
        ->and($resolver->itemClass(null))->toBeNull();
});

it('filters loot-filter base names down to real GGPK bases', function () {
    $resolver = new IconResolver;

    expect($resolver->knowsBaseType('Gilded Circlet'))->toBeTrue()
        ->and($resolver->knowsBaseType('Precursor Tablet'))->toBeFalse()
        ->and($resolver->knowsBaseType(null))->toBeFalse()
        ->and($resolver->keepKnownBaseTypes(['Gilded Circlet', 'Precursor Tablet', 'Strider Vest']))
        ->toBe(['Gilded Circlet', 'Strider Vest']);
});

it("resolves a rune's stats and its icon from the matching SoulCore base", function () {
    $resolver = new IconResolver;

    expect($resolver->runeData('Desert Soul Core'))->toBe(['levelRequirement' => 20, 'effects' => ['Adds 4 to 6 Fire damage'], 'bonded' => [], 'type' => 'Soul Core', 'name' => 'Desert Soul Core'])
        ->and($resolver->runeData('Not A Rune'))->toBeNull()
        ->and($resolver->runeData(null))->toBeNull()
        ->and($resolver->runeIcon('Desert Soul Core'))->toBe('/icons/poe2/Runes/Desert.png');
});

it('gives jewellery the genesis tree tags no game table gives it, other bases none', function () {
    $resolver = new IconResolver;

    expect($resolver->itemTags('Ruby Ring'))->toBe(['ring', 'default', 'genesis_tree_caster', 'genesis_tree_minion'])
        ->and($resolver->itemTags('Strider Vest'))->toBe(['body_armour', 'dex_armour']);
});

it('gives an item the tags of the runes whose slot applies to its base', function () {
    $resolver = new IconResolver;

    expect($resolver->augmentTags('Strider Vest', ["Medved's Tending", 'Lesser Desert Rune', 'Not A Rune']))->toBe(['soul'])
        ->and($resolver->augmentTags('Gilded Circlet', ["Medved's Tending"]))->toBe([])
        ->and($resolver->augmentTags('Not A Base', ["Medved's Tending"]))->toBe([]);
});

it('labels a rune reference with the type the extractor gives it', function () {
    $reference = (new IconResolver)->resolveReference('rune', 'Desert Soul Core');

    expect($reference)->not->toBeNull()
        ->and($reference['category'])->toBe('Soul Core')
        ->and($reference['tooltip'])->toBe('Adds 4 to 6 Fire damage')
        ->and($reference['levelRequirement'])->toBe(20);
});

it("hands tooltip-core a rune's own entry, its bonded effects apart and unprefixed", function () {
    $reference = (new IconResolver)->resolveReference('rune', 'Lesser Desert Rune');

    expect($reference['augment']['effects'] ?? null)->toBe(['Armour: +10% to Fire Resistance'])
        ->and($reference['augment']['bonded'] ?? null)->toBe(['Armour: +20 to maximum Life'])
        ->and($reference['tooltip'])->toBe('Armour: +10% to Fire Resistance');
});

it('leaves a rune from an era before augment types to the app', function () {
    Storage::disk('game-data')->put('resources/poe2/ggpk/runes.json', (string) json_encode([
        'Old Rune' => ['levelRequirement' => null, 'effects' => ['+5 to Strength']],
    ]));

    $reference = (new IconResolver)->resolveReference('rune', 'Old Rune');

    expect($reference)->not->toBeNull()
        ->and($reference['augment'])->toBeNull();
});

it('has no unique definition when no PoB sync is available', function () {
    $resolver = new IconResolver;

    expect($resolver->uniqueDefinition('Thornguard'))->toBeNull()
        ->and($resolver->uniqueBaseType('Thornguard'))->toBeNull()
        ->and($resolver->uniqueBaseType(null))->toBeNull();
});

it('resolves a unique reference with GGPK flavour text even without synced mods', function () {
    $reference = (new IconResolver)->resolveReference('unique', 'Thornguard');

    expect($reference)->not->toBeNull()
        ->and($reference['category'])->toBe('Unique Body Armour')
        ->and($reference['flavour'])->toBe("Guarded by thorns.\nForever.")
        ->and($reference['tooltip'])->toBeNull()
        ->and($reference['baseType'])->toBeNull();
});

it('files every shield class under the one Shield category', function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('base', 'Painted Tower Shield')['category'] ?? null)->toBe('Shield')
        ->and($resolver->resolveReference('base', 'Crest Shield')['category'] ?? null)->toBe('Shield')
        ->and($resolver->resolveReference('base', 'Leather Targe')['category'] ?? null)->toBe('Shield');
});

it('files a two-handed base under its one-handed category, its hands apart', function () {
    $reference = (new IconResolver)->resolveReference('base', 'Temple Maul');

    expect($reference['category'] ?? null)->toBe('Mace')
        ->and($reference['twoHanded'] ?? null)->toBeTrue();
});

it('gives a trap tool the Trap category, a two-handed weapon', function () {
    $reference = (new IconResolver)->resolveReference('base', 'Basket Trap');

    expect($reference['category'] ?? null)->toBe('Trap')
        ->and($reference['twoHanded'] ?? null)->toBeTrue();
});

it('resolves a base reference with its implicits, category and item class', function () {
    $reference = (new IconResolver)->resolveReference('base', 'Gilded Circlet');

    expect($reference)->not->toBeNull()
        ->and($reference['category'])->toBe('Helmet')
        ->and($reference['itemClass'] ?? null)->toBe('Helmet')
        ->and($reference['implicits'])->toBe(['+1 to Light Radius'])
        ->and($reference['icon'])->toBe('/icons/poe2/Helmets/Circlet.png');
});

it('resolves a base reference with the item tooltip-core draws and its implicits\' mods', function () {
    $reference = (new IconResolver)->resolveReference('base', 'Ruby Ring');

    expect($reference['implicits'] ?? null)->toBe(['+(20-30)% to Fire Resistance'])
        ->and($reference['item'] ?? null)->toMatchArray([
            'rarity' => 'normal',
            'classLabel' => 'Ring',
            'classLabelMarkup' => '[Ring]',
            'dropLevel' => 8,
            'implicits' => ['FireResistImplicitRing1'],
        ])
        ->and(array_keys($reference['implicitMods'] ?? []))->toBe(['FireResistImplicitRing1'])
        ->and($reference['implicitMods']['FireResistImplicitRing1']['statsMarkup'] ?? null)->toBe(['+(20-30)% to [Fire] Resistance']);
});

it('passes what item-core and the paper doll read of a base to the tooltip item, and its limits', function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('base', 'Gilded Circlet')['item'] ?? null)->toMatchArray([
        'itemClass' => 'Helmet',
        'inventoryType' => 'Helm',
        'classFlags' => ['ARMOUR'],
        'twoHanded' => false,
        'width' => 2,
        'height' => 2,
        'maxSockets' => 1,
        'maxQuality' => 20,
        'socketCap' => 3,
        'qualityCap' => 30,
        'socketsAs' => null,
        'rarities' => ['normal', 'magic', 'rare', 'unique'],
    ])
        ->and($resolver->itemLimits(['type' => 'base', 'id' => 'Gilded Circlet']))
        ->toBe(['socketCap' => 3, 'rarities' => ['normal', 'magic', 'rare', 'unique'], 'cells' => 4])
        // Data from before item-extractor 1.5 has no limits to check against.
        ->and($resolver->itemLimits(['type' => 'base', 'id' => 'Ruby Ring']))->toBeNull();
});

it('passes a flask\'s values, a base\'s granted skills and its mod tags to the tooltip item', function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('base', 'Lesser Life Flask')['item']['flask'] ?? null)->toMatchArray(['kind' => 'life', 'recovery' => 50, 'chargesMax' => 60])
        ->and($resolver->resolveReference('base', 'Withered Wand')['item']['grantedSkills'][0]['name'] ?? null)->toBe('Chaos Bolt')
        ->and($resolver->resolveReference('base', 'Ruby Ring')['item'] ?? [])->toHaveKey('flask', null)
        ->and($resolver->resolveReference('base', 'Gilded Circlet')['item'] ?? [])->toMatchArray(['tags' => ['helmet', 'int_armour']]);
});

it('keeps an era\'s implicit lines, and its bases\' categories by item class, from before the extractor gave them', function () {
    fakeGameData([
        'resources/poe2/ggpk/items.json' => [
            'Gilded Circlet' => ['itemClass' => 'Helmet', 'implicits' => ['+1 to Light Radius']],
            'Forge Maul' => ['itemClass' => 'Two Hand Mace', 'twoHanded' => true],
        ],
    ]);
    $resolver = new IconResolver;
    $reference = $resolver->resolveReference('base', 'Gilded Circlet');

    expect($reference['implicits'] ?? null)->toBe(['+1 to Light Radius'])
        ->and($reference['item']['implicits'] ?? null)->toBe([])
        ->and($reference['implicitMods'] ?? null)->toBe([])
        ->and($reference['category'] ?? null)->toBe('Helmet')
        ->and($resolver->resolveReference('base', 'Forge Maul')['category'] ?? null)->toBe('Mace');
});

it('leaves out an implicit id the mods do not know', function () {
    fakeGameData([
        'resources/poe2/ggpk/items.json' => [
            'Ruby Ring' => ['itemClass' => 'Ring', 'gearCategory' => 'Ring', 'implicits' => ['FireResistImplicitRing1', 'UnknownImplicit']],
        ],
        'resources/poe2/ggpk/implicit_mods.json' => [
            'FireResistImplicitRing1' => ['name' => null, 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+(20-30)% to Fire Resistance'], 'rolls' => [['stat' => 'base_fire_damage_resistance_%', 'min' => 20, 'max' => 30]]],
        ],
    ]);
    $reference = (new IconResolver)->resolveReference('base', 'Ruby Ring');

    expect($reference['implicits'] ?? null)->toBe(['+(20-30)% to Fire Resistance'])
        ->and($reference['item']['implicits'] ?? null)->toBe(['FireResistImplicitRing1']);
});

it('leaves a notable sprite null when its art is missing from the atlas or the node has no icon', function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('notable', 'Painted Notable')['sprite'])->toBeNull()
        ->and($resolver->resolveReference('notable', 'Blank Notable')['sprite'])->toBeNull();
});

it('returns no reference matches for a blank query or an unsupported type', function () {
    $resolver = new IconResolver;

    expect($resolver->searchReferences('   ', ['gem', 'rune']))->toBe([])
        ->and($resolver->resolveReference('mystery', 'Anything'))->toBeNull();
});

it('offers only the gems a player can get, yet still resolves the rest', function () {
    $resolver = new IconResolver;

    expect(array_column($resolver->searchReferences('alpha', ['gem']), 'id'))->toBe(['SkillGemAlpha'])
        ->and($resolver->searchReferences('gamma', ['gem']))->toBe([])
        ->and($resolver->resolveReference('gem', 'SkillGemGamma'))->not->toBeNull();
});

it('offers a gem from data that does not say how a player gets it', function () {
    expect(array_column((new IconResolver)->searchReferences('reach', ['gem']), 'id'))->toBe(['SupportGemReach']);
});

it('caches gem scaling and requirements per gem, building each index only once', function () {
    $cache = new Repository(new ArrayStore);
    $disk = Storage::disk('game-data');
    $disk->put('resources/poe2/ggpk/gem_scaling.json', (string) json_encode([
        'SkillGemAlpha' => ['name' => 'Alpha', 'levels' => [], 'qualityStats' => []],
        'SkillGemGamma' => ['name' => 'Gamma', 'levels' => [], 'qualityStats' => []],
    ]));

    expect(new IconResolver($cache, 'test')->gemScaling('SkillGemAlpha')['name'])->toBe('Alpha')
        ->and(new IconResolver($cache, 'test')->gemRequirement('SkillGemAlpha'))->not->toBeNull();

    // A later request is answered from the per-gem entries alone, even for a gem it
    // never asked for before - the source files are no longer read.
    $disk->delete(['resources/poe2/ggpk/gem_scaling.json', 'resources/poe2/ggpk/gem_requirements.json']);
    $resolver = new IconResolver($cache, 'test');
    $events = new Dispatcher;
    $fetched = [];
    $events->listen(CacheHit::class, function (CacheHit $hit) use (&$fetched): void {
        $fetched[] = $hit->value;
    });
    $cache->setEventDispatcher($events);

    expect($resolver->gemScaling('SkillGemGamma')['name'])->toBe('Gamma')
        ->and($resolver->gemScaling('SkillGemUnknown'))->toBeNull()
        ->and($resolver->gemRequirement('SkillGemAlpha')['levels'][2]['requiredLevel'] ?? null)->toBe(52)
        // Only the asked-for gems come out of the cache, never a whole index.
        ->and(array_column(array_filter($fetched, is_array(...)), 'name'))->toBe(['Gamma', 'Alpha']);
});
