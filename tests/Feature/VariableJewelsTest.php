<?php

declare(strict_types=1);

use App\Pob\IconResolver;
use App\Pob\Uniques\UniquePicks;

/**
 * The unique jewels drawn from a whole pool of the game's modifiers: their definitions are
 * built from the data's own pools.
 */
beforeEach(function () {
    fakePobUniquesRoot();

    $mod = fn (string $line, ?string $passives = null): array => array_filter([
        'domain' => 'Atlas', 'generationType' => 'Unique', 'level' => 1, 'stats' => [$line], 'statsMarkup' => [$line], 'rolls' => [], 'radiusPassives' => $passives,
    ]);

    $namesPassive = fn (string ...$stats): array => [
        'domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [], 'statsMarkup' => [],
        'rolls' => array_map(static fn (string $stat): array => $stat === 'radius' ? ['stat' => $stat, 'min' => 1000, 'max' => 1000] : ['stat' => $stat, 'min' => 0, 'max' => 0, 'passive' => true], $stats),
    ];

    fakeGameData([
        'public/tree/current/data.json' => ['nodes' => [
            '1' => ['skill' => 1, 'name' => 'Iron Reflexes', 'isKeystone' => true],
            '2' => ['skill' => 2, 'name' => 'Acrobatics', 'isKeystone' => true],
            '3' => ['skill' => 3, 'name' => 'Beef', 'isNotable' => true, 'recipe' => ['Ire', 'Fear', 'Guilt']],
            '4' => ['skill' => 4, 'name' => 'Raw Power', 'isNotable' => true, 'recipe' => ['Ire', 'Ire', 'Guilt']],
            '5' => ['skill' => 5, 'name' => 'No Oil', 'isNotable' => true],
        ]],
        'resources/poe2/ggpk/gems.json' => [
            'SkillGemSpark' => ['name' => 'Spark', 'type' => 'active', 'origins' => ['uncut']],
            'SupportGemPierce' => ['name' => 'Pierce', 'type' => 'support', 'origins' => ['uncut']],
        ],
        'resources/poe2/ggpk/unique_mods.json' => [
            'UniqueJewelRadiusLife' => $mod('Small Passive Skills in Radius also grant 1% increased maximum Life', 'small'),
            'UniqueJewelRadiusIncreasedLife' => $mod('Small Passive Skills in Radius also grant +8 to maximum Life', 'small'),
            'UniqueJewelRadiusSpirit' => $mod('Notable Passive Skills in Radius also grant +(6-8) to Spirit', 'notable'),
            'UniqueJewelRadiusGrantStats' => $mod('Grants all bonuses'),
            'UniqueVivisectionPriceLife1' => $mod('(10-20)% less maximum Life'),
            'JewelUniqueAllocateDisconnectedPassivesAroundKeystone' => $namesPassive('keystone', 'radius'),
            'UniqueJewelGrantedPassive1' => $namesPassive('notable1'),
            'UniqueJewelGrantedPassive2' => $namesPassive('notable2'),
            'UniqueJewelGrantedPassive3' => $namesPassive('notable3'),
            'UniqueHeartPrefixArmour' => $mod('(1-2)% increased Armour'),
            'UniqueHeartSuffixSpeed' => $mod('(1-2)% increased Movement Speed'),
        ],
    ]);
});

/** The labels of a definition's choices, by choice. */
function choiceLabels(string $unique): array
{
    return array_map(
        fn (array $choice): array => array_column($choice['options'], 'label'),
        array_column(app(IconResolver::class)->uniqueDefinition($unique)['choices'], null, 'id'),
    );
}

test('Against the Darkness offers the bonuses it can roll now, each for its passives', function () {
    $small = 'Small Passive Skills in Radius also grant +8 to maximum Life';
    $notable = 'Notable Passive Skills in Radius also grant +(6-8) to Spirit';

    // The second choice starts on another bonus than the first.
    expect(choiceLabels('Against the Darkness'))->toBe(['bonus1' => [$notable, $small], 'bonus2' => [$small, $notable]])
        ->and(app(IconResolver::class)->uniqueDefinition('Against the Darkness')['radius'])->toBe('Small')
        ->and(app(IconResolver::class)->resolveReference('unique', 'Against the Darkness')['uniqueMods']['UniqueJewelRadiusSpirit']['stats'])->toBe([$notable]);
});

test('a keystone jewel offers the keystones a jewel can give', function () {
    expect(choiceLabels('From Nothing'))->toBe(['keystone' => ['Iron Reflexes']])
        ->and(choiceLabels('Flesh Crucible'))->toBe(['keystone' => ['Iron Reflexes'], 'price' => ['(10-20)% less maximum Life']])
        ->and(app(IconResolver::class)->uniqueDefinition('Flesh Crucible')['explicits'][0])->toBe(['text' => 'Iron Reflexes', 'when' => ['keystone' => ['Iron Reflexes']]]);
});

