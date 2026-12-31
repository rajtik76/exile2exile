<?php

declare(strict_types=1);
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use Illuminate\Testing\TestResponse;

/**
 * An item copied from the game, read into the planner's shape against the REAL extracted
 * data: the unique's mods by its definition (Path of Building's, synced), an affix item's
 * by the catalogue. Whether the item fits the game's rules is the editor's check
 * (poe2-toolkit's assembleItem).
 */
function pasteItem(string $text, string $slot): TestResponse
{
    return test()->postJson(route('planner.items.paste'), ['text' => $text, 'slot' => $slot]);
}

it('reads a magic item copied from the game: its base out of its name, its affixes', function () {
    $response = pasteItem(implode("\n", [
        'Item Class: Helmets',
        'Rarity: Magic',
        'Hale Gold Circlet of the Thunder',
        '--------',
        'Energy Shield: 30',
        '--------',
        'Item Level: 50',
        '--------',
        '+15 to maximum Life',
        '+20% to Lightning Resistance',
        '--------',
        'Corrupted',
    ]), 'helmet')->assertOk();

    expect($response->json('item.base'))->toBe(['type' => 'base', 'id' => 'Metadata/Items/Armours/Helmets/FourHelmetInt6'])
        ->and($response->json('item.rarity'))->toBe('magic')
        ->and($response->json('item.itemLevel'))->toBe(50)
        ->and($response->json('item.corrupted'))->toBeTrue()
        ->and(array_column($response->json('item.stats'), 'values'))->toBe([[15], [20]])
        ->and(array_keys($response->json('mods')))->toHaveCount(2)
        ->and($response->json('dropped'))->toBe([]);
});

it('reads the advanced copy (Ctrl+Alt+C): its mod headers and ranges left out', function () {
    $response = pasteItem(implode("\n", [
        'Item Class: Helmets',
        'Rarity: Magic',
        'Hale Gold Circlet',
        '--------',
        'Item Level: 50',
        '--------',
        '{ Prefix Modifier "Hale" (Tier: 1) — Life }',
        '+15(10-19) to maximum Life',
    ]), 'helmet')->assertOk();

    expect(array_column($response->json('item.stats'), 'values'))->toBe([[15]]);
});

it('refuses text that is no item copied from the game', function () {
    pasteItem('just some words', 'helmet')->assertUnprocessable()->assertJsonValidationErrors('text');
});

it('reads which base of its name an item is on off its implicit', function () {
    $response = pasteItem(implode("\n", [
        'Item Class: Rings',
        'Rarity: Rare',
        'Gale Coil',
        'Two-Stone Ring',
        '--------',
        'Item Level: 80',
        '--------',
        '+12% to Fire and Lightning Resistances (implicit)',
        '--------',
        '+40 to maximum Life',
    ]), 'ring1')->assertOk();

    expect($response->json('item.base.id'))->toBe('Metadata/Items/Rings/FourRing13b')
        ->and(array_column($response->json('references')['base:Metadata/Items/Rings/FourRing13b']['variants'], 'label', 'id'))->toBe([
            'Metadata/Items/Rings/FourRing13a' => '+(12-16)% to Fire and Cold Resistances',
            'Metadata/Items/Rings/FourRing13b' => '+(12-16)% to Fire and Lightning Resistances',
            'Metadata/Items/Rings/FourRing13c' => '+(12-16)% to Cold and Lightning Resistances',
        ]);
});

it('puts a unique on the base of its name that grants its skill', function () {
    $definition = app(IconResolver::class)->uniqueDefinition('Palm of the Dreamer');

    if ($definition === null) {
        $this->markTestSkipped('No synced Path of Building definitions.');
    }

    expect($definition['base'])->toBe('Metadata/Items/Weapons/OneHandWeapons/Sceptres/FourSceptreUnique1')
        ->and(array_column($definition['implicits'] ?? [], 'text'))->not->toContain('Grants Skill: Level (1-20) Impurity');
});

