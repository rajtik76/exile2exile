<?php

declare(strict_types=1);

use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\EquippedItem;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\PobImport;
use App\Services\ArchivedCatalogues;
use App\Support\Markdown\EquipmentMarkdown;
use App\Support\Markdown\ReferenceText;
use App\Support\Markdown\RolledMods;
use App\Support\Planner\GrantedSkillPairs;
use App\Support\Planner\ItemLines;
use App\Support\Planner\Matching\AffixMatcher;
use App\Support\Planner\PlanConversion;
use App\Support\Planner\PlanItemRules;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobExport\PobExporter;
use App\Support\Planner\PobPlanMapper;
use App\Support\Planner\ShownItemLines;
use App\Support\Planner\TreeJewelText;
use App\Tree\ClassCatalog;
use App\Tree\TreeIndex;
use App\Tree\TreeJewelRules;
use Illuminate\Support\Facades\Storage;

function mapFixture(string $file): array
{
    $snapshot = (new PobImport)->import(file_get_contents(dirname(__DIR__, 2)."/resources/pob/poe2/{$file}"));

    return new PobPlanMapper(new IconResolver, new ModCatalogue)->map($snapshot);
}

/**
 * The tier of a single-stat affix ladder (`IncreasedLife1`, `IncreasedLife2`, ...)
 * whose roll covers `$value` in the live catalogue - GGG re-bands tiers between eras
 * (1.0 moved +100 Life from tier 8 to tier 7), so a pinned tier id would test the
 * data, not the matcher.
 */
function tierCovering(string $ladder, int $value): ?string
{
    $catalogue = new ModCatalogue;
    $mods = json_decode((string) Storage::disk('game-data')->get('resources/poe2/ggpk/mods.json'), true);

    foreach ($mods as $mod) {
        if (preg_match('/^'.preg_quote($ladder, '/').'\d+$/', $mod['id']) !== 1) {
            continue;
        }

        $roll = $catalogue->resolve($mod['id'])['rolls'][0] ?? null;

        if ($roll !== null && $roll['min'] <= $value && $value <= $roll['max']) {
            return $mod['id'];
        }
    }

    return null;
}

const WITCH_BUILD = 'witch-lvl80-runes-of-aldur-league.txt';

// A rare-heavy Witchhunter carrying a divided leech roll (7.24%), a hybrid
// armour/evasion prefix and a quality-inflated defence line the import must drop.
const MERC_BUILD = 'mercenary-lvl86-witchhunter-leech-hybrid.txt';

// A lvl97 Witchhunter whose gear exercises the import's edge cases: desecrated
// (Well of Souls) dual resistances, corrupted items, a catalyst-inflated dexterity
// roll, flask charge gain rendered per second, and the instant-recovery hybrid.
const DESECRATED_BUILD = 'mercenary-lvl97-witchhunter-desecrated-corrupted.txt';

// A lvl100 Monk whose boots carry a desecrated resistance line ahead of a hybrid
// evasion/energy-shield/stun-threshold affix rendered as three separate lines
// (regression fixture for the order-dependent aggregate-splitter bug below).
const MONK_BUILD = 'monk-lvl100-runeforged-desecrated-corrupted.txt';

it('maps the build class and resolves the ascendancy to its live tree id', function () {
    $data = mapFixture(WITCH_BUILD);

    expect($data['mode'])->toBe('single')
        ->and($data['build']['className'])->toBe('Witch')
        // Lich is the witch fixture's ascendancy; the planner stores the tree id, not the name.
        ->and($data['build']['ascendId'])->toBe('Witch3');
});

it('titles the plan from the ascendancy and level', function () {
    $snapshot = (new PobImport)->import(file_get_contents(dirname(__DIR__, 2).'/resources/pob/poe2/'.WITCH_BUILD));

    expect(new PobPlanMapper(new IconResolver, new ModCatalogue)->title($snapshot))
        ->toBe('Lich · Level 80');
});

it('carries the character level for the gems', function () {
    expect(mapFixture(WITCH_BUILD)['sections'][PlanSchema::SINGLE_KEY]['gems']['characterLevel'])->toBe(80);
});

it('carries the full passive allocation and tree version', function () {
    $allocation = mapFixture(WITCH_BUILD)['sections'][PlanSchema::SINGLE_KEY]['tree']['allocation'];

    expect($allocation['allocated'])->toHaveCount(111)
        ->and($allocation['allocated'])->each->toBeInt()
        ->and($allocation['treeVersion'])->not->toBe('');
});

it('maps skill groups to gem-reference groups with resolvable gem ids', function () {
    $groups = mapFixture(WITCH_BUILD)['sections'][PlanSchema::SINGLE_KEY]['gems']['groups'];
    $icons = new IconResolver;

    expect($groups)->not->toBeEmpty();

    foreach ($groups as $group) {
        expect($group['gems'])->not->toBeEmpty();

        foreach ($group['gems'] as $gem) {
            expect($gem['type'])->toBe('gem')
                ->and($icons->resolveReference('gem', $gem['id']))->not->toBeNull();
        }
    }
});

it('maps equipment to known planner slots with base references', function () {
    $slots = mapFixture(WITCH_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];

    expect($slots)->toHaveKey('belt')
        ->and($slots['belt']['rarity'])->toBe('rare')
        ->and($slots['belt']['base'])->toBe(['type' => 'base', 'id' => 'Metadata/Items/Belts/FourBelt5'])
        // Every mapped slot key is a real planner equipment slot.
        ->and(array_diff(array_keys($slots), PlanSchema::EQUIPMENT_SLOTS))->toBe([]);
});

