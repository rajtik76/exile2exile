<?php

declare(strict_types=1);

use App\Pob\ModCatalogue;

/**
 * The mod catalogue enforces the game's affix rules against the GGPK mod table
 * (resources/poe2/ggpk/mods.json): per-rarity prefix/suffix counts, one modifier per
 * mutual-exclusion family, values inside the tier's range, and base compatibility.
 *
 * These tests exercise that LOGIC against a small arbitrary catalogue seeded onto the
 * mocked `game-data` disk - no real extract needed. Each fixture mod carries the shape
 * the real GGPK table has (domain, family, spawn weights, tier rolls); the concrete ids
 * and stat lines are invented purely to drive the rules.
 */

/**
 * A tiny hand-built mod catalogue that covers every rule the tests assert:
 * life prefixes sharing one family, three distinct-family resistances, an item mod that
 * only rolls on body armour, and a Flask-domain charm mod.
 *
 * @return list<array<string, mixed>>
 */
function arbitraryMods(): array
{
    $default = [['tag' => 'default', 'weight' => 1000]];

    return [
        // Two tiers of "increased Life": both prefixes, same mutual-exclusion family.
        ['id' => 'IncreasedLife1', 'name' => 'Hale', 'domain' => 'Item', 'group' => 'IncreasedLife', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 5, 'max' => 15]], 'families' => ['IncreasedLife'], 'spawnWeights' => $default],
        ['id' => 'IncreasedLife2', 'name' => 'Healthy', 'domain' => 'Item', 'group' => 'IncreasedLife', 'type' => 'prefix', 'tier' => 2, 'level' => 10, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 15, 'max' => 25]], 'families' => ['IncreasedLife'], 'spawnWeights' => $default],

        // A top tier of the same ladder with no positive weight anywhere: no base takes it.
        ['id' => 'IncreasedLife3', 'name' => 'Overflowing', 'domain' => 'Item', 'group' => 'IncreasedLife', 'type' => 'prefix', 'tier' => 3, 'level' => 50, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 26, 'max' => 35]], 'families' => ['IncreasedLife'], 'spawnWeights' => [['tag' => 'default', 'weight' => 0]]],

        // Three elemental resistances: suffixes, each its own family.
        ['id' => 'FireResist1', 'name' => 'of the Kiln', 'domain' => 'Item', 'group' => 'FireResistance', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['+#% to Fire Resistance'], 'rolls' => [['stat' => 'fire_resist', 'min' => 5, 'max' => 10]], 'families' => ['FireResist'], 'spawnWeights' => $default],
        ['id' => 'ColdResist1', 'name' => 'of the Tundra', 'domain' => 'Item', 'group' => 'ColdResistance', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['+#% to Cold Resistance'], 'rolls' => [['stat' => 'cold_resist', 'min' => 5, 'max' => 10]], 'families' => ['ColdResist'], 'spawnWeights' => $default],
        ['id' => 'LightningResist1', 'name' => 'of the Storm', 'domain' => 'Item', 'group' => 'LightningResistance', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['+#% to Lightning Resistance'], 'rolls' => [['stat' => 'lightning_resist', 'min' => 5, 'max' => 10]], 'families' => ['LightningResist'], 'spawnWeights' => $default],

        // A divided stat: shown as a percent, rolled in permyriad, with its keyword links.
        ['id' => 'LifeLeech1', 'name' => 'of the Leech', 'domain' => 'Item', 'group' => 'LifeLeech', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['Leech (7-8)% of Physical Attack Damage as Life'], 'statsMarkup' => ['[Leech] (7-8)% of Physical Attack Damage as Life'], 'rolls' => [['stat' => 'leech_permyriad', 'min' => 7, 'max' => 8]], 'rawRolls' => [['stat' => 'leech_permyriad', 'min' => 700, 'max' => 800]], 'families' => ['LifeLeech'], 'spawnWeights' => [['tag' => 'gloves', 'weight' => 1000]]],

        // A fourth, distinct-family suffix so a rare can be pushed one over its suffix cap.
        ['id' => 'Strength1', 'name' => 'of the Brute', 'domain' => 'Item', 'group' => 'Strength', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to Strength'], 'rolls' => [['stat' => 'strength', 'min' => 4, 'max' => 8]], 'families' => ['Strength'], 'spawnWeights' => $default],

        // "+# to Spirit": an Item-domain prefix that only spawns on body armour, never a ring.
        ['id' => 'IncreasedSpirit1', 'name' => 'Spirited', 'domain' => 'Item', 'group' => 'Spirit', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to Spirit'], 'rolls' => [['stat' => 'spirit', 'min' => 20, 'max' => 40]], 'families' => ['Spirit'], 'spawnWeights' => [['tag' => 'body_armour', 'weight' => 1000]]],

        // A Flask-domain charm mod: legal on a charm, foreign to any Item-domain base.
        ['id' => 'CharmGainLifeOnUse1', 'name' => 'Life-giving', 'domain' => 'Flask', 'group' => 'CharmLifeOnUse', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['Recover # Life when used'], 'rolls' => [['stat' => 'charm_life', 'min' => 5, 'max' => 20]], 'families' => ['CharmLifeOnUse'], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]]],

        // A "Soul Influence" suffix: its only positive weight is the soul tag, which only
        // a warping rune gives an item (Medved's Tending on a body armour).
        ['id' => 'SoulDualResist1', 'name' => 'of Souls', 'domain' => 'Item', 'group' => 'FireChaosResistance', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['+#% to Fire and Chaos Resistances'], 'rolls' => [['stat' => 'fire_chaos_resist', 'min' => 3, 'max' => 31]], 'families' => ['FireChaosResist'], 'spawnWeights' => [['tag' => 'soul', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],

        // A zero-weight-everywhere tier a source puts on gloves, sharing its group with
        // SoulDualResist1 above.
        ['id' => 'FireChaosResistanceGlovesOnly1', 'name' => 'of Warded Souls', 'domain' => 'Item', 'group' => 'FireChaosResistance', 'type' => 'suffix', 'tier' => 2, 'level' => 1, 'stats' => ['+#% to Fire and Chaos Resistances'], 'rolls' => [['stat' => 'fire_chaos_resist', 'min' => 32, 'max' => 40]], 'families' => ['FireChaosResist'], 'spawnWeights' => [['tag' => 'default', 'weight' => 0]], 'sources' => [['itemClasses' => ['Gloves'], 'source' => 'trade listing']]],

        // The Runeforged gloves pool: zero weight everywhere, a source puts it on gloves
        // that carry the runeforged tag (the tag alone spans every equipment class).
        ['id' => 'HandWrapsIncreasedLife1', 'name' => 'Hale', 'domain' => 'Item', 'group' => 'HandWrapsIncreasedLife', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 10, 'max' => 20]], 'families' => ['HandWrapsIncreasedLife'], 'spawnWeights' => [['tag' => 'default', 'weight' => 0]], 'sources' => [['itemClasses' => ['Gloves'], 'tags' => ['runeforged'], 'source' => 'Path of Building (Runeforged gloves)']]],

        // The Runeforged gloves pool as data from before mod sources has it: a weight on the
        // runeforged tag every equipment class shares, kept to gloves by its itemClasses.
        ['id' => 'HandWrapsLegacyLife1', 'name' => 'Hale', 'domain' => 'Item', 'group' => 'HandWrapsLegacyLife', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 10, 'max' => 20]], 'families' => ['HandWrapsLegacyLife'], 'spawnWeights' => [['tag' => 'runeforged', 'weight' => 1], ['tag' => 'default', 'weight' => 0]], 'itemClasses' => ['Gloves']],

        // An essence-only mod of data extracted before mod sources: its itemClasses list.
        ['id' => 'LegacyEssenceFire1', 'name' => 'of Embers', 'domain' => 'Item', 'group' => 'LegacyEssenceFire', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['Gain #% of Damage as Extra Fire Damage'], 'rolls' => [['stat' => 'extra_fire', 'min' => 25, 'max' => 33]], 'families' => ['LegacyEssenceFire'], 'spawnWeights' => [['tag' => 'default', 'weight' => 0]], 'essence' => true, 'itemClasses' => ['Bow']],

        // A soul mod that zeroes body armour ahead of its soul tag: GGG's first-match
        // weights exclude it there even though the soul tag allows it elsewhere.
        ['id' => 'SoulNotOnBody1', 'name' => 'of Buried Souls', 'domain' => 'Item', 'group' => 'SoulThorns', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['# to Physical Thorns damage'], 'rolls' => [['stat' => 'thorns', 'min' => 1, 'max' => 9]], 'families' => ['SoulThorns'], 'spawnWeights' => [['tag' => 'body_armour', 'weight' => 0], ['tag' => 'soul', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],

        // A desecrated mod as data from before the catalogue kept its domain has it: under
        // Item with the flag, scoped by its ordinary tag weights, it never rolls naturally.
        ['id' => 'BoneSpirit1', 'name' => 'of the Bones', 'domain' => 'Item', 'group' => 'BoneSpirit', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['#% increased Spirit Reservation Efficiency of Skills'], 'rolls' => [['stat' => 'spirit_efficiency', 'min' => 5, 'max' => 10]], 'families' => ['BoneSpirit'], 'spawnWeights' => [['tag' => 'body_armour', 'weight' => 1], ['tag' => 'default', 'weight' => 0]], 'desecrated' => true],

        // A desecrated mod under its own domain (Unveiled), on body armour.
        ['id' => 'BoneLife1', 'name' => 'of the Marrow', 'domain' => 'Unveiled', 'domainId' => 28, 'group' => 'BoneLife', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 30, 'max' => 40]], 'families' => ['BoneLife'], 'spawnWeights' => [['tag' => 'body_armour', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],

        // What a Bloodmark turns into: a domain of its own too, whatever the item's.
        ['id' => 'Blood1', 'name' => 'of Blood', 'domain' => 'Sentinel', 'domainId' => 30, 'group' => 'ImmuneToChill', 'type' => 'suffix', 'tier' => 1, 'level' => 65, 'stats' => ['Immune to Chill'], 'rolls' => [], 'families' => ['ImmuneToChill'], 'spawnWeights' => [['tag' => 'body_armour', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],
        ['id' => 'Blood2', 'name' => 'of Blood', 'domain' => 'Sentinel', 'domainId' => 30, 'group' => 'CannotBeFrozen', 'type' => 'suffix', 'tier' => 1, 'level' => 65, 'stats' => ['Cannot be Frozen'], 'rolls' => [], 'families' => ['CannotBeFrozen'], 'spawnWeights' => [['tag' => 'body_armour', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],

        // A waystone mod: its domain (6) dat-schema leaves unnamed, so it goes by its number.
        ['id' => 'MapMonsterCrit1', 'name' => '', 'domain' => '6', 'domainId' => 6, 'group' => 'MapMonsterCrit', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['Monsters have #% increased Critical Hit Chance'], 'rolls' => [['stat' => 'map_crit', 'min' => 50, 'max' => 70]], 'families' => ['MapMonsterCrit'], 'spawnWeights' => [['tag' => 'default', 'weight' => 1]]],

        // An essence-only mod: every spawn weight is zero (an essence targets item
        // classes directly), so its essence source is its only gate.
        ['id' => 'EssenceExtraCold1', 'name' => 'of Ice', 'domain' => 'Item', 'group' => 'EssenceExtraCold', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['Gain #% of Damage as Extra Cold Damage'], 'rolls' => [['stat' => 'extra_cold', 'min' => 25, 'max' => 33]], 'families' => ['EssenceExtraCold'], 'spawnWeights' => [['tag' => 'default', 'weight' => 0]], 'desecrated' => false, 'sources' => [['itemClasses' => ['Crossbow', 'Two Hand Sword'], 'source' => 'essence']]],

        // A Kalguuran genesis-tree mod: its only positive weight is a genesis tag, and
        // the belt zero ahead of it keeps it off belts (GGG first-match semantics).
        ['id' => 'GenesisSpellDamage1', 'name' => 'Runic', 'domain' => 'Item', 'group' => 'GenesisSpellDamage', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['#% increased Spell Damage'], 'rolls' => [['stat' => 'spell_damage', 'min' => 26, 'max' => 29]], 'families' => ['GenesisSpellDamage'], 'spawnWeights' => [['tag' => 'belt', 'weight' => 0], ['tag' => 'genesis_tree_caster', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],

        // A mod the genesis tree crafts on belts: zero weight everywhere, a source puts it there.
        ['id' => 'GenesisCraftedSplash1', 'name' => 'of Ravaging', 'domain' => 'Item', 'group' => 'GenesisCraftedSplash', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ["Minions' Strikes have Melee Splash"], 'rolls' => [['stat' => 'melee_splash', 'min' => 1, 'max' => 1]], 'families' => ['GenesisCraftedSplash'], 'spawnWeights' => [['tag' => 'default', 'weight' => 0]], 'sources' => [['itemClasses' => ['Belt'], 'source' => 'genesis tree']]],

        // A mod a Liquid Emotion puts on rubies: zero weight everywhere, a source of one base.
        ['id' => 'EmotionPrefixEffect1', 'name' => 'of Delirium', 'domain' => 'Item', 'group' => 'EmotionPrefixEffect', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['#% increased Effect of Prefixes'], 'rolls' => [['stat' => 'prefix_effect', 'min' => 40, 'max' => 60]], 'families' => ['EmotionPrefixEffect'], 'spawnWeights' => [['tag' => 'default', 'weight' => 0]], 'sources' => [['itemClasses' => ['Jewel'], 'bases' => ['Ruby'], 'source' => 'liquid emotion']]],

        // A boss-influence mod (BerserkInfluence-style): its only positive weight is a tag
        // no base carries, which a warping rune gives (Vorana's Carnage on a helmet).
        ['id' => 'InfluenceMaxRage1', 'name' => 'Berserker\'s', 'domain' => 'Item', 'group' => 'InfluenceMaxRage', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to Maximum Rage'], 'rolls' => [['stat' => 'max_rage', 'min' => 10, 'max' => 15]], 'families' => ['InfluenceMaxRage'], 'spawnWeights' => [['tag' => 'berserking', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],
    ];
}

beforeEach(function () {
    fakeGameData(['resources/poe2/ggpk/mods.json' => arbitraryMods()]);
    $this->catalogue = new ModCatalogue;
});

/** A prefix mod ref rolled at its tier minimum (always in range). */
function prefixMod(): array
{
    return ['modId' => 'IncreasedLife1', 'values' => [10]];
}

test('a normal item may carry no modifiers', function () {
    expect($this->catalogue->modErrors('normal', []))->toBe([])
        ->and($this->catalogue->modErrors('normal', [prefixMod()]))
        ->toContain('A normal item cannot carry modifiers.');
});

test('a magic item carries at most one prefix and one suffix', function () {
    // One prefix + one suffix is legal.
    expect($this->catalogue->modErrors('magic', [
        ['modId' => 'IncreasedLife1', 'values' => [10]],
        ['modId' => 'FireResist1', 'values' => [8]],
    ]))->toBe([]);

    // Two prefixes exceed the magic prefix cap of one.
    expect($this->catalogue->modErrors('magic', [
        ['modId' => 'IncreasedLife1', 'values' => [10]],
        ['modId' => 'IncreasedLife2', 'values' => [20]],
    ]))->toContain('This item carries at most 1 prefix modifier.');
});

test('a rare item carries at most three prefixes and three suffixes', function () {
    // Three suffixes are legal.
    expect($this->catalogue->modErrors('rare', [
        ['modId' => 'FireResist1', 'values' => [8]],
        ['modId' => 'ColdResist1', 'values' => [8]],
        ['modId' => 'LightningResist1', 'values' => [8]],
    ]))->toBe([]);

    // A fourth suffix (from a distinct family) exceeds the rare suffix cap of three.
    expect($this->catalogue->modErrors('rare', [
        ['modId' => 'FireResist1', 'values' => [8]],
        ['modId' => 'ColdResist1', 'values' => [8]],
        ['modId' => 'LightningResist1', 'values' => [8]],
        ['modId' => 'Strength1', 'values' => [6]],
    ]))->toContain('This item carries at most 3 suffix modifiers.');
});

test('two modifiers from the same family are rejected', function () {
    // Two different tiers of increased Life share the "IncreasedLife" family.
    expect($this->catalogue->modErrors('rare', [
        ['modId' => 'IncreasedLife1', 'values' => [10]],
        ['modId' => 'IncreasedLife2', 'values' => [20]],
    ]))->toContain('Two modifiers share a mutual-exclusion group.');
});

test('a value outside the tier range is rejected', function () {
    $mod = $this->catalogue->resolve('FireResist1');
    $max = $mod['rolls'][0]['max'];

    expect($this->catalogue->modErrors('rare', [['modId' => 'FireResist1', 'values' => [$max + 1]]]))
        ->toContain("A modifier's value is outside its tier's range.");
});

test('an unknown modifier id is rejected', function () {
    expect($this->catalogue->modErrors('rare', [['modId' => 'NotARealMod', 'values' => []]]))
        ->toContain('A modifier is not a known GGPK affix.');
});

test('a modifier that cannot roll on the base is rejected', function () {
    // "+# to Spirit" rolls on body armour, not on a ring; passing ring tags rejects it.
    $errors = $this->catalogue->modErrors('rare', [['modId' => 'IncreasedSpirit1', 'values' => [31]]], 'Item', ['ring', 'default']);

    expect($errors)->toContain('A modifier cannot roll on this base type.');
});

test('a mod of a foreign domain cannot roll on the base', function () {
    // A Flask-domain charm mod on an Item-domain base: the domain gate rejects it even
    // though its tag gate would pass on a matching flask base.
    $errors = $this->catalogue->modErrors('rare', [['modId' => 'CharmGainLifeOnUse1', 'values' => [10]]], 'Item', ['ring', 'default']);

    expect($errors)->toContain('A modifier cannot roll on this base type.');

    // The same mod on its own Flask domain + a charm's tags is legal.
    expect($this->catalogue->modErrors('rare', [['modId' => 'CharmGainLifeOnUse1', 'values' => [10]]], 'Flask', ['utility_flask', 'default']))
        ->toBe([]);
});

test('an item mod cannot roll on a flask base', function () {
    // IncreasedLife is an Item-domain prefix; a flask base (Flask domain) must not take it.
    $errors = $this->catalogue->modErrors('rare', [['modId' => 'IncreasedLife1', 'values' => [10]]], 'Flask', ['life_flask', 'default']);

    expect($errors)->toContain('A modifier cannot roll on this base type.');
});

test('search returns nothing without a domain, and honours it', function () {
    // No domain (e.g. a unique base) → no offered mods.
    expect($this->catalogue->search(null, ['ring', 'default'], ''))->toBe([]);

    // Item domain + ring tags surfaces item affixes; none of them are Flask-domain charm mods.
    $groups = $this->catalogue->search('Item', ['ring', 'default'], '');
    expect($groups)->not->toBeEmpty();

    // Flask domain + charm tags surfaces charm affixes.
    $charmGroups = $this->catalogue->search('Flask', ['utility_flask', 'default'], 'recover life');
    expect($charmGroups)->not->toBeEmpty();
});

test('a searched tier carries the real GGG affix name, not just the group label', function () {
    // ModPicker.tsx freezes this straight into a manually picked stat's snapshot -
    // without it, BuildFilterBuilder can never see the mod (it reads `name` off the
    // frozen stat, never re-resolving live). Regression for a real bug: `search()`
    // used to omit `name` from a tier entirely.
    $tier = collect($this->catalogue->search('Item', ['ring', 'default'], ''))
        ->flatMap(fn (array $group): array => $group['tiers'])
        ->first();

    expect($tier)->not->toBeNull()
        ->and($tier['name'])->toBeString()
        ->and($tier['name'])->not->toBe('');
});

test('a soul mod goes only on an item a rune gives the soul tag', function () {
    $mod = [['modId' => 'SoulDualResist1', 'values' => [16]]];

    expect($this->catalogue->modErrors('rare', $mod, 'Item', ['body_armour', 'default'], 'Body Armour', ['soul']))->toBe([])
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['body_armour', 'default'], 'Body Armour'))
        ->toContain('A modifier cannot roll on this base type.')
        ->and(collect($this->catalogue->search('Item', ['body_armour', 'default'], '', 60, 'Body Armour'))->firstWhere('group', 'FireChaosResistance'))->toBeNull();
});

test('a sourced tier goes only where its source puts it, not where its ladder sibling rolls', function () {
    // FireChaosResistanceGlovesOnly1 has no positive weight anywhere; its ladder sibling
    // SoulDualResist1 rolls on a ring a rune gives the soul tag.
    expect($this->catalogue->modErrors('rare', [['modId' => 'FireChaosResistanceGlovesOnly1', 'values' => [35]]], 'Item', ['ring', 'default'], 'Ring'))
        ->toContain('A modifier cannot roll on this base type.')
        ->and($this->catalogue->modErrors('rare', [['modId' => 'FireChaosResistanceGlovesOnly1', 'values' => [35]]], 'Item', ['gloves', 'default'], 'Gloves'))
        ->toBe([]);

    $tierIds = collect($this->catalogue->search('Item', ['ring', 'default'], '', 60, 'Ring', augmentTags: ['soul']))
        ->firstWhere('group', 'FireChaosResistance')['tiers'] ?? [];

    expect(collect($tierIds)->pluck('id'))->not->toContain('FireChaosResistanceGlovesOnly1');
});

test('search flags desecrated tiers apart from natural ones', function () {
    $groups = collect($this->catalogue->search('Item', ['body_armour', 'default'], ''));

    expect($groups->firstWhere('group', 'BoneLife')['tiers'][0]['desecrated'])->toBeTrue()
        ->and($groups->firstWhere('group', 'FireResistance')['tiers'][0]['desecrated'])->toBeFalse();
});

test('an item has one Bloodforged mod, where its spawn weights let it', function () {
    $search = fn (string $tag, bool $taken = false) => collect($this->catalogue->search('Item', [$tag, 'default'], '', 60, bloodforgedTaken: $taken))->firstWhere('group', 'ImmuneToChill');
    $errors = fn (array $ids, string $tag = 'body_armour'): array => $this->catalogue->modErrors('rare', array_map(static fn (string $id): array => ['modId' => $id, 'values' => []], $ids), 'Item', [$tag, 'default']);

    expect($search('body_armour')['tiers'][0]['bloodforged'])->toBeTrue()
        ->and($search('ring'))->toBeNull()
        ->and($search('body_armour', taken: true))->toBeNull()
        ->and($errors(['Blood1']))->toBe([])
        ->and($errors(['Blood1'], 'ring'))->toBe(['A modifier cannot roll on this base type.'])
        ->and($errors(['Blood1', 'Blood2']))->toBe(['An item carries at most one Bloodforged modifier.']);
});

test('desecration goes on a rare item only, one mod unless corrupted', function () {
    $search = fn (?string $rarity, bool $taken = false) => collect($this->catalogue->search('Item', ['body_armour', 'default'], '', 60, 'Body Armour', $rarity, desecratedTaken: $taken))
        ->firstWhere('group', 'BoneLife');
    $two = [['modId' => 'BoneLife1', 'values' => [35]], ['modId' => 'BoneSpirit1', 'values' => [7]]];

    expect($search('rare'))->not->toBeNull()
        ->and($search('magic'))->toBeNull()
        ->and($search('rare', taken: true))->toBeNull()
        ->and($this->catalogue->hasDesecrated(['FireResist1', 'BoneLife1']))->toBeTrue()
        ->and($this->catalogue->hasDesecrated(['FireResist1']))->toBeFalse()
        ->and($this->catalogue->modErrors('rare', $two, 'Item', ['body_armour', 'default']))
        ->toContain('Only a corrupted item carries more than one desecrated modifier.')
        ->and($this->catalogue->modErrors('rare', $two, 'Item', ['body_armour', 'default'], corrupted: true))->toBe([])
        ->and($this->catalogue->modErrors('rare', [['modId' => 'BoneLife1', 'values' => [35]]], 'Item', ['body_armour', 'default']))->toBe([])
        ->and($this->catalogue->modErrors('magic', [['modId' => 'BoneLife1', 'values' => [35]]], 'Item', ['body_armour', 'default']))
        ->toContain('A modifier cannot roll on this base type.');
});

test('a zeroed base tag ahead of the soul tag still excludes the mod', function () {
    // GGG's weights are first-match: body armour's zero wins over the later soul weight.
    $errors = $this->catalogue->modErrors('rare', [['modId' => 'SoulNotOnBody1', 'values' => [5]]], 'Item', ['body_armour', 'default'], augmentTags: ['soul']);

    expect($errors)->toContain('A modifier cannot roll on this base type.')
        ->and(collect($this->catalogue->search('Item', ['body_armour', 'default'], '', augmentTags: ['soul']))->firstWhere('group', 'SoulThorns'))->toBeNull()
        // A base the mod does not zero takes it with the soul tag.
        ->and($this->catalogue->modErrors('rare', [['modId' => 'SoulNotOnBody1', 'values' => [5]]], 'Item', ['ring', 'default'], augmentTags: ['soul']))->toBe([]);
});

test('an essence-only mod is gated by item class, leniently without one', function () {
    $mod = [['modId' => 'EssenceExtraCold1', 'values' => [29]]];

    // On a matching class it is legal; on a foreign class it cannot land; with no
    // class known (no base picked, or a caller without class data) the gate is lenient.
    expect($this->catalogue->modErrors('rare', $mod, 'Item', ['weapon', 'default'], 'Crossbow'))->toBe([])
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['ring', 'default'], 'Ring'))
        ->toContain('A modifier cannot roll on this base type.')
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['ring', 'default']))->toBe([]);
});

test('search honours the item class for essence-only mods and flags them', function () {
    $forCrossbow = collect($this->catalogue->search('Item', ['weapon', 'default'], '', 60, 'Crossbow'));
    $forRing = collect($this->catalogue->search('Item', ['ring', 'default'], '', 60, 'Ring'));

    expect($forCrossbow->firstWhere('group', 'EssenceExtraCold')['tiers'][0]['essence'])->toBeTrue()
        ->and($forRing->firstWhere('group', 'EssenceExtraCold'))->toBeNull();
});

test('the Runeforged gloves pool goes on gloves with the runeforged tag only', function () {
    $mod = [['modId' => 'HandWrapsIncreasedLife1', 'values' => [15]]];

    expect($this->catalogue->modErrors('rare', $mod, 'Item', ['gloves', 'runeforged', 'default'], 'Gloves'))->toBe([])
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['gloves', 'default'], 'Gloves'))
        ->toContain('A modifier cannot roll on this base type.')
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['body_armour', 'runeforged', 'default'], 'Body Armour'))
        ->toContain('A modifier cannot roll on this base type.');

    $tier = collect($this->catalogue->search('Item', ['gloves', 'runeforged', 'default'], '', 60, 'Gloves'))
        ->firstWhere('group', 'HandWrapsIncreasedLife')['tiers'][0];

    expect($tier)->toMatchArray(['desecrated' => false, 'essence' => false]);
});

