<?php

use App\Pob\IconResolver;
use Illuminate\Support\Collection;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

test('the reference search returns matching gems', function () {
    $response = getJson(route('planner.references', ['q' => 'ice nova', 'type' => 'gem']));

    $response->assertOk()->assertJsonStructure([
        'results' => [['type', 'id', 'name', 'icon', 'category', 'tooltip']],
    ]);

    $results = $response->json('results');

    expect($results)->not->toBeEmpty()
        ->and(collect($results)->every(fn (array $r): bool => $r['type'] === 'gem'))->toBeTrue()
        ->and(collect($results)->pluck('name'))->toContain('Ice Nova');
});

test('the skill gem filter excludes support gems', function () {
    $results = collect(getJson(route('planner.references', [
        'q' => 'fire',
        'type' => 'gem',
        'gemKind' => 'skill',
    ]))->assertOk()->json('results'));

    // A group's first slot only takes an active or meta skill - never a support.
    expect($results)->not->toBeEmpty()
        ->and($results->pluck('category')->unique()->all())->not->toContain('Support Gem')
        ->and($results->every(fn (array $r): bool => in_array($r['category'], ['Skill Gem', 'Meta Skill Gem'], true)))->toBeTrue();
});

test('a search gives as many matches as it is asked for', function () {
    $count = fn (array $query): int => count(getJson(route('planner.references', ['q' => 'a', 'type' => 'gem', ...$query]))->assertOk()->json('results'));

    expect($count([]))->toBe(20)
        ->and($count(['limit' => 500]))->toBeGreaterThan(20);

    getJson(route('planner.references', ['q' => 'a', 'limit' => 501]))->assertInvalid(['limit']);
});

test('the support gem filter returns only support gems', function () {
    $results = collect(getJson(route('planner.references', [
        'q' => 'fire',
        'type' => 'gem',
        'gemKind' => 'support',
    ]))->assertOk()->json('results'));

    expect($results)->not->toBeEmpty()
        ->and($results->pluck('category')->unique()->all())->toBe(['Support Gem']);
});

test('a gem of the game\'s Meta Skill Gem class is named so', function () {
    $herald = collect(getJson(route('planner.references', ['q' => 'cast on critical', 'type' => 'gem']))->assertOk()->json('results'))->first();

    expect($herald['category'] ?? null)->toBe('Meta Skill Gem');
});

test('the Parry gems the item bases grant are offered, each told apart by its label', function () {
    $parries = collect(getJson(route('planner.references', ['q' => 'parry', 'type' => 'gem', 'gemKind' => 'skill']))->assertOk()->json('results'))
        ->where('name', 'Parry');

    expect($parries->pluck('id')->all())->toContain('Metadata/Items/Gem/SkillGemParry', 'Metadata/Items/Gem/SkillGemParrySword', 'Metadata/Items/Gem/SkillGemParryDagger', 'Metadata/Items/Gem/SkillGemParrySwordTwoHand')
        ->and($parries->pluck('variant')->filter()->unique())->toHaveCount($parries->count());
});

test('an out-of-range gem kind is rejected', function () {
    getJson(route('planner.references', ['q' => 'fire', 'type' => 'gem', 'gemKind' => 'passive']))
        ->assertInvalid(['gemKind']);
});

test('the reference search returns matching runes', function () {
    $results = getJson(route('planner.references', ['q' => 'rune', 'type' => 'rune']))
        ->assertOk()
        ->json('results');

    expect($results)->not->toBeEmpty()
        ->and(collect($results)->every(fn (array $r): bool => $r['type'] === 'rune'))->toBeTrue();
});

test('soul cores are categorised apart from plain runes', function () {
    $soulCores = collect(getJson(route('planner.references', [
        'q' => 'soul core',
        'type' => 'rune',
    ]))->assertOk()->json('results'));

    expect($soulCores)->not->toBeEmpty()
        ->and($soulCores->pluck('category')->unique()->all())->toBe(['Soul Core']);

    $rune = collect(getJson(route('planner.references', [
        'q' => 'desert',
        'type' => 'rune',
    ]))->assertOk()->json('results'))->firstWhere('name', 'Desert Rune');

    expect($rune['category'])->toBe('Rune');
});

test('the search covers both gems and runes when no type is given', function () {
    $types = collect(getJson(route('planner.references', ['q' => 'rune']))->json('results'))
        ->pluck('type')
        ->unique();

    // "rune" matches rune names; gems may or may not match. No type filter, so
    // the endpoint is free to return either kind.
    expect($types->contains('rune'))->toBeTrue();
});