it('reverse-matches rare item mods to in-range GGPK affixes', function () {
    $belt = mapFixture(WITCH_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['belt'];

    // "+100 to maximum Life" and "+25% to Cold Resistance" resolve to real affix ids.
    $modIds = array_column($belt['stats'], 'modId');

    expect($belt['stats'])->not->toBeEmpty()
        ->and($modIds)->toContain(tierCovering('IncreasedLife', 100))
        ->and($modIds)->toContain(tierCovering('ColdResist', 25));
});

it('produces items that pass the planner and affix validation rules', function (string $build) {
    $data = PlanSchema::canonicalize(mapFixture($build));
    $slots = $data['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];
    $icons = new IconResolver;
    $catalogue = new ModCatalogue;

    foreach ($slots as $slotKey => $item) {
        $isBase = ($item['base']['type'] ?? null) === 'base';
        $domain = $isBase ? $icons->itemModDomain($item['base']['id']) : null;
        $tags = $isBase ? $icons->itemTags($item['base']['id']) : [];
        $itemClass = $isBase ? $icons->itemClass($item['base']['id']) : null;

        expect(PlanSchema::itemErrors($slotKey, $item, $item['base'] !== null ? $icons->itemLimits($item['base']) : null))->toBe([])
            ->and($catalogue->modErrors($item['rarity'], $item['stats'], $domain, $tags, $itemClass))->toBe([]);
    }
})->with([WITCH_BUILD, MERC_BUILD, DESECRATED_BUILD]);

it('matches a divided roll (leech %) in display scale, not the raw stat value', function () {
    $catalogue = new ModCatalogue;
    $gloves = mapFixture(MERC_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['gloves'];

    // "Leech 7.24% of Physical Attack Damage as Life" resolves to a real leech affix and
    // keeps its fractional display value - the affix's tier ranges are display-scale, so
    // the value falls in range (a raw-scale range like 700-790 would drop it). More than
    // one affix id can carry the LifeLeech family (the natural ladder and a trade-verified
    // overlay both cover Gloves), so the family - not a specific id prefix - is what
    // identifies the match here.
    $leech = collect($gloves['stats'])->first(
        fn (array $stat): bool => $stat['family'] === 'LifeLeech',
    );

    expect($leech)->not->toBeNull()
        ->and($leech['values'])->toBe([7.24])
        ->and($catalogue->modErrors($gloves['rarity'], $gloves['stats']))->toBe([]);
});

it('matches a hybrid affix across its several rendered lines', function () {
    $catalogue = new ModCatalogue;
    $body = mapFixture(MERC_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['body'];

    // A two-stat armour/evasion prefix renders as two PoB lines; the mapper matches both
    // at once into one affix id carrying both rolled values.
    $hybrid = collect($body['stats'])->first(function (array $stat) use ($catalogue): bool {
        $mod = $catalogue->resolve($stat['modId']);

        return $mod !== null && count($mod['stats']) > 1;
    });

    expect($hybrid)->not->toBeNull()
        ->and($hybrid['values'])->toHaveCount(2)
        ->and($catalogue->modErrors($body['rarity'], $body['stats']))->toBe([]);
});

it('decomposes a summed defence line into real affixes whose totals match the game', function () {
    $catalogue = new ModCatalogue;
    $gloves = mapFixture(MERC_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['gloves'];

    // Sum every mod's contribution per GGPK stat id - the same grouping the game shows.
    $byStat = [];

    foreach ($gloves['stats'] as $stat) {
        foreach ($catalogue->resolve($stat['modId'])['rolls'] as $index => $roll) {
            $byStat[$roll['stat']] = ($byStat[$roll['stat']] ?? 0) + $stat['values'][$index];
        }
    }

    // The glove's summed lines are "135% increased Armour and Evasion" and "+149 to
    // maximum Life"; the split's exact tiers aren't recoverable, but the totals must match
    // and every emitted mod is a real GGPK affix (so validation passes).
    expect($byStat['local_armour_and_evasion_+%'])->toBe(135)
        ->and($byStat['base_maximum_life'])->toBe(149)
        ->and($catalogue->modErrors($gloves['rarity'], $gloves['stats']))->toBe([]);
});

it('assigns an ambiguous mod the type that keeps the item legal', function () {
    $catalogue = new ModCatalogue;
    $helmet = mapFixture(MERC_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['helmet'];

    $counts = ['prefix' => 0, 'suffix' => 0];
    $ids = [];

    foreach ($helmet['stats'] as $stat) {
        $counts[$catalogue->resolve($stat['modId'])['type']]++;
        $ids[] = $stat['modId'];
    }

    // "17% increased Rarity of Items found" fits both a prefix and a suffix. The suffixes
    // are already full (deflection, life regen, the crafted cold resistance), so rarity must
    // take the open prefix slot - otherwise the crafted cold resistance would be dropped.
    expect($counts)->toBe(['prefix' => 3, 'suffix' => 3])
        ->and($ids)->toContain('ItemFoundRarityIncreasePrefix3')
        ->and($ids)->toContain('ColdResist6');
});

it('imports the item name and defensive properties from PoB', function () {
    $gloves = mapFixture(MERC_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['gloves'];

    // The rolled name ("Beast Knuckle", distinct from its "Cultist Gauntlets" base) comes
    // across; Quality 20, Armour 276, Evasion 254 and no energy shield or block - carried
    // onto the item as its properties, str/dex/int gone.
    expect($gloves['name'])->toBe('Beast Knuckle')
        ->and($gloves['corrupted'])->toBe(false)
        ->and($gloves['props'])->toBe([
            'quality' => 20,
            'armour' => 276,
            'evasion' => 254,
            'energyShield' => 0,
            'block' => 0,
        ]);
});

it('imports the item level from PoB', function () {
    $slots = mapFixture(MERC_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];

    // Every equipped item in a PoB export carries an "Item Level:" line; the mapper
    // brings it across and canonicalize() keeps it inside 1..100.
    expect($slots['gloves']['itemLevel'])->toBeInt()
        ->and($slots['gloves']['itemLevel'])->toBeGreaterThanOrEqual(1)
        ->and($slots['gloves']['itemLevel'])->toBeLessThanOrEqual(PlanSchema::MAX_ITEM_LEVEL);
});

/**
 * Whether the live extract carries the desecrated mod domain and essence-only mods
 * (extracts before that carry only soul-tagged and naturally rolling affixes). Contract
 * expectations that depend on those extra mods branch on this, so the suite passes on
 * either data generation - the CI release gate runs it against a staged extract.
 */
function catalogueCarriesCraftOnlyMods(): bool
{
    return new ModCatalogue()->resolve('AbyssModGenWeaponAmanamuSuffixSpiritReservationEfficiency') !== null;
}

it('imports the corrupted flag and rolled name from PoB', function () {
    $slots = mapFixture(DESECRATED_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];

    // The body armour ("Rift Pelt", a "Slipstrike Vest") and boots are corrupted in this
    // build; everything else on it is not.
    expect($slots['body']['corrupted'])->toBe(true)
        ->and($slots['body']['name'])->toBe('Rift Pelt')
        ->and($slots['boots']['corrupted'])->toBe(true)
        ->and($slots['helmet']['corrupted'])->toBe(false)
        ->and($slots['helmet']['name'])->toBe('Constricting Command');
});

it('matches desecrated affixes that never roll naturally', function () {
    $slots = mapFixture(DESECRATED_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];
    $catalogue = new ModCatalogue;

    // "+16% to Fire and Chaos Resistances" never rolls naturally - it comes from the
    // Well of Souls (a soul-tag suffix, or a desecrated-domain mod in newer extracts) -
    // so the natural tag gate alone would drop it.
    $dualResist = collect($slots['belt']['stats'])->first(function (array $stat) use ($catalogue): bool {
        $mod = $catalogue->resolve($stat['modId']);

        return $mod !== null && str_contains(implode(' ', $mod['stats']), 'Fire and Chaos Resistances');
    });

    expect($dualResist)->not->toBeNull()
        ->and($dualResist['values'])->toBe([16]);
});

it('keeps natural affixes ahead of desecrated hybrids that would swallow them', function () {
    $slots = mapFixture(DESECRATED_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];

    // The belt's adjacent "+156 to maximum Life" / "+74 to maximum Mana" lines fit the
    // desecrated life+mana hybrid, but they are two natural mods; the natural pass must
    // claim them before desecrated candidates ever compete (longest match would win).
    $belt = array_column($slots['belt']['stats'], 'values', 'modId');

    expect($belt)->not->toHaveKey('SoulInfluenceIncreasedLifeAndMana')
        ->and($belt[tierCovering('IncreasedLife', 156)] ?? null)->toBe([156])
        ->and($belt[tierCovering('IncreasedMana', 74)] ?? null)->toBe([74]);
});

it('keeps a roll past the base\'s top tier as the export words it', function () {
    $slots = mapFixture(DESECRATED_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];

    // "+34 to Dexterity" exceeds every tier that rolls on rings (T8 caps at 33); T9
    // (34-36) rolls on gloves only. What raised it is not in the export.
    $ring = array_column($slots['ring1']['stats'], 'modId', 'text');

    expect($ring)->toHaveKey('+34 to Dexterity', null);
});

it('keeps the raised lines of an amulet whose export leaves out its quality', function () {
    $amulet = sectionWithItem('Amulet', "Rarity: RARE\nPain Loop\nStellar Amulet\nItem Level: 82\nImplicits: 0\n+4 to Level of all Spell Skills\n+40 to maximum Life");
    $modIds = array_column($amulet['items']['slots']['amulet']['stats'], 'modId', 'text');

    expect($modIds)->toHaveKey('+4 to Level of all Spell Skills', null)
        ->and($modIds['+40 to maximum Life'])->not->toBeNull();
});

it('raises a line past every tier as Path of Building does, by the tags it has', function (string $header, string $tags, string $shown) {
    $amulet = sectionWithItem('Amulet', "Rarity: RARE\nPain Loop\nStellar Amulet\n{$header}Catalyst: Sibilant\nCatalystQuality: 40\nItem Level: 82\nImplicits: 0\n{$tags}{fractured}+4 to Level of all Spell Skills\n{tags:resource,life}+400 to maximum Life\nSanctified");
    $stats = array_column($amulet['items']['slots']['amulet']['stats'], null, 'text');

    // 4 raised by 40% is 5.6, and the Catalyst does not raise life.
    expect($stats)->toHaveKeys([$shown, '+400 to maximum Life'])
        ->and($stats[$shown])->toMatchArray(['modId' => null, 'fractured' => true]);
})->with([
    'tagged' => ['', '{tags:caster,gem}', '+5 to Level of all Spell Skills'],
    'tagged on an item of known rolls' => ["Crafted: true\n", '{tags:caster,gem}', '+5 to Level of all Spell Skills'],
]);

it('takes a line without tags as raised already, as Path of Building shows it', function () {
    $amulet = sectionWithItem('Amulet', "Rarity: RARE\nPain Loop\nStellar Amulet\nCrafted: true\nCatalyst: Sibilant\nCatalystQuality: 40\nItem Level: 82\nImplicits: 0\n+4 to Level of all Spell Skills");

    // A roll of 3 raised by 40% shows as 4.
    expect($amulet['items']['slots']['amulet']['stats'][0])->toMatchArray(['modId' => 'GlobalSpellGemsLevel3', 'values' => [3]]);
});

it('raises a line past every tier by the affix the export says it is of', function (string $line, string $shown) {
    $jewel = sectionWithItem('Ring 1', "Rarity: RARE\nOblivion Creed\nSapphire\nCrafted: true\nItem Level: 82\nImplicits: 0\n{suffix}50% increased Effect of Prefixes\n{$line}\nSanctified");

    expect(array_column($jewel['items']['slots']['ring1']['stats'], 'text'))->toContain($shown);
})->with([
    'a prefix' => ['{prefix}{custom}20% increased Spell Damage', '30% increased Spell Damage'],
    'a suffix worded as a prefix' => ['{suffix}{custom}20% increased Spell Damage', '20% increased Spell Damage'],
    'a line only a modifier of two has' => ['{prefix}{custom}20% increased Totem Damage', '30% increased Totem Damage'],
]);

it('raises a line past every tier by a tag the game keeps to itself', function (string $tags, string $shown) {
    $ring = sectionWithItem('Ring 1', "Rarity: RARE\nPain Loop\nSapphire Ring\nCrafted: true\nItem Level: 82\nImplicits: 0\n{suffix}{custom}20% increased Explicit Elemental Damage Modifier magnitudes\n{tags:{$tags}}{prefix}{custom}100% increased Fire Damage\nSanctified");

    expect(array_column($ring['items']['slots']['ring1']['stats'], 'text'))->toContain($shown);
})->with([
    'elemental damage' => ['damage,elemental,fire', '120% increased Fire Damage'],
    'elemental alone' => ['elemental,fire', '100% increased Fire Damage'],
]);

it('counts two summed lines of one hybrid once where only one of them is tagged', function () {
    $boots = sectionWithItem('Boots', "Rarity: RARE\nPain Loop\nSilk Slippers\nCrafted: true\nItem Level: 82\nImplicits: 0\n{tags:defences,energy_shield}140% increased Energy Shield\n+440 to Stun Threshold");

    expect(array_column($boots['items']['slots']['boots']['stats'], 'modId'))->toHaveCount(3)->not->toContain(null);
});

it('leaves the lines of a jewel known by its text as they are', function () {
    $jewel = app(PobPlanMapper::class)->treeJewelItem([
        'name' => 'Oblivion Creed', 'rarity' => 'RARE', 'baseType' => 'Sapphire',
        'mods' => ['50% increased Effect of Prefixes', '18% increased Spell Damage'],
    ]);

    expect(array_column($jewel['stats'], 'text'))->toContain('18% increased Spell Damage');
});

it('matches flask mods across per-minute renders and the instant-recovery hybrid', function () {
    $catalogue = new ModCatalogue;
    $slots = mapFixture(DESECRATED_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];

    // PoB renders "Gains 0.25 Charges per Second" while GGPK stores the roll per minute
    // (a 15); the stored value always sits in the tier's own scale, whichever the live
    // extract uses. The Seething hybrid renders its lines in reverse stat order, shows
    // no number for the boolean "Instant Recovery" roll and its -50 roll as "50% reduced"
    // (stored as 50 since the extract takes the line's own scale, -50 before).
    $flask = array_column($slots['flask1']['stats'], 'values', 'modId');
    $charm = array_column($slots['charm2']['stats'], 'values', 'modId');

    expect($flask['FlaskFillChargesPerMinute3'] ?? null)
        ->toBe([$catalogue->resolve('FlaskFillChargesPerMinute3')['rolls'][0]['max']])
        ->and($flask['FlaskFullInstantRecovery1'] ?? null)
        ->toBe([1, $catalogue->resolve('FlaskFullInstantRecovery1')['rolls'][1]['max']])
        ->and($charm['FlaskFillChargesPerMinute1'] ?? null)
        ->toBe([$catalogue->resolve('FlaskFillChargesPerMinute1')['rolls'][0]['max']]);
});

it('matches essence-only and desecrated weapon mods when the extract carries them', function () {
    $slots = mapFixture(DESECRATED_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];
    $weapon = array_column($slots['weapon1']['stats'], 'values', 'modId');

    // Essence mods carry no positive spawn weight (gated by item class instead) and
    // desecrated mods live in their own mod domain; both resolve on the crossbow.
    expect($weapon['EssenceDamageasExtraCold2H'] ?? null)->toBe([29])
        ->and($weapon['EssenceOnslaughtonKill1'] ?? null)->toBe([22])
        ->and($weapon['AbyssModGenWeaponAmanamuSuffixSpiritReservationEfficiency'] ?? null)->toBe([7]);
})->skip(fn (): bool => ! catalogueCarriesCraftOnlyMods(), 'live extract predates craft-only mods');

it('never drops an equipment mod line - unmatched wordings are kept as plain text instead', function () {
    $snapshot = (new PobImport)->import(file_get_contents(dirname(__DIR__, 2).'/resources/pob/poe2/'.DESECRATED_BUILD));
    $mapper = new PobPlanMapper(new IconResolver, new ModCatalogue);
    $data = $mapper->map($snapshot);

    // Corrupted flag lines, desecrated dual resistances and
    // flask renders all resolve to real affixes. On a current extract only "+5 to Level
    // of all Attack Skills" doesn't - no Mods row rolls above +3, so the render cannot
    // be explained; an older extract also lacks the essence/desecrated weapon mods
    // entirely. Either way nothing is lost anymore: an unmatched line is stored as a
    // plain-text stat (no modId) rather than reported as dropped.
    $weapon1 = $data['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['weapon1'];
    $plainText = collect($weapon1['stats'])->filter(fn (array $stat): bool => $stat['modId'] === null)->pluck('text')->values()->all();

    expect($plainText)->toBe(
        catalogueCarriesCraftOnlyMods()
            ? ['+5 to Level of all Attack Skills']
            : [
                '7% increased Spirit Reservation Efficiency of Skills',
                'Gain 29% of Damage as Extra Cold Damage',
                '+5 to Level of all Attack Skills',
                '22% chance to gain Onslaught on Killing Hits with this Weapon',
            ],
    )
        ->and($mapper->droppedMods())->toBe([]);
});

it('matches a hybrid affix\'s companion stat even when a preceding unrelated line already matched', function () {
    $snapshot = (new PobImport)->import(file_get_contents(dirname(__DIR__, 2).'/resources/pob/poe2/'.MONK_BUILD));
    $mapper = new PobPlanMapper(new IconResolver, new ModCatalogue);
    $data = $mapper->map($snapshot);

    $boots = $data['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['boots'];
    $stunThreshold = collect($boots['stats'])->first(
        fn (array $stat): bool => in_array(61, $stat['values'], true),
    );

    // "+61 to Stun Threshold" is the companion stat of a hybrid rendered as its own
    // line, with a desecrated resistance line ahead of it in the render order. It
    // must resolve into the hybrid, not disappear as a leftover "already explained
    // elsewhere" duplicate.
    expect($stunThreshold)->not->toBeNull()
        ->and($mapper->droppedMods())->not->toHaveKey('boots');
});

it('matches a unique mod with a fixed number beside its roll through the unique\'s own catalogue', function () {
    // The unique-catalogue path (PobUniqueStore) needs container-resolved services,
    // unlike the GGPK-only paths above - a bare `new` here would find no synced
    // catalogue for Skysliver at all.
    $snapshot = app(PobImport::class)->import(file_get_contents(dirname(__DIR__, 2).'/resources/pob/poe2/'.MONK_BUILD));
    $mapper = app(PobPlanMapper::class);
    $data = $mapper->map($snapshot);

    $weapon1 = $data['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['weapon1'];

    // Skysliver's mod is "Adds 1 to (80-120) Lightning Damage": the 1 is a roll of its
    // own that does not roll, only the maximum does.
    expect($weapon1['base'])->toBe(['type' => 'unique', 'id' => 'Skysliver'])
        ->and(array_column($weapon1['uniqueMods'], 'id'))->toContain('UniqueLocalNoWeaponPhysicalDamage4')
        ->and(array_column($weapon1['uniqueMods'], 'id'))->toContain('UniqueLocalAlwaysMinimumOrMaximum1')
        ->and($weapon1['uniqueMods'])->toContain(['id' => 'UniqueLocalAddedLightningDamage1', 'values' => [1, 107]])
        ->and($weapon1['uniqueMods'])->toContain(['id' => 'UniqueLocalIncreasedAttackSpeed3', 'values' => [30]])
        ->and($weapon1['uniqueMods'])->toContain(['id' => 'UniqueShockChanceIncrease1', 'values' => [73]])
        ->and($mapper->droppedMods())->not->toHaveKey('weapon1');
});

it('reads the options a unique exported without its variant pick shows', function () {
    $data = app(PobPlanMapper::class)->map(app(PobImport::class)->import(file_get_contents(dirname(__DIR__, 2).'/resources/pob/poe2/'.MONK_BUILD)));
    $slots = $data['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];

    // Mageblood's four legacies, one per choice; Rite of Passage's Cat.
    expect($slots['belt']['picks'])->toBe(['variant' => '11', 'alt1' => '5', 'alt2' => '13', 'alt3' => '7'])
        ->and($slots['charm2']['picks'])->toBe(['variant' => '9'])
        ->and($slots['charm2']['uniqueMods'])->toContain(['id' => 'UniqueCharmCatPossess1', 'values' => [17]]);
});

it('keeps a line none of the unique\'s mods shows as text', function () {
    $xml = <<<'XML'
    <PathOfBuilding2>
        <Build level="80" className="Huntress" />
        <Tree activeSpec="1">
            <Spec classId="3" treeVersion="1_0" nodes="" />
        </Tree>
        <Skills />
        <Items activeItemSet="1">
            <Item id="1">Rarity: UNIQUE
    Skysliver
    Winged Spear
    Implicits: 0
    No Physical Damage
    +25 to Dexterity</Item>
            <ItemSet id="1">
                <Slot name="Weapon 1" itemId="1" />
            </ItemSet>
        </Items>
    </PathOfBuilding2>
    XML;

    $mapper = app(PobPlanMapper::class);
    $weapon1 = $mapper->map(app(PobImport::class)->fromXml($xml))['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['weapon1'];

    // "+25 to Dexterity" is no line of Skysliver's: its definition says which mods it has.
    expect(array_column($weapon1['uniqueMods'], 'id'))->not->toContain('Dexterity1')
        ->and(array_column($weapon1['stats'], 'text', 'modId'))->toBe(['' => '+25 to Dexterity'])
        ->and($mapper->droppedMods())->toBe([]);
});

/** The plan's section of an export with the item in the slot, beside more of the item set and the tree. */
function sectionWithItem(string $slot, string $item, string $inSet = '', string $overrides = '', ?PobPlanMapper $mapper = null): array
{
    $xml = '<PathOfBuilding2><Build level="80" className="Ranger" />'
        ."<Tree activeSpec=\"1\"><Spec classId=\"2\" treeVersion=\"1_0\" nodes=\"\"><Overrides>{$overrides}</Overrides></Spec></Tree><Skills />"
        .'<Items activeItemSet="1"><Item id="1">'.htmlspecialchars($item).'</Item>'
        ."<ItemSet id=\"1\"><Slot name=\"{$slot}\" itemId=\"1\" />{$inSet}</ItemSet></Items></PathOfBuilding2>";

    return ($mapper ?? app(PobPlanMapper::class))->map(app(PobImport::class)->fromXml($xml))['sections'][PlanSchema::SINGLE_KEY];
}

it('gives each roll of a unique the number of its own line, whatever order the data lists them in', function () {
    $ring = sectionWithItem('Ring 1', <<<'TEXT'
        Rarity: UNIQUE
        The Taming
        Prismatic Ring
        Implicits: 0
        Wind Skills which can be boosted by Elemental Ground Surfaces have:
        46% chance to count as being boosted by Ignited Ground,
        42% chance to count as being boosted by Shocked Ground,
        25% chance to count as being boosted by Chilled Ground
        TEXT)['items']['slots']['ring1'];
    $id = 'UniqueWindSkillsBoostedByAllElementalGrounds1';
    $rolls = app(IconResolver::class)->uniqueModRecords(['explicits' => [['id' => $id]]])[$id]['rolls'];
    $values = array_column($ring['uniqueMods'], 'values', 'id')[$id];

    expect(array_combine(array_column($rolls, 'stat'), $values))->toEqual([
        'wind_skills_count_as_empowered_by_ignited_ground_chance_%' => 46,
        'wind_skills_count_as_empowered_by_shocked_ground_chance_%' => 42,
        'wind_skills_count_as_empowered_by_chilled_ground_chance_%' => 25,
    ]);
});

it('keeps a fixed implicit shown in seconds in the unit of its roll', function () {
    $mace = sectionWithItem('Weapon 1', "Rarity: NORMAL\nLumen Mace\nImplicits: 1\nYour Strikes are Holyflame Boosted once every 7.04 seconds")['items']['slots']['weapon1'];

    expect($mace['implicits'])->toBe([['id' => 'MaceImplicitHolyflameBoost1', 'values' => [7040]]]);
});

it('tells which lines of its definition a unique does not have', function () {
    $mask = sectionWithItem('Helmet', <<<'TEXT'
        Rarity: UNIQUE
        The Vertex
        Tribal Mask
        Implicits: 0
        Has no Attribute Requirements
        +15% to Chaos Resistance
        25% increased Critical Hit Chance
        +5 to Level of all Curse Skills
        Equipment has no Attribute Requirements
        Corrupted
        TEXT)['items']['slots']['helmet'];

    expect($mask['absentLines'])->toBe(['UniqueLocalIncreasedEvasionAndEnergyShield10'])
        ->and(array_column($mask['uniqueMods'], 'id'))->not->toContain('UniqueLocalIncreasedEvasionAndEnergyShield10')
        ->and(array_column($mask['stats'], 'text'))->toBe(['+5 to Level of all Curse Skills']);
});

it('keeps both lines of a mod a unique has twice', function () {
    $bow = sectionWithItem('Weapon 1', <<<'TEXT'
        Rarity: UNIQUE
        Death's Harp
        Dualstring Bow
        Implicits: 1
        Bow Attacks fire an additional Arrow
        +22% to Critical Damage Bonus
        Bow Attacks fire 3 additional Arrows
        Gain 25 Life per enemy killed
        Gain 15 Mana per enemy killed
        TEXT)['items']['slots']['weapon1'];

    expect($bow['stats'])->toBe([])
        ->and($bow)->not->toHaveKey('absentLines')
        ->and(app(PlanItemRules::class)->errors('weapon1', $bow))->toBe([]);
});

it('keeps the skill an item has of those its base grants one of', function () {
    $amulet = sectionWithItem('Amulet', "Rarity: NORMAL\nAbsent Amulet\nImplicits: 1\nGrants Skill: Level 20 Cast on Critical")['items']['slots']['amulet'];

    expect($amulet['grantedSkill'])->toBe('Metadata/Items/Gems/SkillGemCastOnCritical')
        ->and(app(PlanItemRules::class)->errors('amulet', $amulet))->toBe([]);
});

it('keeps the levels of the skills an item grants', function () {
    $staff = sectionWithItem('Weapon 1', "Rarity: UNIQUE\nScreamcatcher\nRoaring Staff\nItem Level: 82\nImplicits: 2\nGrants Skill: Level 19 Unleash\nGrants Skill: Level 19 Eternal Screams\n+30 to Intelligence")['items']['slots']['weapon1'];

    expect($staff['grantedLevels'])->toBe(['Metadata/items/Gems/SkillGemStaffUnleash' => 19, 'Metadata/Items/Gems/SkillGemEternalScreams' => 19])
        ->and(app(PlanItemRules::class)->errors('weapon1', $staff))->toBe([]);
});

it('keeps the item\'s own level of a skill its owner is too low for', function () {
    $staff = sectionWithItem('Weapon 1', "Rarity: UNIQUE\nScreamcatcher\nRoaring Staff\nItem Level: 82\nImplicits: 1\nGrants Skill: Level 12 Unleash (Max Level 19)\n+30 to Intelligence")['items']['slots']['weapon1'];

    expect($staff['grantedLevels'])->toBe(['Metadata/items/Gems/SkillGemStaffUnleash' => 19]);
});

/** The belt of issue #31, its lines raised by its own modifier or as rolled. */
function resistanceBelt(string $lines): array
{
    return sectionWithItem('Belt', "Rarity: RARE\nViper Cord\nUtility Belt\n{$lines}")['items']['slots']['belt'];
}

it('finds the rolls behind resistances raised by a modifier of modifiers', function () {
    $belt = resistanceBelt("Item Level: 82\nImplicits: 0\n+121 to maximum Life\n+52% to Cold Resistance\n+45% to Lightning Resistance\n{desecrated}+28% to Fire Resistance\n{crafted}29% increased Explicit Resistance Modifier magnitudes");
    $stats = array_column($belt['stats'], null, 'modId');

    expect(array_map(static fn (array $stat): array => $stat['values'], $stats))->toEqual([
        'IncreasedLife8' => [121],
        'ColdResist8' => [41],
        'LightningResist6' => [35],
        'FireResist4' => [22],
        'AlloyEffectOfResistanceMods1' => [29],
    ])
        ->and($stats['ColdResist8']['text'])->toBe('+41% to Cold Resistance')
        ->and($stats['FireResist4'])->toMatchArray(['desecrated' => true])->not->toHaveKey('shown')
        ->and($stats['AlloyEffectOfResistanceMods1'])->toMatchArray(['crafted' => true])
        ->and(app(PlanItemRules::class)->errors('belt', $belt))->toBe([]);
});

it('lists the raised values of an item in the build as text', function () {
    $belt = resistanceBelt("Item Level: 82\nImplicits: 0\n+121 to maximum Life\n+52% to Cold Resistance\n{desecrated}+28% to Fire Resistance\n29% increased Explicit Resistance Modifier magnitudes");
    $icons = app(IconResolver::class);
    $lines = new ItemLines($icons, RolledMods::of([['belt' => $belt]], $icons));
    $text = new EquipmentMarkdown($icons, new ReferenceText($icons), $lines, new ShownItemLines($icons, app(ModCatalogue::class), $lines))
        ->render(PlanItemSchema::canonicalSlots(['belt' => $belt]));

    expect($text)->toContain('- +52% to Cold Resistance', '- +28% to Fire Resistance (desecrated)', '- +121 to maximum Life', '- 29% increased Explicit Resistance');
});

it('takes a Catalyst and a modifier of modifiers off together', function () {
    $ring = sectionWithItem('Ring 1', "Rarity: RARE\nPain Loop\nSapphire Ring\nCatalyst: Tul's\nCatalystQuality: 20\nItem Level: 82\nImplicits: 0\n+44% to Cold Resistance\n+45% to Lightning Resistance\n29% increased Explicit Resistance Modifier magnitudes")['items']['slots']['ring1'];
    $values = array_column($ring['stats'], 'values', 'modId');

    expect($values)->toMatchArray(['LightningResist6' => [35]])
        ->and(array_values(array_filter($ring['stats'], static fn (array $stat): bool => str_contains($stat['text'], 'Cold')))[0])->toMatchArray(['text' => '+30% to Cold Resistance', 'values' => [30]]);
});

it('finds a leech behind the hundredths a Catalyst raised', function () {
    $ring = sectionWithItem('Ring 1', "Rarity: RARE\nHonour Knuckle\nSapphire Ring\nCatalyst: Flesh\nCatalystQuality: 20\nItem Level: 82\nImplicits: 0\nLeech 8.53% of Physical Attack Damage as Life")['items']['slots']['ring1'];

    expect($ring['stats'][0])->toMatchArray(['text' => 'Leech 7.11% of Physical Attack Damage as Life', 'values' => [7.11]])
        ->and($ring['stats'][0]['modId'])->not->toBeNull();
});

it('leaves the Catalyst to Path of Building on lines with tags', function () {
    $ring = sectionWithItem('Ring 1', "Rarity: RARE\nPain Loop\nSapphire Ring\nCatalyst: Tul's\nCatalystQuality: 20\nItem Level: 82\nImplicits: 0\n{tags:cold,resistance}+52% to Cold Resistance\n29% increased Explicit Resistance Modifier magnitudes")['items']['slots']['ring1'];

    expect(array_column($ring['stats'], 'values', 'modId'))->toMatchArray(['ColdResist8' => [41]]);
});

/** A ring with a cold Catalyst, its cold lines with the tags. */
function catalystRing(string $tags): array
{
    return sectionWithItem('Ring 1', "Rarity: RARE\nPain Loop\nSapphire Ring\nCatalyst: Tul's\nCatalystQuality: 20\nItem Level: 82\nImplicits: 1\n{$tags}+36% to Cold Resistance\n{$tags}+45% to Cold Resistance\n+30% to Fire Resistance")['items']['slots']['ring1'];
}

it('takes the quality of a Catalyst off lines without tags', function () {
    $ring = catalystRing('');

    expect($ring['implicits'])->toBe([['id' => 'RingImplicitColdResistance1', 'values' => [30]]])
        ->and(array_column($ring['stats'], 'text'))->toEqualCanonicalizing(['+38% to Cold Resistance', '+30% to Fire Resistance'])
        ->and($ring['stats'][0]['modId'])->not->toBeNull();
});

it('keeps lines Path of Building adds the quality to', function () {
    $ring = catalystRing('{tags:cold,resistance}');

    expect($ring['implicits'])->toBe([['id' => 'RingImplicitColdResistance1', 'values' => [36]]])
        ->and(array_column($ring['stats'], 'text'))->toEqualCanonicalizing(['+45% to Cold Resistance', '+30% to Fire Resistance']);
});

it('takes the quality off the lines without tags alone', function () {
    $ring = sectionWithItem('Ring 1', "Rarity: RARE\nPain Loop\nSapphire Ring\nCatalyst: Tul's\nCatalystQuality: 20\nItem Level: 82\nImplicits: 1\n{tags:cold,resistance}+30% to Cold Resistance\n+45% to Cold Resistance")['items']['slots']['ring1'];

    expect($ring['implicits'])->toBe([['id' => 'RingImplicitColdResistance1', 'values' => [30]]])
        ->and(array_column($ring['stats'], 'text'))->toBe(['+38% to Cold Resistance']);
});

it('leaves a raised line no roll explains as text', function () {
    $ring = sectionWithItem('Ring 1', "Rarity: RARE\nPain Loop\nSapphire Ring\nItem Level: 82\nImplicits: 0\n+44% to Cold Resistance\n29% increased Explicit Resistance Modifier magnitudes")['items']['slots']['ring1'];

    expect(array_column($ring['stats'], 'modId', 'text'))->toBe(['29% increased Explicit Resistance Modifier magnitudes' => 'AlloyEffectOfResistanceMods1', '+44% to Cold Resistance' => null]);
});

it('keeps the rolls of an item Path of Building raises itself', function () {
    $belt = resistanceBelt("Crafted: true\nPrefix: {crafted}{range:0.9}AlloyEffectOfResistanceMods1\nSuffix: {range:0}ColdResist8\nItem Level: 82\nImplicits: 0\n{suffix}+41% to Cold Resistance\n{prefix}{crafted}29% increased Explicit Resistance Modifier magnitudes");

    expect(array_column($belt['stats'], 'values', 'modId'))->toEqual(['AlloyEffectOfResistanceMods1' => [29], 'ColdResist8' => [41]]);
});

it('reads which base of a shared name an item is on, and says so where the text does not tell', function (string $line, string $base, array $told) {
    $xml = "<PathOfBuilding2><Build level=\"90\" className=\"Witch\" ascendClassName=\"None\" /><Tree activeSpec=\"1\"><Spec classId=\"1\" nodes=\"\" /></Tree><Skills /><Items activeItemSet=\"1\"><Item id=\"1\">Rarity: NORMAL\nRuneforged Grasping Mail\n{$line}\nImplicits: 0</Item><ItemSet id=\"1\"><Slot name=\"Body Armour\" itemId=\"1\" /></ItemSet></Items></PathOfBuilding2>";
    $mapper = new PobPlanMapper(new IconResolver, new ModCatalogue);
    $plan = $mapper->map((new PobImport)->fromXml($xml));

    expect($plan['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['body']['base']['id'])->toBe($base)
        ->and($mapper->droppedMods()['body'] ?? [])->toBe($told);
})->with([
    ['Base Type Id: Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium3', 'Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium3', []],
    ["Base Type Id: 1=Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium1\nBase Type Id: 2=Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium3\nSelected Base Variant: 2", 'Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium3', []],
    ['Requires: Level 65, 61 Dex, 61 Int', 'Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium2', []],
    ['Requires: Level 65, 61 Str, 61 Dex', 'Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium1', []],
    ['Quality: 0', 'Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium1', ['Runeforged Grasping Mail: which of the bases of this name it is']],
]);

it('keeps the runes on the body and the attribute passives set to something else, and reports a rune it does not know', function () {
    $mapper = app(PobPlanMapper::class);
    $section = sectionWithItem(
        'Ring 1',
        "Rarity: NORMAL\nIron Ring\nImplicits: 0",
        '<RuneSlot slotName="Helmet Rune #1" runeName="Greater Body Rune" /><RuneSlot slotName="Gloves Rune #1" runeName="Unheard-of Rune" /><RuneSlot slotName="Boots Rune #1" runeName="None" />',
        '<AttributeOverride strNodes="" dexNodes="" intNodes=""><other id="2582" dn="Damage" /><other id="7526" dn="Damage" /><other id="3446" dn="Defences" /><other id="2582" dn="Damage" /><other id="12890" dn="Unheard-of" /></AttributeOverride>',
        $mapper,
    );

    expect($section['items']['bodyRunes'])->toBe([['type' => 'rune', 'id' => 'Metadata/Items/SoulCores/RuneLifeGreater'], null, null, null, null])
        ->and($section['tree']['allocation']['variantChoices'])->toBe([2582 => 46793, 7526 => 46793, 3446 => 44242])
        ->and($section['tree']['attributeOptions'])->toBe([12890 => 'Unheard-of'])
        ->and($mapper->droppedByPhase()[0]['slots'])->toBe(['Runes on the body' => ['Unheard-of Rune']]);
});

it('leaves a unique item without author mods but keeps its properties', function () {
    $slots = mapFixture(WITCH_BUILD)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];

    $uniques = array_filter($slots, static fn (array $item): bool => $item['rarity'] === 'unique');

    expect($uniques)->not->toBeEmpty();

    foreach ($uniques as $item) {
        // A unique carries its own modifiers, so none are authored beside lines kept as
        // text; its defensive properties come across as the only way to record the unique's defences.
        expect(array_filter(array_column($item['stats'], 'modId')))->toBe([])
            ->and($item)->not->toHaveKey('req.str')
            ->and($item['props'])->toHaveKeys(['quality', 'armour', 'evasion', 'energyShield', 'block']);
    }
});

it('maps the third weapon set to its own slots', function () {
    $xml = <<<'XML'
    <PathOfBuilding2>
        <Build level="80" className="Duelist" ascendClassName="Master at Arms" />
        <Tree activeSpec="1">
            <Spec classId="3" treeVersion="1_0" nodes="" />
        </Tree>
        <Skills />
        <Items activeItemSet="1">
            <Item id="1">Rarity: NORMAL
    Rattling Sceptre</Item>
            <Item id="2">Rarity: NORMAL
    Splintered Tower Shield</Item>
            <ItemSet id="1" weaponSet="3">
                <Slot name="Weapon 1 Set 3" itemId="1" />
                <Slot name="Weapon 2 Set 3" itemId="2" />
            </ItemSet>
        </Items>
    </PathOfBuilding2>
    XML;

    $slots = app(PobPlanMapper::class)->map((new PobImport)->fromXml($xml))['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];

    expect($slots['weapon1set3']['base'])->toBe(['type' => 'base', 'id' => 'Metadata/Items/Weapons/OneHandWeapons/Sceptres/FourSceptre1'])
        ->and($slots['weapon2set3']['base'])->toBe(['type' => 'base', 'id' => 'Metadata/Items/Armours/Shields/FourShieldStr1'])
        ->and($slots)->not->toHaveKey('weapon1');
});

it('maps the third ring only for a tree that grants the slot', function (string $nodes, bool $mapped) {
    $xml = <<<XML
    <PathOfBuilding2>
        <Build level="80" className="Huntress" ascendClassName="Ritualist" />
        <Tree activeSpec="1">
            <Spec classId="3" treeVersion="1_0" nodes="{$nodes}" />
        </Tree>
        <Skills />
        <Items activeItemSet="1">
            <Item id="1">Rarity: NORMAL
    Iron Ring</Item>
            <ItemSet id="1">
                <Slot name="Ring 3" itemId="1" />
            </ItemSet>
        </Items>
    </PathOfBuilding2>
    XML;

    $slots = PlanSchema::canonicalize(app(PobPlanMapper::class)->map((new PobImport)->fromXml($xml)))['sections'][PlanSchema::SINGLE_KEY]['items']['slots'];

    expect(($slots['ring3']['base'] ?? null) === ['type' => 'base', 'id' => 'Metadata/Items/Rings/FourRing1'])->toBe($mapped);
})->with([
    // Unfurled Finger: "+1 Ring Slot".
    'the granting node allocated' => ['34785', true],
    'no granting node' => ['', false],
]);

/**
 * The mods an item's lines are read as, by id, with what is left as plain text under ''.
 *
 * @param  list<string>  $lines
 * @return array<string, list<string>>
 */
function readAffixes(string $base, int $itemLevel, array $lines): array
{
    $xml = "<PathOfBuilding2><Build level=\"90\" className=\"Witch\" ascendClassName=\"None\"/><Tree activeSpec=\"1\"><Spec classId=\"1\" treeVersion=\"1_0\" nodes=\"\"/></Tree><Skills/><Items activeItemSet=\"1\"><Item id=\"1\">\nRarity: RARE\nTest Item\n{$base}\nItem Level: {$itemLevel}\nImplicits: 0\n".implode("\n", $lines).'</Item><ItemSet id="1"><Slot name="Body Armour" itemId="1"/></ItemSet></Items></PathOfBuilding2>';
    $item = app(PobPlanMapper::class)->map((new PobImport)->fromXml($xml))['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['body'];
    $read = [];

    foreach ($item['stats'] as $stat) {
        $read[$stat['modId'] ?? ''][] = $stat['text'];
    }

    return $read;
}

it('counts the line a hybrid explains once where it stands before the summed one', function () {
    $gloves = sectionWithItem('Gloves', "Rarity: RARE\nBrood Palm\nCommander Gauntlets\nItem Level: 81\nImplicits: 0\n14% increased Armour and Evasion\nAdds 12 to 23 Physical Damage to Attacks\n+175 to maximum Life");
    $lines = explode("\n", implode("\n", array_column($gloves['items']['slots']['gloves']['stats'], 'text')));

    expect(array_filter($lines, static fn (string $line): bool => str_contains($line, 'Armour and Evasion')))->toHaveCount(1)
        ->and(array_column($gloves['items']['slots']['gloves']['stats'], 'modId'))->not->toContain(null);
});

it('splits a summed defence into mods the item level lets on', function () {
    $read = readAffixes('Vile Robe', 72, ['+102 to maximum Energy Shield', '79% increased Energy Shield']);
    $catalogue = app(ModCatalogue::class);

    expect($read)->toHaveCount(3)->not->toHaveKey('')
        ->and(collect($read)->keys()->max(fn (string $id): int => $catalogue->resolve($id)['spawnLevel']))->toBeLessThanOrEqual(72);
});

it('reads a tier above the item level as two mods added together where they fit', function () {
    expect(readAffixes('Vile Robe', 73, ['+15 to maximum Energy Shield', '109% increased Energy Shield', '+52 to Spirit']))
        ->toHaveKeys(['LocalIncreasedEnergyShieldAndBase3', 'LocalIncreasedEnergyShieldPercent6'])
        // No mod to add it up with: the tier the line shows, item level or not.
        ->and(readAffixes('Vile Robe', 73, ['109% increased Energy Shield']))->toHaveKey('LocalIncreasedEnergyShieldPercent8');
});

it('keeps two lines of one wording apart when a hybrid explains one of them', function () {
    $read = readAffixes('Vile Robe', 70, ['+98 to maximum Energy Shield', '34% increased Energy Shield', '76% increased Energy Shield']);

    expect($read)->toHaveKey('LocalIncreasedEnergyShieldAndBase5')->not->toHaveKey('')
        ->and($read['LocalIncreasedEnergyShieldPercent5'] ?? null)->toBe(['76% increased Energy Shield']);
});

test('an imported gem keeps its level, quality and corruption, and what it cannot have is reported', function () {
    $gem = static fn (string $id, string $values): string => "<Skill enabled=\"true\"><Gem gemId=\"{$id}\" nameSpec=\"".basename($id)."\" enabled=\"true\" {$values} /></Skill>";
    $xml = '<PathOfBuilding2><Build level="90" className="Witch" ascendClassName="None" /><Tree activeSpec="1"><Spec classId="1" nodes="" /></Tree><Skills activeSkillSet="1"><SkillSet id="1">'
        .$gem('Metadata/Items/Gems/SkillGemArc', 'level="20" quality="23" corrupted="true" corruptLevel="1"')
        .$gem('Metadata/Items/Gems/SkillGemIceNova', 'level="18" quality="0" corrupted="nil" corruptLevel="0"')
        .$gem('Metadata/Items/Gems/SkillGemLeapSlam', '')
        .$gem('Metadata/Items/Gems/SkillGemFrostBomb', 'level="25" quality="20" corrupted="false" corruptLevel="0"')
        .$gem('Metadata/Items/Gems/SupportGemMartialTempo', 'level="1" quality="0" corrupted="nil" corruptLevel="nil"')
        .$gem('Metadata/Items/Gem/SkillGemPinnacleOfPower', 'level="20" quality="0" corrupted="false" corruptLevel="0"')
        .$gem('Metadata/Items/Gem/SkillGemPinnacleOfPower', 'level="21" quality="0" corrupted="false" corruptLevel="0"')
        .'</SkillSet></Skills><Items /></PathOfBuilding2>';
    $mapper = new PobPlanMapper(new IconResolver, new ModCatalogue);
    $groups = PlanSchema::canonicalize($mapper->map((new PobImport)->fromXml($xml)))['sections'][PlanSchema::SINGLE_KEY]['gems']['groups'];

    expect(array_map(static fn (array $group): array => array_diff_key($group['gems'][0], ['type' => 1, 'id' => 1]), $groups))->toBe([
        ['level' => 20, 'quality' => 23, 'corrupted' => true, 'levelFromCorruption' => 1],
        ['level' => 18, 'quality' => 0],
        [],
        ['quality' => 20],
        [],
        ['level' => 20, 'quality' => 0],
        ['quality' => 0],
    ])->and($mapper->droppedMods())->toBe(['Gems' => ['SkillGemFrostBomb: level 25 is over its highest, 20', 'SkillGemPinnacleOfPower: level 21 is over its highest, 20']]);
});

test('the gem limits are those of gem-core', function () {
    $icons = new IconResolver;

    expect($icons->gemLimits('Metadata/Items/Gems/SkillGemArc'))->toBe(['minLevel' => 1, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 0, 'quality' => 20])
        ->and($icons->gemLimits('Metadata/Items/Gems/SkillGemArc', true))->toBe(['minLevel' => 1, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 1, 'quality' => 23])
        ->and($icons->gemLimits('Metadata/Items/Gems/SupportGemMartialTempo', true))->toBe(['minLevel' => 1, 'level' => 1, 'corruptible' => false, 'levelFromCorruption' => 0, 'quality' => 0])
        ->and($icons->gemLimits('Metadata/Items/Gem/SkillGemPinnacleOfPower', true))->toBe(['minLevel' => 20, 'level' => 20, 'corruptible' => true, 'levelFromCorruption' => 0, 'quality' => 23]);
});

test("a jewel's affixes are matched within what the jewel takes", function (array $lines, bool $corrupted, int $matched) {
    $catalogue = new ModCatalogue;
    $icons = new IconResolver;
    $result = new AffixMatcher($catalogue)->match(
        $lines,
        $icons->itemModDomain('Metadata/Items/Jewels/JewelStr'),
        $icons->itemTags('Metadata/Items/Jewels/JewelStr'),
        'Jewel',
        $catalogue->affixLimits('rare', [], [], 'Jewel', $corrupted),
        rarity: 'rare',
        base: 'Metadata/Items/Jewels/JewelStr',
    );

    expect($result['stats'])->toHaveCount($matched)
        ->and($catalogue->modErrors('rare', $result['stats'], $icons->itemModDomain('Metadata/Items/Jewels/JewelStr'), $icons->itemTags('Metadata/Items/Jewels/JewelStr'), 'Jewel', corrupted: $corrupted, base: 'Metadata/Items/Jewels/JewelStr'))->toBe([]);
})->with(function (): array {
    $prefixes = ['5% increased Area of Effect', 'Break 10% increased Armour', '10% increased Attack Damage'];
    $suffixes = ['15% increased Armour Break Duration', 'Banner Skills have 20% increased Duration', '15% increased Critical Damage Bonus'];

    return [
        'three prefixes' => [$prefixes, false, 2],
        'three prefixes, one more allowed' => [[...$prefixes, '+1 Prefix Modifier allowed'], false, 4],
        'five on a corrupted one' => [[...$prefixes, ...array_slice($suffixes, 0, 2)], true, 5],
        'never six on a corrupted one' => [[...$prefixes, ...$suffixes], true, 5],
    ];
});

test('converting a build keeps the prefix a later mod of the jewel allows, in its place', function () {
    [$icons, $catalogue] = [new IconResolver, new ModCatalogue];
    $stats = [
        $catalogue->modSnapshot('JewelAreaofEffect', [5], ''),
        $catalogue->modSnapshot('JewelArmourBreak', [10], ''),
        $catalogue->modSnapshot('JewelAttackDamage', [10], ''),
        $catalogue->modSnapshot('CraftedJewelAdditionalPrefixAllowed', [1, 0], ''),
    ];
    $data = PlanSchema::blank();
    $data['sections']['act-1']['items']['slots']['weapon1'] = [
        'base' => ['type' => 'base', 'id' => 'Metadata/Items/Weapons/TwoHandWeapons/TwoHandSwords/FourTwoHandSword12'],
        'jewels' => [['base' => ['type' => 'base', 'id' => 'Metadata/Items/Jewels/JewelStr'], 'rarity' => 'rare', 'stats' => $stats]],
    ];
    $from = new ArchivedCatalogues('0.5', null, '4.5.0.0', 'old', $icons, $catalogue, app(ClassCatalog::class), app(TreeIndex::class));

    $converted = new PlanConversion($from, $icons, $catalogue, app(TreeJewelRules::class))->convert(PlanSchema::canonicalize($data));

    expect(array_column($converted['data']['sections']['act-1']['items']['slots']['weapon1']['jewels'][0]['stats'], 'modId'))->toBe(array_column($stats, 'modId'))
        ->and($converted['report']['removed'])->toBe([]);
});

test('converting a build leaves out a granted skill the live base does not offer', function () {
    [$icons, $catalogue] = [new IconResolver, new ModCatalogue];
    $data = PlanSchema::blank();
    $data['sections']['act-1']['items']['slots']['amulet'] = ['base' => ['type' => 'base', 'id' => 'Metadata/Items/Amulets/FourAmuletB1c'], 'grantedSkill' => 'Metadata/Items/Gems/SkillGemHeraldOfAsh'];
    $data['sections']['act-1']['items']['slots']['ring1'] = ['base' => ['type' => 'base', 'id' => 'Metadata/Items/Rings/FourRing1']];
    $from = new ArchivedCatalogues('0.5', null, '4.5.0.0', 'old', $icons, $catalogue, app(ClassCatalog::class), app(TreeIndex::class));

    $converted = new PlanConversion($from, $icons, $catalogue, app(TreeJewelRules::class))->convert(PlanSchema::canonicalize($data));

    expect($converted['data']['sections']['act-1']['items']['slots']['amulet'])->not->toHaveKey('grantedSkill')
        ->and(array_column($converted['report']['removed'], 'name'))->toBe(['Grants Skill: Herald of Ash']);
});

test('converting a build takes out the runes on the body the live data lacks, and says so', function () {
    [$icons, $catalogue] = [new IconResolver, new ModCatalogue];
    $rune = static fn (string $id): array => ['type' => 'rune', 'id' => $id];
    $data = PlanSchema::blank();
    $data['sections']['act-1']['items']['bodyRunes'] = [$rune('Gone Rune'), $rune('Metadata/Items/SoulCores/RuneLifeGreater'), null, null, null];
    $from = new ArchivedCatalogues('0.5', null, '4.5.0.0', 'old', $icons, $catalogue, app(ClassCatalog::class), app(TreeIndex::class));

    $converted = new PlanConversion($from, $icons, $catalogue, app(TreeJewelRules::class))->convert(PlanSchema::canonicalize($data));

    expect($converted['data']['sections']['act-1']['items']['bodyRunes'])->toBe([null, $rune('Metadata/Items/SoulCores/RuneLifeGreater'), null, null, null])
        ->and($converted['report']['removed'])->toBe([['kind' => 'rune', 'name' => 'Gone Rune', 'phases' => ['Act I']]]);
});

test('converting a build whose skill is gone does not take the support after it for the one granted', function (array $gems, array $kept) {
    [$icons, $catalogue] = [new IconResolver, new ModCatalogue];
    $data = PlanSchema::blank();
    $data['sections']['act-1']['gems']['groups'] = [[
        'gems' => array_map(static fn (string $id): array => ['type' => 'gem', 'id' => $id], $gems),
        'source' => ['type' => 'item', 'slot' => 'helmet'],
        'main' => true,
        'mainSkill' => 2,
    ]];
    $from = new ArchivedCatalogues('0.5', null, '4.5.0.0', 'old', $icons, $catalogue, app(ClassCatalog::class), app(TreeIndex::class));

    $group = new PlanConversion($from, $icons, $catalogue, app(TreeJewelRules::class))->convert(PlanSchema::canonicalize($data))['data']['sections']['act-1']['gems']['groups'][0];

    expect(array_keys(array_diff_key($group, ['id' => 1, 'gems' => 1])))->toBe($kept);
})->with([
    'the skill gone' => [['SkillGemGone', 'Metadata/Items/Gem/SupportGemHeft'], ['main']],
    'a support gone' => [['Metadata/Items/Gems/SkillGemArc', 'SupportGemGone'], ['source', 'main']],
    'nothing gone' => [['Metadata/Items/Gems/SkillGemArc', 'Metadata/Items/Gem/SupportGemHeft'], ['source', 'main', 'mainSkill']],
]);

test('an item is told without the lines of its unique it does not have', function () {
    $icons = app(IconResolver::class);
    $item = ['base' => ['type' => 'unique', 'id' => 'The Vertex']];

    expect(implode("\n", TreeJewelText::lines($item, $icons)))->toContain('to Chaos Resistance')
        ->and(implode("\n", TreeJewelText::lines([...$item, 'absentLines' => ['UniqueChaosResist15']], $icons)))->not->toContain('to Chaos Resistance');
});

it('keeps a tree jewel whose option a Vaal modifier replaced, and leaves one of an unknown line as text', function (array $lines, array $vaal, ?array $ids) {
    $jewel = new EquippedItem(slot: 'Jewel', rarity: 'UNIQUE', name: 'Flesh Crucible', baseType: 'Diamond', itemLevel: 82, implicitsCount: 0, mods: $lines, corrupted: true, vaalLines: $vaal);
    $snapshot = new BuildSnapshot(level: 1, class: '', ascendancy: null, classId: 0, treeVersion: '', passiveNodes: [], skillGroups: [], items: [], jewelItems: [0 => $jewel]);
    $item = app(PobPlanMapper::class)->treeJewels($snapshot)[0]['item'] ?? null;

    expect($item === null ? null : array_column($item['uniqueMods'], 'id'))->toBe($ids);
})->with([
    'replaced' => [['20% less Damage', 'Whispers of Doom'], ['20% less Damage' => '(10-20)% less Damage'], ['UniqueMutatedVaalVivisectionPriceDamage', 'UniqueRandomKeystoneFromTable1']],
    'its own' => [['20% less Damage', 'Whispers of Doom'], [], ['UniqueRandomKeystoneFromTable1', 'UniqueVivisectionPriceDamage1']],
    'an unknown keystone beside it' => [['20% less Damage', 'Not A Keystone'], ['20% less Damage' => '(10-20)% less Damage'], null],
]);

/** The gem groups a skill set becomes, as the plan stores them, and what was reported of them. */
function groupsOfSkills(string $skills, string $build = ''): array
{
    $xml = "<PathOfBuilding2><Build level=\"90\" className=\"Witch\" ascendClassName=\"None\">{$build}</Build><Tree activeSpec=\"1\"><Spec classId=\"1\" nodes=\"\" /></Tree><Skills activeSkillSet=\"1\"><SkillSet id=\"1\">{$skills}</SkillSet></Skills><Items /></PathOfBuilding2>";
    $mapper = new PobPlanMapper(new IconResolver, new ModCatalogue);
    $plan = PlanSchema::canonicalize($mapper->map((new PobImport)->fromXml($xml)));

    return ['build' => $plan['build'], 'groups' => $plan['sections'][PlanSchema::SINGLE_KEY]['gems']['groups'], 'dropped' => $mapper->droppedMods()];
}

test('an imported skill keeps the weapon sets it is used with', function (string $sets, ?array $kept) {
    $groups = groupsOfSkills("<Skill enabled=\"true\" {$sets}><Gem gemId=\"Metadata/Items/Gems/SkillGemArc\" nameSpec=\"Arc\" level=\"20\" /></Skill>")['groups'];

    expect($groups[0]['weaponSets'] ?? null)->toBe($kept);
})->with([
    'not said' => ['', null],
    'all' => ['set1="true" set2="true" set3="true"', null],
    'the first and the third' => ['set1="true" set2="false" set3="true"', [1, 3]],
    'from before the third set' => ['set1="false" set2="true"', [2]],
    'both of an export from before the third' => ['set1="true" set2="true"', null],
    'none, which Path of Building takes for all' => ['set1="false" set2="false" set3="false"', null],
]);

test('an imported skill keeps what it is from', function (string $source, ?array $kept, array $dropped) {
    ['groups' => $groups, 'dropped' => $reported] = groupsOfSkills("<Skill enabled=\"true\" {$source}><Gem gemId=\"Metadata/Items/Gems/SkillGemArc\" nameSpec=\"Arc\" level=\"20\" /></Skill>");

    expect($groups[0]['source'] ?? null)->toBe($kept)
        ->and($reported)->toBe($dropped);
})->with([
    'a gem' => ['', null, []],
    'an item' => ['source="Item:7:Doom Song, Wand" slot="Weapon 1 Swap"', ['type' => 'item', 'slot' => 'weapon1swap'], []],
    'a passive' => ['source="Tree:42"', ['type' => 'tree', 'node' => 42], []],
    'a weapon\'s attack' => ['source="Default Attack" slot="Weapon 1"', ['type' => 'attack', 'slot' => 'weapon1'], []],
    'an item with no place in the plan' => ['source="Item:7:Doom Song, Wand" slot="Tail 1"', null, ['Gems' => ['Arc: what grants it, Tail 1']]],
]);

test('an imported skill keeps its minion, the build the monsters to pick from', function () {
    ['build' => $build, 'groups' => $groups, 'dropped' => $dropped] = groupsOfSkills(
        '<Skill enabled="true"><Gem gemId="Metadata/Items/Gems/SkillGemArc" nameSpec="Arc" level="20" skillMinion="Metadata/Monsters/B" skillMinionCalcs="nil" skillMinionSkill="2" skillMinionItemSet="3" /></Skill>',
        '<Spectre id="Metadata/Monsters/A" /><BeastCompanion id="Metadata/Monsters/B" /><BeastCompanion id="Metadata/Monsters/C" />',
    );

    expect($groups[0]['gems'][0]['minion'])->toBe(['id' => 'Metadata/Monsters/B', 'skill' => 2])
        ->and($build['spectres'])->toBe(['Metadata/Monsters/A'])
        ->and($build['beastCompanions'])->toBe(['Metadata/Monsters/B', 'Metadata/Monsters/C'])
        ->and($dropped)->toBe(['Gems' => ['Arc: the item set of its minion']]);
});

it('keeps the main skill of the main one of two copies joined', function (array $own, array $granted, array $picked) {
    $gems = [['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemExsanguinate']];
    $joined = app(GrantedSkillPairs::class)->join([
        ['id' => 'own', 'gems' => $gems, ...$own],
        ['id' => 'granted', 'gems' => $gems, 'source' => ['type' => 'tree', 'node' => 26282], ...$granted],
    ]);

    expect($joined)->toHaveCount(1)
        ->and(array_intersect_key($joined[0], ['main' => 1, 'mainSkill' => 1, 'calcsMainSkill' => 1]))->toEqual($picked);
})->with([
    'the granted is main' => [['mainSkill' => 3], ['main' => true, 'calcsMainSkill' => 2], ['main' => true, 'calcsMainSkill' => 2]],
    'the author\'s is main' => [['main' => true], ['mainSkill' => 2], ['main' => true]],
    'neither is main' => [['mainSkill' => 3], ['mainSkill' => 2, 'calcsMainSkill' => 2], ['mainSkill' => 3, 'calcsMainSkill' => 2]],
]);

/** A skill of an export; its supports by the ends of their ids. */
function skillXml(string $skill, int $level = 20, string $attributes = '', string ...$supports): string
{
    $gems = array_map(static fn (string $support): string => "<Gem gemId=\"Metadata/Items/Gems/SupportGem{$support}\" nameSpec=\"{$support}\" level=\"1\" />", $supports);

    return "<Skill enabled=\"true\" {$attributes}><Gem gemId=\"Metadata/Items/Gems/SkillGem{$skill}\" nameSpec=\"{$skill}\" level=\"{$level}\" />".implode('', $gems).'</Skill>';
}

/** The skills an import has, each as "skill level + supports @ where from [weapon sets]". */
function importedSkills(string $skills): array
{
    return array_map(static fn (array $group): string => str_replace('SkillGem', '', basename($group['gems'][0]['id'])).' '.$group['gems'][0]['level']
        .implode('', array_map(static fn (array $gem): string => ' + '.str_replace('SupportGem', '', basename($gem['id'])), array_slice($group['gems'], 1)))
        .(isset($group['source']) ? ' @ '.($group['source']['slot'] ?? $group['source']['node']) : '')
        .(isset($group['weaponSets']) ? ' ['.implode(',', $group['weaponSets']).']' : ''), groupsOfSkills($skills)['groups']);
}

it('joins the two copies of a granted skill', function (string $skills, array $joined) {
    expect(importedSkills($skills))->toBe($joined);
})->with([
    'by its place, with the supports of both' => fn (): array => [
        skillXml('Exsanguinate', 20, '', 'Heft', 'Supercritical')
        .skillXml('EternalScreams', 14, '', 'Heft')
        .skillXml('LeapSlam')
        .skillXml('Exsanguinate', 20, 'source="Tree:26282"')
        .skillXml('EternalScreams', 19, 'source="Item:16:Screamcatcher, Roaring Staff" slot="Weapon 1" set1="true" set2="false" set3="false"', 'Heft', 'Supercritical'),
        ['Exsanguinate 20 + Heft + Supercritical @ 26282', 'EternalScreams 19 + Heft + Supercritical @ weapon1 [1]', 'LeapSlam 20'],
    ],
    'the one of its level before any other' => fn (): array => [
        skillXml('EternalScreams', 11, '', 'Heft').skillXml('EternalScreams', 20, '', 'Supercritical')
        .skillXml('EternalScreams', 20, 'source="Item:1:A" slot="Gloves"').skillXml('EternalScreams', 11, 'source="Item:2:B" slot="Boots"'),
        ['EternalScreams 11 + Heft @ boots', 'EternalScreams 20 + Supercritical @ gloves'],
    ],
    'more of them with one grant' => fn (): array => [
        skillXml('Exsanguinate', 11, '', 'Heft').skillXml('Exsanguinate', 20, '', 'Supercritical').skillXml('Exsanguinate', 20, 'source="Tree:26282"'),
        ['Exsanguinate 20 + Heft + Supercritical @ 26282'],
    ],
    'with the weapon sets the author gave it' => fn (): array => [
        skillXml('Exsanguinate', 20, 'set1="true" set2="false" set3="false"', 'Heft').skillXml('Exsanguinate', 20, 'source="Tree:26282"'),
        ['Exsanguinate 20 + Heft @ 26282 [1]'],
    ],
    'not of a skill that is a gem too' => fn (): array => [
        skillXml('LeapSlam', 20, '', 'Heft').skillXml('LeapSlam', 20, 'source="Item:1:A" slot="Gloves"'),
        ['LeapSlam 20 + Heft', 'LeapSlam 20 @ gloves'],
    ],
    'not of two items' => fn (): array => [
        skillXml('EternalScreams', 19, 'source="Item:1:A" slot="Weapon 1"').skillXml('EternalScreams', 19, 'source="Item:2:B" slot="Weapon 1 Swap"'),
        ['EternalScreams 19 @ weapon1', 'EternalScreams 19 @ weapon1swap'],
    ],
    'not of a weapon of another weapon set' => fn (): array => [
        skillXml('EternalScreams', 19, 'set1="false" set2="true" set3="true"', 'Heft').skillXml('EternalScreams', 19, 'source="Item:1:A" slot="Weapon 1"'),
        ['EternalScreams 19 + Heft [2,3]', 'EternalScreams 19 @ weapon1'],
    ],
    'not where the supports do not fit in one' => fn (): array => [
        skillXml('Exsanguinate', 20, '', 'Heft', 'Supercritical', 'Precision').skillXml('Exsanguinate', 20, 'source="Tree:26282"', 'Clarity', 'Vitality', 'PhysicalMastery'),
        ['Exsanguinate 20 + Heft + Supercritical + Precision', 'Exsanguinate 20 + Clarity + Vitality + PhysicalMastery @ 26282'],
    ],
]);

/** The jewel of an export with the item's text, as the plan has it, and again after an export and an import. */
function beltStatsTwice(string $text): array
{
    $xml = "<PathOfBuilding2><Build level=\"90\" className=\"Witch\" ascendClassName=\"None\" /><Tree activeSpec=\"1\"><Spec classId=\"1\" nodes=\"\" /></Tree><Skills /><Items activeItemSet=\"1\"><Item id=\"1\">{$text}</Item><ItemSet id=\"1\"><Slot name=\"Belt\" itemId=\"1\" /></ItemSet></Items></PathOfBuilding2>";
    $read = static fn (string $xml): array => PlanSchema::canonicalize(app()->make(PobPlanMapper::class)->map((new PobImport)->fromXml($xml)));
    $plan = $read($xml);
    $again = $read((new PobImport)->decode(app(PobExporter::class)->plan('', $plan)->code));

    return array_map(static fn (array $plan): array => $plan['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['belt']['stats'], [$plan, $again]);
}

it('shows a line a unique\'s definition lacks with what its Catalyst adds, however often it is exported', function () {
    $jewel = <<<'TEXT'
    Rarity: UNIQUE
    Heart of the Well
    Diamond
    Catalyst: Esh's
    CatalystQuality: 20
    Item Level: 81
    Implicits: 0
    {tags:unveiled_mod,heart_unique_jewel_suffix,speed}{desecrated}{range:1}(1-2)% increased Movement Speed
    {tags:chaos_damage,unveiled_mod,heart_unique_jewel_prefix,damage,chaos}{desecrated}{range:0.5}Gain (7-13)% of Damage as Extra Chaos Damage
    {tags:unveiled_mod,heart_unique_jewel_suffix,attack,speed}{desecrated}{range:1}(2-3)% increased Attack Speed
    {tags:unveiled_mod,heart_unique_jewel_suffix,damage,critical}{desecrated}{range:0.833333}(6-12)% increased Critical Damage Bonus
    {tags:caster_critical,unveiled_mod,heart_unique_jewel_suffix,caster,critical}{desecrated}{range:0.25}(4-8)% increased Critical Hit Chance for Spells
    {tags:elemental_damage,unveiled_mod,heart_unique_jewel_prefix,damage,elemental,lightning}{desecrated}{range:1}Gain (9-15)% of Damage as Extra Lightning Damage
    TEXT;

    foreach (beltStatsTwice($jewel) as $stats) {
        expect(array_column($stats, 'text'))->toBe(['Gain 18% of Damage as Extra Lightning Damage']);
    }
});

it('reads the two lines of a desecrated modifier as one, though the first is worded as another', function () {
    $jewel = <<<'TEXT'
    Rarity: RARE
    Oblivion Creed
    Sapphire
    Crafted: true
    Prefix: {range:1}JewelSpellDamage
    Prefix: None
    Item Level: 73
    Implicits: 0
    {tags:caster_damage,damage,caster}{prefix}{range:1}(8-12)% increased Spell Damage
    {tags:caster_damage,defences,unveiled_mod,energy_shield,damage,caster}{prefix}{desecrated}{custom}{range:1}(4-8)% increased Spell Damage
    {tags:caster_damage,defences,unveiled_mod,energy_shield,damage,caster}{prefix}{desecrated}{custom}{range:0.8}(5-10)% increased maximum Energy Shield
    TEXT;

    expect(array_column(beltStatsTwice($jewel)[0], 'modId'))->toEqualCanonicalizing(['JewelSpellDamage', 'AbyssModJewelPrefixSpellDamageEnergyShield']);
});

test('an import tells of a gem it does not know, and takes no other for the one granted or the main one', function (string $gems, array $kept) {
    ['groups' => $groups, 'dropped' => $dropped] = groupsOfSkills("<Skill enabled=\"true\" source=\"Tree:42\" mainActiveSkill=\"2\">{$gems}</Skill>");

    expect(array_keys(array_intersect_key($groups[0], ['source' => 1, 'mainSkill' => 1])))->toEqualCanonicalizing($kept)
        ->and($dropped)->toBe(['Gems' => ['Gone: no gem of this name']]);
})->with([
    'the first one' => ['<Gem gemId="Metadata/Items/Gems/SkillGemGone" nameSpec="Gone" /><Gem gemId="Metadata/Items/Gems/SkillGemArc" nameSpec="Arc" /><Gem gemId="Metadata/Items/Gems/SkillGemSpark" nameSpec="Spark" />', []],
    'a later one' => ['<Gem gemId="Metadata/Items/Gems/SkillGemArc" nameSpec="Arc" /><Gem gemId="Metadata/Items/Gems/SkillGemGone" nameSpec="Gone" />', ['source']],
    'a support' => ['<Gem gemId="Metadata/Items/Gems/SkillGemArc" nameSpec="Arc" /><Gem gemId="Metadata/Items/Gems/SupportGemGone" nameSpec="Gone" /><Gem gemId="Metadata/Items/Gems/SkillGemSpark" nameSpec="Spark" />', ['source', 'mainSkill']],
]);

test('an imported skill without a gem is known by its name', function () {
    $groups = groupsOfSkills('<Skill enabled="true" source="Item:7:Empyrean Gnarl, Withered Wand" slot="Weapon 1"><Gem nameSpec="Elemental Discharge" skillId="TriggeredElementalDischargeOnConsumeIgnitePlayer" level="20" /><Gem gemId="Metadata/Items/Gems/SupportGemHeft" nameSpec="Heft" level="1" /></Skill>')['groups'];

    expect(array_column($groups[0]['gems'], 'id'))->toBe(['Metadata/Items/Gems/SkillGemTriggeredElementalDischargeOnConsumeIgnite', 'Metadata/Items/Gem/SupportGemHeft']);
});

it('reads an affix of a sanctified item past its range as the one the export names', function (bool $sanctified, array $expected) {
    $ring = "Rarity: RARE\nSoul Grasp\nMnemonic Ring\nCrafted: true\nPrefix: {range:-0.857}IncreasedMana11\nItem Level: 82\nImplicits: 0\n{tags:resource,mana}{prefix}+138 to maximum Mana".($sanctified ? "\nSanctified" : '');
    [$stats, $again] = beltStatsTwice($ring);

    expect(array_map(static fn (array $stat): array => [$stat['modId'], $stat['values']], $stats))->toBe($expected)
        ->and($again)->toBe($stats)
        ->and(app(PlanItemRules::class)->errors('ring1', ['rarity' => 'rare', 'base' => ['type' => 'base', 'id' => 'Metadata/Items/Rings/FourRingB3'], 'sanctified' => $sanctified, 'itemLevel' => 82, 'stats' => $stats]))->toBe([]);
})->with([
    'sanctified' => [true, [['IncreasedMana11', [138]]]],
    'not' => [false, [['IncreasedMana10', [138]]]],
]);