test('an essence-only mod of data from before mod sources is gated by its item classes', function () {
    $mod = [['modId' => 'LegacyEssenceFire1', 'values' => [29]]];

    expect($this->catalogue->modErrors('rare', $mod, 'Item', ['bow', 'default'], 'Bow'))->toBe([])
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['ring', 'default'], 'Ring'))
        ->toContain('A modifier cannot roll on this base type.');
});

test('the Runeforged gloves pool of data from before mod sources stays on gloves', function () {
    $mod = [['modId' => 'HandWrapsLegacyLife1', 'values' => [15]]];

    expect($this->catalogue->modErrors('rare', $mod, 'Item', ['gloves', 'runeforged', 'default'], 'Gloves'))->toBe([])
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['body_armour', 'runeforged', 'default'], 'Body Armour'))
        ->toContain('A modifier cannot roll on this base type.');
});

test('a desecrated-domain mod keeps its tag scoping and its flag', function () {
    // BoneSpirit1 carries an ordinary body_armour weight (it lands there through
    // desecration); a weapon does not take it, and its tiers are flagged desecrated.
    $forBody = collect($this->catalogue->search('Item', ['body_armour', 'default'], ''));
    $forWeapon = collect($this->catalogue->search('Item', ['weapon', 'default'], ''));

    expect($forBody->firstWhere('group', 'BoneSpirit')['tiers'][0]['desecrated'])->toBeTrue()
        ->and($forWeapon->firstWhere('group', 'BoneSpirit'))->toBeNull()
        ->and($this->catalogue->modErrors('rare', [['modId' => 'BoneSpirit1', 'values' => [7]]], 'Item', ['body_armour', 'default']))->toBe([]);
});