test('From Nothing brings the mod of its keystone, named by the passive\'s id', function () {
    $reference = app(IconResolver::class)->resolveReference('unique', 'From Nothing');

    expect($reference['definition']['explicits'])->toBe([[
        'id' => 'JewelUniqueAllocateDisconnectedPassivesAroundKeystone',
        'rolls' => [[1, 1], [1000, 1000]],
        'shown' => "Passives in Radius of Iron Reflexes can be Allocated\nwithout being connected to your tree",
        'when' => ['keystone' => ['1']],
    ]])->and($reference['passives'])->toBe([1 => ['name' => 'Iron Reflexes']]);
});

test('Megalomaniac offers the notables an amulet can be anointed with, the third or none', function () {
    expect(choiceLabels('Megalomaniac'))->toBe([
        'notable1' => ['Beef', 'Raw Power'],
        'notable2' => ['Raw Power', 'Beef'],
        'notable3' => ['None', 'Beef', 'Raw Power'],
    ]);
});

test('Prism of Belief offers one to three levels of a skill, no support', function () {
    expect(choiceLabels('Prism of Belief'))->toBe(['skill' => ['Spark'], 'level' => ['3', '2', '1']])
        ->and(app(IconResolver::class)->uniqueDefinition('Prism of Belief')['explicits'][0]['text'])->toBe('+3 to Level of all Spark Skills');
});

test('Heart of the Well takes four of its modifiers, a fifth or none', function () {
    $choices = choiceLabels('Heart of the Well');

    expect($choices)->toHaveCount(5)
        ->and($choices['modifier4'])->not->toContain('None')
        ->and($choices['modifier5'][0])->toBe('None');
});

test('a jewel goes by the numbers of the game\'s lists, where the data has their names', function () {
    $rolls = static fn (array $stats): array => array_map(static fn (string $stat, array $roll): array => ['stat' => $stat, 'min' => $roll[0], 'max' => $roll[1], 'displayMin' => $roll[0], 'displayMax' => $roll[1]], array_keys($stats), $stats);
    fakeGameData([
        'resources/poe2/ggpk/unique_mods.json' => [
            'UniqueRandomKeystoneFromTable1' => ['stats' => ['(1-2)'], 'rolls' => $rolls(['keystone_index' => [1, 2]])],
            'UniqueVivisectionPriceLife1' => ['stats' => ['(10-20)% less maximum Life'], 'rolls' => []],
            'UniqueJewelSpecificSkillLevelBonus1' => ['stats' => ['+(1-3) to Level of all 0 Skills'], 'rolls' => $rolls(['skill' => [0, 0], 'level' => [1, 3]])],
        ],
        'resources/poe2/ggpk/stat_names.json' => ['keystone_index' => ['1' => 'Iron Reflexes', '2' => 'Blood Magic'], 'skill' => ['7' => 'Spark', '8' => 'Arc', '9' => 'Spark']],
    ]);
    $icons = app(IconResolver::class);

    expect($icons->uniqueDefinition('Flesh Crucible')['explicits'][0])->toBe(['id' => 'UniqueRandomKeystoneFromTable1', 'rolls' => [[2, 2]], 'shown' => 'Blood Magic', 'when' => ['keystone' => ['2']]])
        ->and($icons->uniqueDefinition('Prism of Belief')['explicits'])->toBe([
            ['id' => 'UniqueJewelSpecificSkillLevelBonus1', 'rolls' => [[8, 8], [1, 3]], 'shown' => '+(1-3) to Level of all Arc Skills', 'when' => ['skill' => ['8']]],
            ['id' => 'UniqueJewelSpecificSkillLevelBonus1', 'rolls' => [[7, 7], [1, 3]], 'shown' => '+(1-3) to Level of all Spark Skills', 'when' => ['skill' => ['7']]],
        ])
        ->and(array_column($icons->uniqueDefinition('Prism of Belief')['choices'], 'id'))->toBe(['skill']);
});

test('a jewel whose pool the data lacks has no definition', function () {
    fakeGameData();

    expect(app(IconResolver::class)->uniqueDefinition('Against the Darkness'))->toBeNull()
        ->and(app(IconResolver::class)->uniqueDefinition('Megalomaniac'))->toBeNull();
});

test('a jewel has no modifier of its pool twice, a choice left open counting as its first', function (array $picks, bool $repeats) {
    $definition = app(IconResolver::class)->uniqueDefinition('Megalomaniac');

    expect(UniquePicks::repeats($picks, $definition))->toBe($repeats);
})->with([
    'nothing picked' => [[], false],
    'two notables' => [['notable1' => '4', 'notable2' => '3'], false],
    'the same twice' => [['notable1' => '3', 'notable2' => '3'], true],
    'the other choice\'s first option' => [['notable1' => '4'], true],
]);