it('takes a mace of item level 47 with an abyss mod of level 65', function () {
    $stats = [
        ['modId' => 'ReducedLocalAttributeRequirements3', 'values' => [25]],
        ['modId' => 'WeaponElementalDamage2', 'values' => [45]],
        ['modId' => 'LifeGainPerTargetLocal2', 'values' => [3]],
        ['modId' => 'StunDamageIncrease1', 'values' => [22]],
        ['modId' => 'AbyssMod1HMaceAmanamuPrefixDamageAgainstFullyArmourBrokenEnemies', 'values' => [44]],
    ];
    $icons = app(IconResolver::class);
    $catalogue = app(ModCatalogue::class);
    $base = 'Metadata/Items/Weapons/OneHandWeapons/OneHandMaces/FourOneHandMace9';

    expect($catalogue->modErrors('rare', $stats, $icons->itemModDomain($base), $icons->itemTags($base), $icons->itemClass($base), implicitRolls: $icons->itemImplicitRolls($base), itemLevel: 47))->toBe([])
        ->and($catalogue->resolve('AbyssMod1HMaceAmanamuPrefixDamageAgainstFullyArmourBrokenEnemies'))->toMatchArray(['level' => 65, 'spawnLevel' => 1])
        ->and($catalogue->resolve('EvasionGrantsDeflection1'))->toMatchArray(['level' => 1, 'spawnLevel' => 30]);
});

it('offers a ring the mod the Altered Collarbone alone puts on, a magic ring none', function () {
    $ids = fn (string $rarity) => collect(test()->getJson(route('planner.mods', ['base' => 'Metadata/Items/Rings/FourRing1', 'rarity' => $rarity, 'q' => 'puppet master']))->assertOk()->json('results'))
        ->flatMap(fn (array $group): array => array_column($group['tiers'], 'id'));

    expect($ids('rare'))->toContain('GenesisTreeRingMinionPuppetMaster')
        ->and($ids('magic'))->not->toContain('GenesisTreeRingMinionPuppetMaster');
});

it('reads what was put on an item copied from the game', function () {
    $response = pasteItem(implode("\n", [
        'Item Class: Amulets',
        'Rarity: Rare',
        'Dusk Heart',
        'Gold Amulet',
        '--------',
        'Quality (Mana Modifiers): +20% (augmented)',
        '--------',
        'Item Level: 70',
        '--------',
        'Allocates Heavy Frost (enchant)',
        '--------',
        '15% increased Rarity of Items found (implicit)',
        '--------',
        '+15 to Strength',
        '--------',
        'Mirrored',
    ]), 'amulet')->assertOk();

    expect($response->json('item.qualityType'))->toBe('JewelleryQualityMana')
        ->and($response->json('item.props.quality'))->toBe(20)
        ->and($response->json('item.mirrored'))->toBeTrue()
        ->and($response->json('item.enchants.0.id'))->toBe('GrantedPassive')
        ->and(collect($response->json('references'))->firstWhere('type', 'passive')['name'])->toBe('Heavy Frost');
});

it('keeps an enchantment the data lacks as text, told apart from a line it could not read', function () {
    $response = pasteItem(implode("\n", [
        'Item Class: Amulets',
        'Rarity: Rare',
        'Dusk Heart',
        'Gold Amulet',
        '--------',
        'Item Level: 70',
        '--------',
        'Some future wording (enchant)',
        '--------',
        '+15 to Strength',
    ]), 'amulet')->assertOk();

    expect($response->json('enchantLines'))->toBe(['Some future wording'])
        ->and(collect($response->json('item.stats'))->where('modId', null)->pluck('text')->all())->toBe(['Some future wording']);
});