test('a tier its weights keep off every base goes on none, even where its ladder rolls', function () {
    // IncreasedLife3 has no positive weight anywhere; its ladder (IncreasedLife1-2)
    // rolls on any Item base here.
    expect($this->catalogue->modErrors('rare', [['modId' => 'IncreasedLife3', 'values' => [30]]], 'Item', ['ring', 'default']))
        ->toContain('A modifier cannot roll on this base type.');

    $ladder = collect($this->catalogue->search('Item', ['ring', 'default'], ''))->firstWhere('group', 'IncreasedLife');

    expect(collect($ladder['tiers'])->pluck('id')->all())->toBe(['IncreasedLife1', 'IncreasedLife2']);
});

test('a genesis-tree mod goes on a base its genesis tag is given to, unless its weights zero it', function () {
    $mod = [['modId' => 'GenesisSpellDamage1', 'values' => [28]]];
    $genesis = 'genesis_tree_caster';

    // ItemCatalog gives jewellery the genesis tags; the belt zero ahead of them still
    // excludes the mod there, and a base without them does not take it.
    expect($this->catalogue->modErrors('rare', $mod, 'Item', ['ring', 'default', $genesis]))->toBe([])
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['belt', 'default', $genesis]))
        ->toContain('A modifier cannot roll on this base type.')
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['helmet', 'default']))
        ->toContain('A modifier cannot roll on this base type.');

    $forRing = collect($this->catalogue->search('Item', ['ring', 'default', $genesis], ''));

    expect($forRing->firstWhere('group', 'GenesisSpellDamage')['tiers'][0]['genesis'])->toBeTrue()
        ->and($forRing->firstWhere('group', 'FireResistance')['tiers'][0]['genesis'])->toBeFalse();
});