test('a query that matches nothing returns an empty list', function () {
    getJson(route('planner.references', ['q' => 'zzzznotathing']))
        ->assertOk()
        ->assertExactJson(['results' => []]);
});

test('the query is required', function () {
    getJson(route('planner.references'))->assertInvalid(['q']);
});

test('the reference search returns matching unique items', function () {
    $results = getJson(route('planner.references', ['q' => 'bramblejack', 'type' => 'unique']))
        ->assertOk()
        ->json('results');

    expect($results)->not->toBeEmpty()
        ->and(collect($results)->every(fn (array $r): bool => $r['type'] === 'unique'))->toBeTrue()
        ->and(collect($results)->pluck('name'))->toContain('Bramblejack')
        ->and($results[0]['category'])->toContain('Unique')
        ->and($results[0]['flavour'])->not->toBeNull();
});

test('a category filter restricts unique results to those base types', function () {
    $results = getJson(route('planner.references', [
        'q' => 'red',
        'type' => 'unique',
        'categories' => 'Crossbow',
    ]))->assertOk()->json('results');

    expect($results)->not->toBeEmpty()
        ->and(collect($results)->every(fn (array $r): bool => $r['category'] === 'Unique Crossbow'))
        ->toBeTrue();
});

test('weapon bases report whether they are two-handed', function () {
    $bows = collect(getJson(route('planner.references', [
        'q' => 'bow',
        'type' => 'base',
        'categories' => 'Bow',
    ]))->assertOk()->json('results'));

    expect($bows)->not->toBeEmpty()
        ->and($bows->every(fn (array $r): bool => $r['twoHanded'] === true))->toBeTrue();

    $wands = collect(getJson(route('planner.references', [
        'q' => 'wand',
        'type' => 'base',
        'categories' => 'Wand',
    ]))->assertOk()->json('results'));

    expect($wands)->not->toBeEmpty()
        ->and($wands->every(fn (array $r): bool => $r['twoHanded'] === false))->toBeTrue();
});

test('weapon bases carry their GGPK weapon stats; non-weapons carry none', function () {
    $crossbows = collect(getJson(route('planner.references', [
        'q' => 'crossbow',
        'type' => 'base',
        'categories' => 'Crossbow',
    ]))->assertOk()->json('results'));

    expect($crossbows)->not->toBeEmpty()
        ->and($crossbows->every(fn (array $r): bool => is_array($r['weapon'])
            && $r['weapon']['damageMax'] > 0
            && $r['weapon']['critical'] > 0
            && $r['weapon']['attackTime'] > 0
            && $r['weapon']['reloadTime'] > 0))->toBeTrue();

    // Sceptres have no WeaponTypes row (caster weapon) but do grant Spirit.
    $sceptres = collect(getJson(route('planner.references', [
        'q' => 'sceptre',
        'type' => 'base',
        'categories' => 'Sceptre',
    ]))->assertOk()->json('results'));

    expect($sceptres)->not->toBeEmpty()
        ->and($sceptres->every(fn (array $r): bool => $r['weapon'] === null && $r['spirit'] > 0))
        ->toBeTrue();

    $helmets = collect(getJson(route('planner.references', [
        'q' => 'greathelm',
        'type' => 'base',
        'categories' => 'Helmet',
    ]))->assertOk()->json('results'));

    expect($helmets)->not->toBeEmpty()
        ->and($helmets->every(fn (array $r): bool => $r['weapon'] === null && $r['spirit'] === 0))
        ->toBeTrue();
});

test('the search returns non-unique base types for a slot category', function () {
    $results = getJson(route('planner.references', [
        'q' => 'greathelm',
        'type' => 'base',
        'categories' => 'Helmet',
    ]))->assertOk()->json('results');

    expect($results)->not->toBeEmpty()
        ->and(collect($results)->every(fn (array $r): bool => $r['type'] === 'base' && $r['category'] === 'Helmet'))
        ->toBeTrue();
});

/** Weapon and off-hand category sets, mirroring EQUIPMENT_SLOTS in the planner types. */
const WEAPON_CATEGORIES = [
    'Mace', 'Axe', 'Sword', 'Claw', 'Dagger', 'Flail', 'Spear', 'Bow',
    'Crossbow', 'Staff', 'Warstaff', 'Sceptre', 'Wand', 'Talisman',
];
const OFFHAND_CATEGORIES = ['Shield', 'Focii', 'Quiver'];