it('reads where each mod of an advanced copy comes from off its header', function () {
    $response = pasteItem(implode("\n", [
        'Item Class: Amulets',
        'Rarity: Rare',
        'Vengeance Rosary',
        'Lunar Amulet',
        '--------',
        'Quality (Attribute Modifiers): +20% (augmented)',
        '--------',
        'Requires: Level 48',
        '--------',
        'Item Level: 70',
        '--------',
        '{ Implicit Modifier — Energy Shield }',
        '+22(20-30) to maximum Energy Shield',
        '--------',
        '{ Prefix Modifier "Gentian" (Tier: 6) — Mana }',
        '+98(90-104) to maximum Mana',
        '{ Prefix Modifier "Occultist\'s" (Tier: 2) — Damage, Caster }',
        '25(35-41)% increased Spell Damage',
        '{ Prefix Modifier "Collector\'s" (Tier: 2) }',
        '14(12-15)% increased Rarity of Items found',
        '{ Suffix Modifier "of the Prism" (Tier: 5) — Elemental, Fire, Cold, Lightning, Resistance }',
        '+7(6-8)% to all Elemental Resistances',
        '{ Suffix Modifier "of the Prodigy" (Tier: 6) — Attribute — 20% Increased }',
        '+15(13-16) to Intelligence',
        '{ Suffix Modifier "of the Brute" (Tier: 8) — Attribute — 20% Increased }',
        '+8(5-8) to Strength',
        '(Attributes are Strength, Dexterity,',
        'and Intelligence)',
        '--------',
        '{ Corruption Enhancement — Mana }',
        '+24(20-25) to maximum Mana',
        '--------',
        'Corrupted',
    ]), 'amulet')->assertOk();

    expect($response->json('item.implicits.0.values'))->toBe([22])
        ->and($response->json('item.qualityType'))->toBe('JewelleryQualityAttribute')
        ->and(collect($response->json('item.stats'))->mapWithKeys(fn (array $stat): array => [$stat['text'] => $stat['type']])->all())->toEqual([
            '+98 to maximum Mana' => 'prefix',
            '25% increased Spell Damage' => 'prefix',
            '14% increased Rarity of Items found' => 'prefix',
            '+7% to all Elemental Resistances' => 'suffix',
            '+15 to Intelligence' => 'suffix',
            '+8 to Strength' => 'suffix',
        ])
        ->and($response->json('enchantLines'))->toBe(['+24 to maximum Mana'])
        ->and($response->json('dropped'))->toBe([]);
});

it('raises a line of an advanced copy past every tier by the tags of its header', function () {
    $stats = pasteItem(implode("\n", [
        'Item Class: Amulets', 'Rarity: Rare', 'Vengeance Rosary', 'Lunar Amulet',
        '--------', 'Quality (Attribute Modifiers): +20% (augmented)',
        '--------', 'Item Level: 70',
        '--------',
        '{ Prefix Modifier "Gentian" (Tier: 6) — Mana }',
        '+400(90-104) to maximum Mana',
        '{ Suffix Modifier "of the Brute" (Tier: 8) — Attribute — 20% Increased }',
        '+100(5-8) to Strength',
        '--------', 'Sanctified',
    ]), 'amulet')->assertOk()->json('item.stats');

    expect(array_column($stats, 'text'))->toEqualCanonicalizing(['+400 to maximum Mana', '+120 to Strength']);
});

it('raises a line of an advanced copy by a tag the game does not word in its header', function (array $item, string $text) {
    $stats = pasteItem(implode("\n", [...$item, '--------', 'Sanctified']), 'amulet')->assertOk()->json('item.stats');

    expect(array_column($stats, 'text'))->toContain($text);
})->with([
    'defences by a Catalyst' => [[
        'Item Class: Amulets', 'Rarity: Rare', 'Vengeance Rosary', 'Lunar Amulet',
        '--------', 'Quality (Defence Modifiers): +20% (augmented)', '--------', 'Item Level: 80', '--------',
        '{ Prefix Modifier "Incandescent" (Tier: 1) — Energy Shield — 20% Increased }', '+500(80-89) to maximum Energy Shield',
    ], '+600 to maximum Energy Shield'],
    'an attribute behind two spaces' => [[
        'Item Class: Amulets', 'Rarity: Rare', 'Vengeance Rosary', 'Lunar Amulet',
        '--------', 'Quality (Attribute Modifiers): +20% (augmented)', '--------', 'Item Level: 80', '--------',
        '{ Suffix Modifier "of the Brute" (Tier: 8) — Attribute  — 20% Increased }', '+100(5-8) to Strength',
    ], '+120 to Strength'],
]);