test('a mod the genesis tree crafts goes on its class alone, flagged in search', function () {
    $mod = [['modId' => 'GenesisCraftedSplash1', 'values' => [1]]];

    expect($this->catalogue->modErrors('rare', $mod, 'Item', ['belt', 'default'], 'Belt'))->toBe([])
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['ring', 'default'], 'Ring'))
        ->toContain('A modifier cannot roll on this base type.')
        ->and(collect($this->catalogue->search('Item', ['belt', 'default'], '', itemClass: 'Belt'))->firstWhere('group', 'GenesisCraftedSplash')['tiers'][0]['genesis'])
        ->toBeTrue();
});

test('a mod a Liquid Emotion puts on a jewel goes on its bases alone, flagged in search', function () {
    $errors = fn (string $base): array => $this->catalogue->modErrors('rare', [['modId' => 'EmotionPrefixEffect1', 'values' => [50]]], 'Item', ['jewel', 'default'], 'Jewel', base: $base);

    expect($errors('Ruby'))->toBe([])
        ->and($errors('Time-Lost Ruby'))->toContain('A modifier cannot roll on this base type.')
        ->and(collect($this->catalogue->search('Item', ['jewel', 'default'], '', itemClass: 'Jewel', base: 'Ruby'))->firstWhere('group', 'EmotionPrefixEffect')['tiers'][0]['emotion'])
        ->toBeTrue();
});