/**
 * Each paper-doll slot and the base categories its picker filters on (mirrors
 * EQUIPMENT_SLOTS in resources/js/types/planner.ts). A slot lists only base and unique
 * items whose category is one of these - so a life-flask slot never offers a wand.
 *
 * @return array<string, array{0: list<string>}>
 */
function slotCategoryDataset(): array
{
    return [
        'Weapon' => [WEAPON_CATEGORIES],
        'Off-hand' => [[...WEAPON_CATEGORIES, ...OFFHAND_CATEGORIES]],
        'Helmet' => [['Helmet']],
        'Amulet' => [['Amulet']],
        'Body Armour' => [['Body Armour']],
        'Ring' => [['Ring']],
        'Gloves' => [['Gloves']],
        'Boots' => [['Boots']],
        'Belt' => [['Belt']],
        'Life Flask' => [['Life Flask']],
        'Mana Flask' => [['Mana Flask']],
        'Charm' => [['Charm']],
    ];
}

/**
 * A single-letter query the slot's picker returns at least one item for - discovered from
 * live GGPK data, so the test never hard-codes an item name (and never trips over the
 * prefix search on apostrophes in a full name).
 *
 * @param  list<string>  $categories
 */
function sampleQuery(IconResolver $icons, string $type, array $categories): ?string
{
    foreach (str_split('aeiourlnstbcdmpghwfkv') as $prefix) {
        if ($icons->searchReferences($prefix, [$type], $categories, null, 5) !== []) {
            return $prefix;
        }
    }

    return null;
}

test('a slot picker lists only base and unique items of the slot categories', function (array $categories) {
    $icons = app(IconResolver::class);

    // Base rarities (normal / magic / rare): every returned item is a base of one of the
    // slot's categories - nothing else leaks in.
    $baseQuery = sampleQuery($icons, 'base', $categories);
    expect($baseQuery)->not->toBeNull();

    $bases = collect(getJson(route('planner.references', [
        'q' => $baseQuery,
        'type' => 'base',
        'categories' => implode(',', $categories),
    ]))->assertOk()->json('results'));

    expect($bases)->not->toBeEmpty()
        ->and($bases->pluck('type')->unique()->all())->toBe(['base'])
        ->and($bases->pluck('category')->unique()->diff($categories))->toBeEmpty();

    // Unique rarity: every returned item is a unique of one of the slot's categories (the
    // display category is prefixed "Unique "). A gem or a foreign unique would fail this.
    $uniqueQuery = sampleQuery($icons, 'unique', $categories);
    expect($uniqueQuery)->not->toBeNull();

    $uniques = collect(getJson(route('planner.references', [
        'q' => $uniqueQuery,
        'type' => 'unique',
        'categories' => implode(',', $categories),
    ]))->assertOk()->json('results'));

    $allowedUnique = collect($categories)->map(fn (string $c): string => 'Unique '.$c)->all();

    expect($uniques)->not->toBeEmpty()
        ->and($uniques->pluck('type')->unique()->all())->toBe(['unique'])
        ->and($uniques->pluck('category')->unique()->diff($allowedUnique))->toBeEmpty();
})->with(slotCategoryDataset());

test('the mod search returns the affix tier ladders a base can roll', function () {
    // A body armour rolls "+# to maximum Life" as a prefix, with many tiers.
    $results = getJson(route('planner.mods', ['base' => 'Metadata/Items/Armours/BodyArmours/FourBodyStr1', 'q' => 'life']))
        ->assertOk()
        ->assertJsonStructure(['results' => [['group', 'type', 'label', 'tiers' => [['id', 'tier', 'level', 'stats', 'rolls']]]]])
        ->json('results');

    $life = collect($results)->firstWhere('label', '+# to maximum Life');

    expect($life)->not->toBeNull()
        ->and($life['type'])->toBe('prefix')
        ->and(count($life['tiers']))->toBeGreaterThan(1)
        // Tiers are weakest-first: tier 1 comes before the rest.
        ->and($life['tiers'][0]['tier'])->toBe(1);
});

test('the mod search filters to what the base can roll', function () {
    // A wand cannot roll body-armour-only mods; its list differs from a chest's.
    $wandLabels = collect(getJson(route('planner.mods', ['base' => 'Metadata/Items/Weapons/OneHandWeapons/Wands/FourWand1']))->json('results'))->pluck('label');
    $chestLabels = collect(getJson(route('planner.mods', ['base' => 'Metadata/Items/Armours/BodyArmours/FourBodyStr1']))->json('results'))->pluck('label');

    expect($wandLabels)->not->toBeEmpty()
        ->and($chestLabels)->not->toBeEmpty()
        ->and($wandLabels->all())->not->toBe($chestLabels->all());
});

