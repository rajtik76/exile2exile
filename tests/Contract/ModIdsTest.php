<?php

declare(strict_types=1);

use App\Support\Planner\PlanSchema;

/**
 * Every line of an item the game has a mod of goes by that mod's id, in a plan saved before
 * that too.
 */

/** An item of a plan of version 8, as the current one has it. */
function upgradedItem(array $item): array
{
    $data = PlanSchema::blank();
    $data['sections'] = [PlanSchema::SINGLE_KEY => ['items' => ['slots' => ['ring1' => $item + ['rarity' => 'unique', 'stats' => [], 'uniqueMods' => [], 'picks' => []]]]]];

    return current(PlanSchema::normalize($data, 8)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']);
}

/** A line of text as a plan of version 8 has it. */
function textStat(string $text): array
{
    return ['modId' => null, 'text' => $text, 'name' => null, 'type' => null, 'family' => null, 'tier' => null, 'rolls' => null, 'values' => []];
}

it('gives a unique\'s options the mods they pick', function (string $unique, array $picks, array $mods, array $upgraded) {
    $item = upgradedItem(['base' => ['type' => 'unique', 'id' => $unique], 'picks' => $picks]);

    expect(array_column($item['uniqueMods'], 'values', 'id'))->toBe($mods)
        ->and($item['picks'])->toEqual($upgraded);
})->with([
    'Mageblood' => ['Mageblood', ['variant' => '14', 'alt1' => '1', 'alt2' => '1', 'alt3' => '7'], [
        'UniqueMagesLegacy01' => [14], 'UniqueMagesLegacy02' => [1], 'UniqueMagesLegacy03' => [1], 'UniqueMagesLegacy04' => [7],
    ], ['variant' => '14', 'alt1' => '1', 'alt2' => '1', 'alt3' => '7']],
    'Prism of Belief, its levels a roll now' => ['Prism of Belief', ['skill' => 'Blink', 'level' => '2'], ['UniqueJewelSpecificSkillLevelBonus1' => [3, 2]], ['skill' => '3']],
    'Flesh Crucible' => ['Flesh Crucible', ['keystone' => 'Giant\'s Blood'], ['UniqueRandomKeystoneFromTable1' => [2]], ['keystone' => '2']],
    'an option by its id' => ['Flesh Crucible', ['keystone' => '2'], ['UniqueRandomKeystoneFromTable1' => [2]], ['keystone' => '2']],
]);

it('gives the lines of text of a unique the mods it draws', function () {
    $item = upgradedItem(['base' => ['type' => 'unique', 'id' => 'Grip of Kulemak'], 'stats' => array_map(textStat(...), [
        '5% increased Dexterity', 'Gain 12% of Damage as Extra Lightning Damage', '+1 to Maximum Frenzy Charges', 'Wins every fight',
    ])]);

    expect(array_column($item['uniqueMods'], 'values', 'id'))->toEqual([
        'PassageUniqueUlamanHybridDexterityAndGainAsLightning' => [5, 12],
        'PassageUniqueUlamanMaximumFrenzyCharges' => [1],
    ])->and(array_column($item['stats'], 'text'))->toBe(['Wins every fight']);
});

it('gives the line of a runeforged base its implicit', function () {
    $item = upgradedItem(['base' => ['type' => 'unique', 'id' => 'Runeseeker\'s Call'], 'runeforgedBase' => 'Runemastered Runic Fork', 'stats' => [textStat('+300 to maximum Runic Ward')]]);

    expect($item['runeforgedBase'])->toBe('Metadata/Items/Weapons/OneHandWeapons/Wands/FourWandUnique2VerisiumUnique3')
        ->and(array_column($item['uniqueMods'], 'values', 'id'))->toHaveKey('RuneseekersCallVerisiumImplicitMaximumRunicWard', [300])
        ->and($item['stats'])->toBe([]);
});

it('gives a base item\'s lines of text their affixes, one past every tier the mod it is worded as', function () {
    $item = upgradedItem(['base' => ['type' => 'base', 'id' => 'Metadata/Items/Rings/FourRing5'], 'rarity' => 'rare', 'itemLevel' => 82, 'stats' => array_map(textStat(...), [
        '+28% to Cold Resistance', '+18% to Fire and Chaos Resistances', 'Wins every fight',
    ])]);

    expect(array_column($item['stats'], 'modId'))->toBe(['ColdResist5', null, null])
        ->and($item['stats'][1]['wordedAs'])->toBe('AbyssModArmourJewelleryAmanamuSuffixFireChaosResistance')
        ->and($item['stats'][2])->not->toHaveKey('wordedAs');
});

it('gives a line a unique is without its mod, but not where a line of text is that one', function (array $stats, ?array $absent, array $mods) {
    $item = upgradedItem(['base' => ['type' => 'unique', 'id' => 'Thunderstep'], 'absentLines' => ['+(10-15) to Dexterity'], 'stats' => array_map(textStat(...), $stats)]);

    expect($item['absentLines'] ?? null)->toBe($absent)
        ->and(array_column($item['uniqueMods'], 'values', 'id'))->toMatchArray($mods);
})->with([
    'without it' => [[], ['UniqueDexterity50'], []],
    'with another roll of it' => [['+12 to Dexterity'], null, ['UniqueDexterity50' => [12]]],
]);