test('a boss-influence mod goes on an item a rune gives its tag, flagged in search', function () {
    $mod = [['modId' => 'InfluenceMaxRage1', 'values' => [12]]];

    expect($this->catalogue->modErrors('rare', $mod, 'Item', ['helmet', 'default'], 'Helmet', ['berserking']))->toBe([])
        ->and($this->catalogue->modErrors('rare', $mod, 'Item', ['helmet', 'default'], 'Helmet'))
        ->toContain('A modifier cannot roll on this base type.');

    $groups = collect($this->catalogue->search('Item', ['helmet', 'default'], '', augmentTags: ['berserking']));

    expect($groups->firstWhere('group', 'InfluenceMaxRage')['tiers'][0]['influence'])->toBeTrue()
        ->and($groups->firstWhere('group', 'FireResistance')['tiers'][0]['influence'])->toBeFalse()
        ->and(collect($this->catalogue->search('Item', ['helmet', 'default'], ''))->firstWhere('group', 'InfluenceMaxRage'))->toBeNull();
});

test('a mod joins its base by domain number where the data has one, an unnamed domain included', function () {
    // A waystone base's modDomainId 6; mods of data from before the number join by name.
    expect(collect($this->catalogue->search(6, ['map', 'default'], ''))->pluck('group')->all())->toBe(['MapMonsterCrit'])
        ->and(collect($this->catalogue->search('Item', ['ring', 'default'], ''))->pluck('group'))->not->toContain('MapMonsterCrit')
        ->and($this->catalogue->resolve('MapMonsterCrit1'))->toMatchArray(['domainId' => 6]);
});

