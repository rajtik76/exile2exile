<?php

declare(strict_types=1);

use App\Pob\Gems\PobGemStore;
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
                'SkillGemAlpha' => ['name' => 'Alpha', 'icon' => 'Skills/Alpha.png', 'color' => 'b', 'kind' => 'active', 'hoverImage' => 'Hover/Alpha.png', 'maxLevel' => 2, 'tier' => 5],
                'SkillGemGamma' => ['name' => 'Gamma', 'icon' => 'Skills/Gamma.png', 'color' => 'r', 'kind' => 'active', 'weaponRequirement' => ['id' => 'Any Mace', 'itemClasses' => ['One Hand Mace', 'Two Hand Mace'], 'text' => 'One Hand Mace, Two Hand Mace']],
                // A lineage support with no skill icon, only its art as an item.
                'SupportGemReach' => ['name' => 'Reach', 'icon' => null, 'itemArt' => 'Gems/Reach.png', 'color' => 'b', 'kind' => 'support', 'lineage' => true, 'tier' => 3, 'flavourText' => "First line.\nSecond line.", 'families' => [['id' => 'Seal', 'name' => 'Seal'], ['id' => 'IncreasedAreaOfEffect', 'name' => 'Increased Area of Effect']]],
            ],
            'resources/poe2/ggpk/gem_tooltip_art.json' => [
                'title' => 'Tooltip/Title.png',
                'titleLineage' => 'Tooltip/TitleLineage.png',
                'hoverFallback' => 'Tooltip/HoverEmpty.png',
                'statLineBg' => 'Tooltip/ModBg.png',
                'separator' => 'Tooltip/Separator.png',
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
                'Gilded Circlet' => ['icon' => 'Helmets/Circlet.png', 'itemClass' => 'Helmet', 'modDomain' => 'Item', 'tags' => ['helmet', 'int_armour'], 'implicits' => ['+1 to Light Radius'], 'req' => ['str' => 0, 'dex' => 0, 'int' => 33]],
                'Strider Vest' => ['icon' => 'Armours/Vest.png', 'itemClass' => 'Body Armour', 'modDomain' => 'Item', 'tags' => ['body_armour', 'dex_armour']],
                'Big Mana Flask' => ['icon' => 'Flasks/Mana.png', 'itemClass' => 'ManaFlask', 'modDomain' => 'Flask', 'tags' => ['flask', 'mana_flask']],
                'Desert Soul Core' => ['icon' => 'Runes/Desert.png', 'itemClass' => 'SoulCore'],
                'Thornguard' => ['icon' => 'Uniques/Thornguard.png', 'rarity' => 'unique', 'category' => 'Body Armour', 'flavourText' => ['Guarded by thorns.', 'Forever.']],
            ],
            'resources/poe2/ggpk/runes.json' => [
                'Desert Soul Core' => ['levelRequirement' => 20, 'effects' => ['Adds 4 to 6 Fire damage']],
                'Lesser Desert Rune' => ['levelRequirement' => null, 'effects' => ['Armour: +10% to Fire Resistance'], 'bonded' => ['Armour: +20 to maximum Life']],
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

it("resolves a gem's own hover art and falls back to the game's generic art", function () {
    $resolver = new IconResolver;

    expect($resolver->gemHoverImage('SkillGemAlpha'))->toBe('/icons/poe2/Hover/Alpha.png')
        ->and($resolver->gemHoverImage('SkillGemGamma'))->toBe('/icons/poe2/Tooltip/HoverEmpty.png')
        ->and($resolver->gemHoverImage('SkillGemUnknown'))->toBeNull()
        ->and($resolver->gemHoverImage(null))->toBeNull();
});

it('shows the item art of a gem without a skill icon', function () {
    $resolver = new IconResolver;

    expect($resolver->gemIcon('SupportGemReach'))->toBe('/icons/poe2/Gems/Reach.png')
        ->and($resolver->gemIcon('SkillGemAlpha'))->toBe('/icons/poe2/Skills/Alpha.png');
});

it('gives a lineage gem its own tooltip title and leaves out art the release lacks', function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('gem', 'SupportGemReach')['tooltipArt'] ?? null)->toBe([
        'title' => '/icons/poe2/Tooltip/TitleLineage.png',
        'separator' => '/icons/poe2/Tooltip/Separator.png',
        'statLineBg' => null,
    ])
        ->and($resolver->resolveReference('gem', 'SkillGemAlpha')['tooltipArt']['title'] ?? null)
        ->toBe('/icons/poe2/Tooltip/Title.png');
});

it('exposes per-level gem scaling, or null when the gem has no resolved stat set', function () {
    $resolver = new IconResolver;

    expect($resolver->gemScaling('SkillGemAlpha'))
        ->name->toBe('Alpha')
        ->levels->toHaveCount(1)
        ->and($resolver->gemScaling('SkillGemGamma'))->toBeNull()
        ->and($resolver->gemScaling(null))->toBeNull();
});

it("ends the gem requirement range at the gem's max level and omits unused attributes", function () {
    $resolver = new IconResolver;

    // Gem level 3 lies past Alpha's max level 2; str/dex stay weight-0 and are omitted.
    expect($resolver->gemRequires('SkillGemAlpha'))->toBe([
        'level' => [1, 52],
        'str' => null,
        'dex' => null,
        'int' => [10, 117],
    ])
        // Without a max level only gem level 1 is shown.
        ->and($resolver->gemRequires('SkillGemGamma'))->toBe([
            'level' => [1, 1],
            'str' => [8, 8],
            'dex' => null,
            'int' => null,
        ]);
});