test('the mod search lets in the mods a socketed rune tags the item for, and desecration on a rare without one', function () {
    $search = fn (array $query): Collection => collect(getJson(route('planner.mods', ['base' => 'Metadata/Items/Armours/BodyArmours/FourBodyStr1', ...$query]))->assertOk()->json('results'))
        ->flatMap(fn (array $group): array => $group['tiers']);
    $desecrated = fn (Collection $tiers): bool => $tiers->contains('desecrated', true);
    $desecratedId = $search(['rarity' => 'rare'])->firstWhere('desecrated', true)['id'];

    // Medved's Tending gives a body armour the soul tag the Soul Influence mods roll on.
    expect($search([])->pluck('id'))->not->toContain('SoulInfluenceIncreasedLifeAndMana')
        ->and($search(['runes' => 'Metadata/Items/SoulCores/RuneWarpingSoulInfluence'])->pluck('id'))->toContain('SoulInfluenceIncreasedLifeAndMana')
        ->and($desecrated($search(['rarity' => 'rare'])))->toBeTrue()
        ->and($desecrated($search(['rarity' => 'magic'])))->toBeFalse()
        ->and($desecrated($search(['rarity' => 'rare', 'mods' => $desecratedId])))->toBeFalse()
        // A usual mod a desecration revealed: its id does not tell, its mark does.
        ->and($desecrated($search(['rarity' => 'rare', 'desecrated' => 1])))->toBeFalse()
        ->and($desecrated($search(['rarity' => 'rare', 'mods' => $desecratedId, 'corrupted' => 1])))->toBeTrue();
});

test('the mod resolve endpoint returns a stored mod tier line', function () {
    $mods = postJson(route('planner.mods.resolve'), ['ids' => ['FireResist1', 'NotAModId']])
        ->assertOk()
        ->json('mods');

    expect($mods)->toHaveKey('FireResist1')
        ->and($mods)->not->toHaveKey('NotAModId')
        ->and($mods['FireResist1']['type'])->toBe('suffix')
        // Each roll carries its GGPK stat id - the key the tooltip groups on to sum
        // same-stat mods into one line, as the game does.
        ->and($mods['FireResist1']['rolls'])->toBe([['stat' => 'base_fire_damage_resistance_%', 'min' => 6, 'max' => 10]]);
});

test('the reference search matches gems by word prefixes', function () {
    $results = getJson(route('planner.references', ['q' => 'ice nov', 'type' => 'gem']))
        ->assertOk()
        ->json('results');

    expect(collect($results)->pluck('name'))->toContain('Ice Nova');
});

test('an out-of-range type is rejected', function () {
    getJson(route('planner.references', ['q' => 'x', 'type' => 'weapon']))
        ->assertInvalid(['type']);
});

test('the item type returns both bases and uniques of a slot category', function () {
    $types = collect(getJson(route('planner.references', [
        'q' => 'r',
        'type' => 'item',
        'categories' => 'Body Armour',
    ]))->assertOk()->json('results'))->pluck('type')->unique();

    // Both craftable bases and uniques come back - never gems or runes.
    expect($types->contains('base'))->toBeTrue()
        ->and($types->contains('unique'))->toBeTrue()
        ->and($types->diff(['base', 'unique'])->all())->toBe([]);
});

test('resolve turns tokens into live reference data keyed by type:id', function () {
    $response = postJson(route('planner.references.resolve'), [
        'refs' => [
            ['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemIceNova'],
            ['type' => 'unique', 'id' => 'Bramblejack'],
            ['type' => 'gem', 'id' => 'DoesNotExist'],
        ],
    ])->assertOk();

    $references = $response->json('references');

    expect($references)->toHaveKey('gem:Metadata/Items/Gems/SkillGemIceNova')
        ->and($references)->toHaveKey('unique:Bramblejack')
        ->and($references)->not->toHaveKey('gem:DoesNotExist')
        ->and($references['gem:Metadata/Items/Gems/SkillGemIceNova']['name'])->toBe('Ice Nova')
        ->and($references['unique:Bramblejack']['flavour'])->not->toBeNull();
});