test('an item takes the prefixes and suffixes its rarity and its mods allow', function () {
    // A Dusk Amulet's implicit: +1 prefix, -1 suffix.
    $dusk = [['stat' => 'local_maximum_prefixes_allowed_+', 'min' => 1, 'max' => 1], ['stat' => 'local_maximum_suffixes_allowed_+', 'min' => -1, 'max' => -1]];
    $prefixes = [
        ['modId' => 'IncreasedLife1', 'values' => [10]],
        ['modId' => 'IncreasedSpirit1', 'values' => [30]],
        ['modId' => 'GenesisSpellDamage1', 'values' => [28]],
        ['modId' => 'InfluenceMaxRage1', 'values' => [12]],
    ];
    $suffixes = [
        ['modId' => 'FireResist1', 'values' => [8]],
        ['modId' => 'ColdResist1', 'values' => [8]],
        ['modId' => 'LightningResist1', 'values' => [8]],
    ];

    expect($this->catalogue->affixLimits('rare', [], $dusk))->toBe(['prefix' => 4, 'suffix' => 2])
        ->and($this->catalogue->affixLimits('magic', [], $dusk))->toBe(['prefix' => 2, 'suffix' => 0])
        ->and($this->catalogue->affixLimits('normal', [], $dusk))->toBe(['prefix' => 0, 'suffix' => 0])
        ->and($this->catalogue->affixLimits('rare', []))->toBe(['prefix' => 3, 'suffix' => 3])
        ->and($this->catalogue->modErrors('rare', $prefixes, implicitRolls: $dusk))->toBe([])
        ->and($this->catalogue->modErrors('magic', array_slice($prefixes, 0, 2), implicitRolls: $dusk))->toBe([])
        ->and($this->catalogue->modErrors('magic', [$suffixes[0]], implicitRolls: $dusk))
        ->toContain('This item carries at most 0 suffix modifiers.')
        ->and($this->catalogue->modErrors('rare', $suffixes, implicitRolls: $dusk))
        ->toContain('This item carries at most 2 suffix modifiers.');
});