it("passes a support's families and a skill's weapon requirement to its reference", function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('gem', 'SupportGemReach'))
        ->families->toBe(['Seal', 'Increased Area of Effect'])
        ->weaponRequirement->toBeNull()
        ->and($resolver->resolveReference('gem', 'SkillGemGamma'))
        ->families->toBe([])
        ->weaponRequirement->toBe('One Hand Mace, Two Hand Mace');
});

it("passes a gem's tier and flavour text, never a lineage gem's tier", function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('gem', 'SkillGemAlpha'))
        ->tier->toBe(5)
        ->flavour->toBeNull()
        ->and($resolver->resolveReference('gem', 'SupportGemReach'))
        ->tier->toBeNull()
        ->flavour->toBe("First line.\nSecond line.");
});

it("passes a gem's max level to its reference, null when the data has none", function () {
    $resolver = new IconResolver;

    expect($resolver->resolveReference('gem', 'SkillGemAlpha')['maxLevel'] ?? null)->toBe(2)
        ->and(array_key_exists('maxLevel', $resolver->resolveReference('gem', 'SkillGemGamma') ?? []))->toBeTrue()
        ->and($resolver->resolveReference('gem', 'SkillGemGamma')['maxLevel'])->toBeNull();
});

it('returns null gem requirements for an unknown or empty gem id', function () {
    $resolver = new IconResolver;

    expect($resolver->gemRequires('SkillGemUnknown'))->toBeNull()
        ->and($resolver->gemRequires(null))->toBeNull();
});

it("exposes a base's mod tags, domain and implicits, empty/null for uniques and unknowns", function () {
    $resolver = new IconResolver;

    expect($resolver->itemTags('Gilded Circlet'))->toBe(['helmet', 'int_armour'])
        ->and($resolver->itemTags('Thornguard'))->toBe([])
        ->and($resolver->itemTags(null))->toBe([])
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

    expect($resolver->runeData('Desert Soul Core'))->toBe(['levelRequirement' => 20, 'effects' => ['Adds 4 to 6 Fire damage']])
        ->and($resolver->runeData('Not A Rune'))->toBeNull()
        ->and($resolver->runeData(null))->toBeNull()
        ->and($resolver->runeIcon('Desert Soul Core'))->toBe('/icons/poe2/Runes/Desert.png');
});

it('labels a rune reference as Soul Core or Rune from its name', function () {
    $reference = (new IconResolver)->resolveReference('rune', 'Desert Soul Core');

    expect($reference)->not->toBeNull()
        ->and($reference['category'])->toBe('Soul Core')
        ->and($reference['tooltip'])->toBe('Adds 4 to 6 Fire damage')
        ->and($reference['levelRequirement'])->toBe(20);
});

it('returns empty unique mod data when no PoB sync is available', function () {
    $resolver = new IconResolver;

    expect($resolver->uniqueModLines('Thornguard'))->toBe(['implicits' => [], 'mods' => []])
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

it('resolves a base reference with its implicits and category', function () {
    $reference = (new IconResolver)->resolveReference('base', 'Gilded Circlet');

    expect($reference)->not->toBeNull()
        ->and($reference['category'])->toBe('Helmet')
        ->and($reference['implicits'])->toBe(['+1 to Light Radius'])
        ->and($reference['icon'])->toBe('/icons/poe2/Helmets/Circlet.png');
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

it('offers only the gems in the synced PoB gem list, yet still resolves the rest', function () {
    fakePobGemsRoot();
    app(PobGemStore::class)->write(['SkillGemAlpha'], 'test');
    $resolver = new IconResolver(pobGemStore: app(PobGemStore::class));

    expect(array_column($resolver->searchReferences('alpha', ['gem']), 'id'))->toBe(['SkillGemAlpha'])
        ->and($resolver->searchReferences('gamma', ['gem']))->toBe([])
        ->and($resolver->resolveReference('gem', 'SkillGemGamma'))->not->toBeNull();
});

it('offers every gem before the first PoB gem list sync', function () {
    fakePobGemsRoot();
    $resolver = new IconResolver(pobGemStore: app(PobGemStore::class));

    expect(array_column($resolver->searchReferences('gamma', ['gem']), 'id'))->toBe(['SkillGemGamma']);
});

it("lists a rune's bonded effects after its normal ones, prefixed like PoB", function () {
    expect((new IconResolver)->runeData('Lesser Desert Rune')['effects'])
        ->toBe(['Armour: +10% to Fire Resistance', 'Bonded: Armour: +20 to maximum Life']);
});

it('caches gem scaling and requirements per gem, building each index only once', function () {
    $cache = new Repository(new ArrayStore);
    $disk = Storage::disk('game-data');
    $disk->put('resources/poe2/ggpk/gem_scaling.json', (string) json_encode([
        'SkillGemAlpha' => ['name' => 'Alpha', 'levels' => [], 'qualityStats' => []],
        'SkillGemGamma' => ['name' => 'Gamma', 'levels' => [], 'qualityStats' => []],
    ]));

    expect(new IconResolver($cache, 'test')->gemScaling('SkillGemAlpha')['name'])->toBe('Alpha')
        ->and(new IconResolver($cache, 'test')->gemRequires('SkillGemAlpha'))->not->toBeNull();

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
        ->and($resolver->gemRequires('SkillGemAlpha')['level'])->toBe([1, 52])
        // Only the asked-for gems come out of the cache, never a whole index.
        ->and(array_column(array_filter($fetched, is_array(...)), 'name'))->toBe(['Gamma', 'Alpha']);
});