test('the reference search returns matching notable passives with their stats', function () {
    $results = getJson(route('planner.references', ['q' => 'gathering winds', 'type' => 'notable']))
        ->assertOk()
        ->json('results');

    $notable = collect($results)->firstWhere('name', 'Gathering Winds');

    expect($notable)->not->toBeNull()
        ->and($notable['type'])->toBe('notable')
        ->and($notable['category'])->toBeIn(['Notable Passive', 'Ascendancy Notable'])
        // The granted stat lines are carried as the tooltip body.
        ->and($notable['tooltip'])->toContain('Tailwind')
        // The keyword links ride beside the plain text, for the tooltip-core tooltip.
        ->and($notable['tooltip'])->not->toContain('[')
        ->and($notable['node']['statsMarkup'] ?? [])->toContain('Gain [Tailwind] on Skill use')
        // No single-file PNG - the art is a crop rect into the tree sprite atlas.
        ->and($notable['icon'])->toBeNull()
        ->and($notable['sprite'])->toMatchArray(['w' => 128, 'h' => 128])
        ->and($notable['sprite']['sheetW'])->toBeGreaterThan(0)
        ->and($notable['sprite']['url'])->toContain('skills.webp');
});

test('the reference search returns keystones as big notable nodes', function () {
    $results = collect(getJson(route('planner.references', ['q' => 'scarred faith', 'type' => 'notable']))
        ->assertOk()
        ->json('results'));

    $keystone = $results->firstWhere('name', 'Scarred Faith');

    expect($keystone)->not->toBeNull()
        ->and($keystone['type'])->toBe('notable')
        ->and($keystone['category'])->toBe('Keystone')
        ->and($keystone['node']['flavourText'] ?? null)->toBe('Hope is a mistake. Pain is the only truth.')
        ->and($keystone['node']['isKeystone'] ?? null)->toBeTrue()
        // Keystone art is cropped from the tree sprite atlas, same as a notable.
        ->and($keystone['icon'])->toBeNull()
        ->and($keystone['sprite'])->not->toBeNull()
        ->and($keystone['sprite']['url'])->toContain('skills.webp');
});

test('a notable reference carries the items that anoint it', function () {
    $notable = collect(getJson(route('planner.references', ['q' => 'fast acting toxins', 'type' => 'notable']))
        ->assertOk()
        ->json('results'))->firstWhere('name', 'Fast Acting Toxins');

    expect($notable['node']['recipe'] ?? null)->toBe(['Paranoia', 'Greed', 'Isolation']);
});

test('the default search also covers notable passives', function () {
    $types = collect(getJson(route('planner.references', ['q' => 'toxins']))->json('results'))
        ->pluck('type')
        ->unique();

    expect($types->contains('notable'))->toBeTrue();
});

test('resolve turns a notable token into its live stats', function () {
    $references = postJson(route('planner.references.resolve'), [
        'refs' => [['type' => 'notable', 'id' => 'Gathering Winds']],
    ])->assertOk()->json('references');

    expect($references)->toHaveKey('notable:Gathering Winds')
        ->and($references['notable:Gathering Winds']['tooltip'])->toContain('Tailwind');
});

test('a notable a class shows in place of another is found, with its icon and the place of the one it replaces', function (string $name, int $replaced, string $category) {
    $found = collect(getJson(route('planner.references', ['q' => $name, 'type' => 'notable']))
        ->assertOk()
        ->json('results'))->firstWhere('name', $name);

    $resolved = postJson(route('planner.references.resolve'), [
        'refs' => [['type' => 'notable', 'id' => $name]],
    ])->assertOk()->json("references.notable:{$name}");

    expect($found)->not->toBeNull()
        ->and($found['skill'])->toBe($replaced)
        ->and($found['sprite'])->not->toBeNull()
        ->and($found['category'])->toBe($category)
        ->and($resolved)->toBe($found);
})->with([
    'class' => ['Raw Destruction', 51184, 'Notable Passive'],
    'ascendancy' => ['Steward of Kulemak', 2516, 'Ascendancy Notable'],
]);

test('a replacement does not take the name of a notable with its own node', function () {
    // Node 53849 replaces another for the Huntress and is an "Eagle Eye" as well.
    $notable = postJson(route('planner.references.resolve'), [
        'refs' => [['type' => 'notable', 'id' => 'Eagle Eye']],
    ])->assertOk()->json('references.notable:Eagle Eye');

    expect($notable['skill'])->toBe(19104);
});

test('resolve rejects an unknown reference type', function () {
    postJson(route('planner.references.resolve'), [
        'refs' => [['type' => 'item', 'id' => 'x']],
    ])->assertInvalid(['refs.0.type']);
});