test('a rare jewel takes 2 prefixes and 2 suffixes, a corrupted one a mod more of either kind', function () {
    $prefixes = [
        ['modId' => 'IncreasedLife1', 'values' => [10]],
        ['modId' => 'IncreasedSpirit1', 'values' => [30]],
        ['modId' => 'GenesisSpellDamage1', 'values' => [28]],
    ];
    $suffixes = [
        ['modId' => 'FireResist1', 'values' => [8]],
        ['modId' => 'ColdResist1', 'values' => [8]],
        ['modId' => 'LightningResist1', 'values' => [8]],
    ];

    expect($this->catalogue->affixLimits('rare', [], [], 'Jewel'))->toBe(['prefix' => 2, 'suffix' => 2])
        ->and($this->catalogue->affixLimits('magic', [], [], 'Jewel', true))->toBe(['prefix' => 1, 'suffix' => 1])
        ->and($this->catalogue->modErrors('rare', $prefixes, itemClass: 'Jewel'))
        ->toBe(['This item carries at most 2 prefix modifiers.'])
        ->and($this->catalogue->modErrors('rare', [...$prefixes, ...array_slice($suffixes, 0, 2)], itemClass: 'Jewel', corrupted: true))->toBe([])
        ->and($this->catalogue->modErrors('rare', [...$prefixes, ...$suffixes], itemClass: 'Jewel', corrupted: true))
        ->toBe(['This item carries at most 5 modifiers.']);
});