it('reads an implicit of an advanced copy as rolled, not as its Catalyst raised it', function () {
    $implicits = pasteItem(implode("\n", [
        'Item Class: Amulets', 'Rarity: Rare', 'Vengeance Rosary', 'Amber Amulet',
        '--------', 'Quality (Attribute Modifiers): +20% (augmented)',
        '--------', 'Item Level: 70',
        '--------', '{ Implicit Modifier — Attribute — 20% Increased }', '+15(10-15) to Strength',
        '--------', '{ Prefix Modifier "Gentian" (Tier: 6) — Mana }', '+98(90-104) to maximum Mana',
    ]), 'amulet')->assertOk()->json('item.implicits');

    expect($implicits[0]['values'])->toBe([15]);
});

it('reads the marks of a modifier off its header and off its line', function () {
    $paste = fn (string ...$mods): array => pasteItem(implode("\n", ['Item Class: Helmets', 'Rarity: Rare', 'Dread Crown', 'Gold Circlet', '--------', 'Item Level: 80', '--------', ...$mods]), 'helmet')->assertOk()->json('item.stats');

    $advanced = $paste('{ Fractured Prefix Modifier "Hale" (Tier: 1) — Life }', '+15(10-19) to maximum Life', '{ Suffix Modifier "of the Thunder" (Tier: 1) }', '+20(16-20)% to Lightning Resistance');
    $plain = $paste('+15 to maximum Life (fractured)', '+20% to Lightning Resistance (desecrated)');

    expect(array_column($advanced, 'fractured'))->toBe([true])
        ->and($advanced[0]['fractured'] ?? false)->toBeTrue()
        ->and($plain[0]['fractured'] ?? false)->toBeTrue()
        ->and($plain[1]['desecrated'] ?? false)->toBeTrue();
});

it('reads the modifier behind a line Path of Building has as text, and keeps one it does not know', function () {
    $response = pasteItem(implode("\n", [
        'Item Class: Boots',
        'Rarity: Unique',
        'Thunderstep',
        'Studded Boots',
        '--------',
        'Item Level: 80',
        '--------',
        '20% increased Movement Speed',
        '+12 to Dexterity',
        '+7 to Nonsense',
    ]), 'boots')->assertOk();

    expect(array_column($response->json('item.stats'), 'text'))->toBe(['+7 to Nonsense'])
        ->and(array_column($response->json('item.uniqueMods'), 'values', 'id'))->toHaveKey('UniqueDexterity50', [12])
        ->and($response->json('uniqueLines'))->toBe([]);
});

it('takes the base whose requirements the item shows, of several that share a name', function () {
    $paste = fn (string $requires): TestResponse => pasteItem(implode("\n", [
        'Item Class: Boots',
        'Rarity: Rare',
        'Gale Stride',
        'Studded Boots',
        '--------',
        "Requires: {$requires}",
        '--------',
        'Item Level: 80',
        '--------',
        '+40 to maximum Life',
    ]), 'boots')->assertOk()->assertJsonPath('dropped', []);

    $ids = array_map(fn (string $requires): string => $paste($requires)->json('item.base.id'), ['Level 65, 72 Dex', 'Level 33, 39 Dex']);
    $icons = app(IconResolver::class);

    expect(array_map(fn (string $id): int => $icons->itemRequirements($id)['dex'], $ids))->toBe([72, 39]);
});

it('takes an item its text does not tell the base of, and says so', function () {
    pasteItem(implode("\n", ['Item Class: Boots', 'Rarity: Rare', 'Gale Stride', 'Studded Boots', '--------', 'Item Level: 80', '--------', '+40 to maximum Life']), 'boots')
        ->assertOk()
        ->assertJsonPath('dropped', [])
        ->assertJsonPath('unsureBase', 'Studded Boots');
});