test('resolve carries the keyword-linked lines and raw rolls the item tooltip reads, null for data from before them', function () {
    expect($this->catalogue->resolve('LifeLeech1'))->toMatchArray([
        'statsMarkup' => ['[Leech] (7-8)% of Physical Attack Damage as Life'],
        'rawRolls' => [['stat' => 'leech_permyriad', 'min' => 700, 'max' => 800]],
    ])
        ->and($this->catalogue->resolve('FireResist1'))->toMatchArray([
            'statsMarkup' => ['+#% to Fire Resistance'],
            'rawRolls' => null,
        ]);
});

test('resolve returns a mod tier line and null for the unknown', function () {
    expect($this->catalogue->resolve('NotARealMod'))->toBeNull()
        ->and($this->catalogue->resolve('FireResist1'))
        ->toMatchArray(['id' => 'FireResist1', 'type' => 'suffix']);
});

/** A desecrated ring mod its breach tag alone lets on, and an abyss mod of level 65 that goes on from item level 1. */
function boneCatalogue(?array $bones): ModCatalogue
{
    $mod = ['name' => '', 'domain' => 'Unveiled', 'domainId' => 28, 'type' => 'prefix', 'tier' => 1, 'stats' => ['+# to Test'], 'rolls' => [['stat' => 'test', 'min' => 1, 'max' => 5]]];

    fakeGameData([
        'resources/poe2/ggpk/mods.json' => [
            [...$mod, 'id' => 'BreachMod', 'group' => 'BreachMod', 'level' => 1, 'spawnLevel' => 1, 'families' => ['BreachMod'], 'spawnWeights' => [['tag' => 'breach_desecration', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],
            [...$mod, 'id' => 'AbyssMod', 'group' => 'AbyssMod', 'level' => 65, 'spawnLevel' => 1, 'families' => ['AbyssMod'], 'spawnWeights' => [['tag' => 'ring', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],
            [...$mod, 'id' => 'LowMod', 'group' => 'LowMod', 'level' => 1, 'spawnLevel' => 30, 'families' => ['LowMod'], 'spawnWeights' => [['tag' => 'ring', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]],
        ],
        ...($bones === null ? [] : ['resources/poe2/ggpk/bones.json' => $bones]),
    ]);

    return new ModCatalogue;
}

/** @return array<string, mixed> */
function bone(array $overrides = []): array
{
    return ['id' => 'Bone', 'name' => 'Bone', 'itemClasses' => ['Ring'], 'maxItemLevel' => null, 'minModLevel' => null, 'tag' => null, ...$overrides];
}

test('a desecrated mod goes on where a bone puts it', function (?array $bones, ?int $itemLevel, array $expected) {
    $catalogue = boneCatalogue($bones);
    $fits = array_values(array_filter(
        ['BreachMod', 'AbyssMod', 'LowMod'],
        static fn (string $id): bool => $catalogue->modErrors('rare', [['modId' => $id, 'values' => [3]]], 'Item', ['ring', 'default'], 'Ring', itemLevel: $itemLevel) === [],
    ));

    expect($fits)->toBe($expected);
})->with([
    'data without bones: its own tags and the breach bone\'s' => [null, null, ['BreachMod', 'AbyssMod', 'LowMod']],
    'a bone that gives no tag' => [[bone()], null, ['AbyssMod', 'LowMod']],
    'a bone that gives the breach tag' => [[bone(['tag' => 'breach_desecration'])], null, ['BreachMod', 'AbyssMod', 'LowMod']],
    'a bone of another item class' => [[bone(['itemClasses' => ['Belt']])], null, []],
    'a bone below the item level' => [[bone(['maxItemLevel' => 64])], 65, []],
    'a bone at the item level' => [[bone(['maxItemLevel' => 64])], 64, ['AbyssMod', 'LowMod']],
    'a bone of high mods, by their level and not their spawn level' => [[bone(['minModLevel' => 40])], null, ['AbyssMod']],
]);

test('a mod is presented with the item level it goes on from, its level where the data does not say', function () {
    // Read before boneCatalogue() puts other data on the disk.
    $withoutSpawnLevel = $this->catalogue->resolve('IncreasedLife2');

    expect($withoutSpawnLevel)->toMatchArray(['level' => 10, 'spawnLevel' => 10])
        ->and(boneCatalogue(null)->resolve('AbyssMod'))->toMatchArray(['level' => 65, 'spawnLevel' => 1]);
});

test('a normal item may carry a line kept as text, an anointment', function () {
    expect($this->catalogue->modErrors('normal', [['modId' => null, 'text' => 'Allocates Beef', 'values' => []]]))->toBe([]);
});
