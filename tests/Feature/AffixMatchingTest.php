<?php

declare(strict_types=1);

use App\Pob\ModCatalogue;
use App\Support\Planner\Matching\AffixMatcher;
use App\Support\Planner\Matching\AggregateSplitter;
use App\Support\Planner\Matching\MatchContext;
use App\Support\Planner\Matching\ModLineText;

/**
 * The affix matcher and the aggregate splitter are exercised directly against small
 * arbitrary fixtures (same approach as ModCatalogueTest): the LOGIC under test is the
 * reverse-matching - tier picking, family/cap rules, PoB's alternate renderings and
 * aggregate decomposition - not which real GGPK affixes exist.
 */

/** The prefixes and suffixes a rare item takes. */
const RARE_LIMITS = ['prefix' => 3, 'suffix' => 3];

/** A full stat snapshot as {@see AffixMatcher::match} now returns it. */
function affixSnapshot(string $modId, array $values, string $text, string $name, string $type, string $family, int $tier, array $rolls): array
{
    return [
        'modId' => $modId,
        'text' => $text,
        'name' => $name,
        'type' => $type,
        'family' => $family,
        'tier' => $tier,
        'rolls' => $rolls,
        'values' => $values,
    ];
}

/** A one-stat affix candidate in the matcher's flattened shape. */
function pureCandidate(string $id, string $type, string $template, int $min, int $max, string $family): array
{
    return [
        'id' => $id,
        'type' => $type,
        'statCount' => 1,
        'template' => $template,
        'statTemplates' => [$template],
        'rolls' => [['stat' => 'stat', 'min' => $min, 'max' => $max]],
        'families' => [$family],
        'crafted' => false,
        'ladder' => false,
    ];
}

/** A two-stat hybrid candidate in the matcher's flattened shape. */
function hybridCandidate(string $id, string $type, array $templates, array $rolls, string $family): array
{
    return [
        'id' => $id,
        'type' => $type,
        'statCount' => 2,
        'template' => implode("\n", $templates),
        'statTemplates' => $templates,
        'rolls' => $rolls,
        'families' => [$family],
        'crafted' => true,
        'ladder' => false,
    ];
}

describe('AggregateSplitter', function () {
    it('splits a summed line into two same-wording pures of different families', function () {
        $candidates = [
            pureCandidate('EsTiny', 'prefix', '#% increased Energy Shield', 5, 10, 'EsTiny'),
            pureCandidate('EsNatural', 'prefix', '#% increased Energy Shield', 60, 80, 'EsNatural'),
            pureCandidate('EsCraft', 'prefix', '#% increased Energy Shield', 60, 80, 'EsCraft'),
        ];
        $context = new MatchContext;

        $line = '147% increased Energy Shield';
        $unmatched = new AggregateSplitter()->decompose([$line], [$line], $candidates, RARE_LIMITS, $context);

        expect($unmatched)->toBe([])
            ->and($context->stats)->toBe([
                ['modId' => 'EsNatural', 'values' => [80], 'text' => '80% increased Energy Shield'],
                ['modId' => 'EsCraft', 'values' => [67], 'text' => '67% increased Energy Shield'],
            ])
            ->and($context->counts['prefix'])->toBe(2);
    });

    it('refuses a pure-pair split that would burst the per-type cap', function () {
        $candidates = [
            pureCandidate('EsNatural', 'prefix', '#% increased Energy Shield', 60, 80, 'EsNatural'),
            pureCandidate('EsCraft', 'prefix', '#% increased Energy Shield', 60, 80, 'EsCraft'),
        ];
        $context = new MatchContext;
        $context->counts['prefix'] = 2;

        $line = '147% increased Energy Shield';
        $unmatched = new AggregateSplitter()->decompose([$line], [$line], $candidates, RARE_LIMITS, $context);

        expect($unmatched)->toBe([$line])
            ->and($context->stats)->toBe([]);
    });

    it('refuses a pure-pair split whose family is already claimed on the item', function () {
        $candidates = [
            pureCandidate('EsNatural', 'prefix', '#% increased Energy Shield', 60, 80, 'EsNatural'),
            pureCandidate('EsCraft', 'prefix', '#% increased Energy Shield', 60, 80, 'EsCraft'),
        ];
        $context = new MatchContext;
        $context->families = ['EsCraft'];

        $line = '147% increased Energy Shield';
        $unmatched = new AggregateSplitter()->decompose([$line], [$line], $candidates, RARE_LIMITS, $context);

        expect($unmatched)->toBe([$line]);
    });

    it('splits a summed line into a pure affix plus a hybrid and re-splits the companion line', function () {
        $candidates = [
            pureCandidate('ArmourPure', 'prefix', '#% increased Armour', 40, 64, 'ArmourPure'),
            pureCandidate('LifePure', 'prefix', '+# to maximum Life', 20, 40, 'LifePure'),
            hybridCandidate(
                'ArmourLifeHybrid',
                'prefix',
                ['#% increased Armour', '+# to maximum Life'],
                [['stat' => 'armour', 'min' => 30, 'max' => 44], ['stat' => 'life', 'min' => 10, 'max' => 20]],
                'ArmourLifeHybrid',
            ),
        ];
        $lines = ['94% increased Armour', '+36 to maximum Life'];

        // The companion line first matched alone as LifePure; an unrelated mod the
        // candidate list doesn't know sits alongside it (its family lookup falls back).
        $context = new MatchContext;
        $context->stats = [
            ['modId' => 'LifePure', 'values' => [36], 'text' => '+36 to maximum Life'],
            ['modId' => 'UnknownMod', 'values' => [1], 'text' => 'Unknown line'],
        ];
        $context->counts = ['prefix' => 1, 'suffix' => 1];
        $context->families = ['LifePure'];

        $unmatched = new AggregateSplitter()->decompose(['94% increased Armour'], $lines, $candidates, RARE_LIMITS, $context);

        expect($unmatched)->toBe([])
            ->and($context->stats)->toBe([
                ['modId' => 'UnknownMod', 'values' => [1], 'text' => 'Unknown line'],
                ['modId' => 'ArmourLifeHybrid', 'values' => [30, 10], 'text' => "30% increased Armour\n+10 to maximum Life"],
                ['modId' => 'ArmourPure', 'values' => [64], 'text' => '64% increased Armour'],
                ['modId' => 'LifePure', 'values' => [26], 'text' => '+26 to maximum Life'],
            ])
            ->and($context->counts)->toBe(['prefix' => 3, 'suffix' => 1]);
    });

    it('refuses a hybrid split whose family is already claimed, even at the companion-only bound', function () {
        // The companion roll reaches past the companion line's own total, so the split
        // walk crosses the exact-total point (hybrid part alone) and the negative
        // remainder beyond it - and still fails on the family clash every time.
        $candidates = [
            pureCandidate('ArmourPure', 'prefix', '#% increased Armour', 40, 64, 'ArmourPure'),
            pureCandidate('LifePure', 'prefix', '+# to maximum Life', 20, 40, 'LifePure'),
            hybridCandidate(
                'ArmourLifeHybrid',
                'prefix',
                ['#% increased Armour', '+# to maximum Life'],
                [['stat' => 'armour', 'min' => 30, 'max' => 44], ['stat' => 'life', 'min' => 30, 'max' => 40]],
                'ArmourPure',
            ),
        ];
        $lines = ['94% increased Armour', '+36 to maximum Life'];
        $context = new MatchContext;
        $context->stats = [['modId' => 'LifePure', 'values' => [36], 'text' => '+36 to maximum Life']];
        $context->counts = ['prefix' => 1, 'suffix' => 0];
        $context->families = ['LifePure'];

        $unmatched = new AggregateSplitter()->decompose(['94% increased Armour'], $lines, $candidates, RARE_LIMITS, $context);

        expect($unmatched)->toBe(['94% increased Armour'])
            ->and($context->stats)->toBe([['modId' => 'LifePure', 'values' => [36], 'text' => '+36 to maximum Life']]);
    });

    it('leaves a line without numbers or within the pure ceiling unsplit', function () {
        $candidates = [
            pureCandidate('EsNatural', 'prefix', '#% increased Energy Shield', 60, 80, 'EsNatural'),
        ];
        $context = new MatchContext;

        $lines = ['Cannot be Frozen', '70% increased Energy Shield'];
        $unmatched = new AggregateSplitter()->decompose($lines, $lines, $candidates, RARE_LIMITS, $context);

        expect($unmatched)->toBe($lines)
            ->and($context->stats)->toBe([]);
    });
});

describe('AggregateSplitter on raised lines', function () {
    $affix = static fn (string $id, array $stats, array $rolls, float $scale, string $type = 'prefix'): array => [
        'id' => $id, 'type' => $type, 'statCount' => count($stats), 'template' => implode("\n", $stats), 'statTemplates' => $stats,
        'rolls' => array_map(static fn (array $roll): array => ['stat' => $id, 'min' => $roll[0], 'max' => $roll[1]], $rolls),
        'families' => [$id], 'crafted' => false, 'scale' => $scale,
    ];

    it('raises each part before it adds them', function () use ($affix) {
        $candidates = [$affix('Natural', ['+#% to Cold Resistance'], [[18, 20]], 1.29), $affix('Desecrated', ['+#% to Cold Resistance'], [[21, 23]], 1.29, 'suffix')];
        $context = new MatchContext;

        expect(new AggregateSplitter()->decompose(['+53% to Cold Resistance'], ['+53% to Cold Resistance'], $candidates, RARE_LIMITS, $context))->toBe([])
            ->and(array_column($context->stats, 'values', 'modId'))->toBe(['Natural' => [20], 'Desecrated' => [22]]);
    });

    it('raises a hybrid alone, not the pure mod that shares its wording', function () use ($affix) {
        $candidates = [
            $affix('Physical', ['#% increased Physical Damage'], [[100, 110]], 1.15),
            $affix('Hybrid', ['#% increased Physical Damage', '+# to Accuracy Rating'], [[40, 40], [100, 100]], 1.15),
            $affix('Accuracy', ['+# to Accuracy Rating'], [[200, 320]], 1.0, 'suffix'),
        ];
        // 110 and 40 raised are 126 and 46; the accuracy is 115 raised and 200 as rolled.
        $lines = ['172% increased Physical Damage', '+315 to Accuracy Rating'];
        $context = new MatchContext;
        $context->stats = [['modId' => 'Accuracy', 'values' => [315], 'text' => $lines[1]]];
        $context->counts['suffix'] = 1;
        $context->families = ['Accuracy'];

        expect(new AggregateSplitter()->decompose([$lines[0]], $lines, $candidates, RARE_LIMITS, $context))->toBe([])
            ->and(array_column($context->stats, 'values', 'modId'))->toBe(['Hybrid' => [40, 100], 'Physical' => [110], 'Accuracy' => [200]]);
    });

    it('leaves no line over that a split of another explains whole', function () use ($affix) {
        $candidates = [
            $affix('Physical', ['#% increased Physical Damage'], [[100, 110]], 1.0),
            $affix('Hybrid', ['#% increased Physical Damage', '+# to Accuracy Rating'], [[40, 40], [100, 100]], 1.0),
            $affix('Accuracy', ['+# to Accuracy Rating'], [[200, 250]], 1.0, 'suffix'),
        ];
        $lines = ['150% increased Physical Damage', '+300 to Accuracy Rating'];
        $context = new MatchContext;

        expect(new AggregateSplitter()->decompose($lines, $lines, $candidates, RARE_LIMITS, $context))->toBe([])
            ->and(array_column($context->stats, 'values', 'modId'))->toBe(['Hybrid' => [40, 100], 'Physical' => [110], 'Accuracy' => [200]]);
    });

    it('counts one of two same lines as the part of a hybrid, not both', function () use ($affix) {
        $candidates = [
            $affix('Physical', ['#% increased Physical Damage'], [[100, 110]], 1.0),
            $affix('Hybrid', ['#% increased Physical Damage', '+# to Accuracy Rating'], [[40, 40], [100, 100]], 1.0),
        ];
        $lines = ['150% increased Physical Damage', '+100 to Accuracy Rating', '+100 to Accuracy Rating'];
        $context = new MatchContext;

        expect(new AggregateSplitter()->decompose($lines, $lines, $candidates, RARE_LIMITS, $context))->toBe(['+100 to Accuracy Rating'])
            ->and(array_column($context->stats, 'values', 'modId'))->toBe(['Hybrid' => [40, 100], 'Physical' => [110]]);
    });

    it('splits a sum below the best tier that no single roll shows as', function () use ($affix) {
        $candidates = [$affix('Natural', ['+#% to Cold Resistance'], [[16, 17]], 1.29), $affix('Best', ['+#% to Cold Resistance'], [[41, 45]], 1.29), $affix('Desecrated', ['+#% to Cold Resistance'], [[18, 19]], 1.29, 'suffix')];
        $context = new MatchContext;

        expect(new AggregateSplitter()->decompose(['+44% to Cold Resistance'], ['+44% to Cold Resistance'], $candidates, RARE_LIMITS, $context))->toBe([])
            ->and(array_column($context->stats, 'values', 'modId'))->toBe(['Natural' => [17], 'Desecrated' => [18]]);
    });

    it('returns every line it cannot split as shown', function () use ($affix) {
        $lines = ['+53% to Cold Resistance', '+68% to Cold Resistance'];

        expect(new AggregateSplitter()->decompose($lines, $lines, [$affix('Natural', ['+#% to Cold Resistance'], [[18, 20]], 1.29)], RARE_LIMITS, new MatchContext))->toBe($lines);
    });
});

describe('AffixMatcher', function () {
    beforeEach(function () {
        $default = [['tag' => 'default', 'weight' => 1000]];

        fakeGameData([
            'resources/poe2/ggpk/mods.json' => [
                // Two tiers of one suffix sharing a family: a legal item carries only one.
                ['id' => 'FireResist1', 'name' => 'of the Kiln', 'domain' => 'Item', 'group' => 'FireResistance', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['+#% to Fire Resistance'], 'rolls' => [['stat' => 'fire_resist', 'min' => 5, 'max' => 10]], 'families' => ['FireResist'], 'spawnWeights' => $default],
                ['id' => 'FireResist2', 'name' => 'of the Furnace', 'domain' => 'Item', 'group' => 'FireResistance', 'type' => 'suffix', 'tier' => 2, 'level' => 10, 'stats' => ['+#% to Fire Resistance'], 'rolls' => [['stat' => 'fire_resist', 'min' => 11, 'max' => 20]], 'families' => ['FireResist'], 'spawnWeights' => $default],

                // A negative roll rendered positive under inverted ("reduced") wording.
                ['id' => 'ReducedCharges1', 'name' => 'Sparing', 'domain' => 'Item', 'group' => 'ChargesUsed', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['#% reduced Charges used'], 'rolls' => [['stat' => 'charges_used', 'min' => -60, 'max' => -40]], 'families' => ['ChargesUsed'], 'spawnWeights' => $default],

                // A per-minute roll PoB renders per second.
                ['id' => 'ChargeGain1', 'name' => 'Replenishing', 'domain' => 'Item', 'group' => 'ChargeGain', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['# Charges gained per Second'], 'rolls' => [['stat' => 'charge_recovery_every_minute', 'min' => 120, 'max' => 180]], 'families' => ['ChargeGain'], 'spawnWeights' => $default],

                // A constant hidden roll that renders no number at all.
                ['id' => 'InstantRecovery1', 'name' => 'of Bursting', 'domain' => 'Item', 'group' => 'InstantRecovery', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['Instant Recovery'], 'rolls' => [['stat' => 'instant_recovery', 'min' => 100, 'max' => 100]], 'families' => ['InstantRecovery'], 'spawnWeights' => $default],
            ],
        ]);

        $this->matcher = new AffixMatcher(new ModCatalogue);
    });

    it('drops every line when the base offers no domain, tags or mod budget', function () {
        $lines = ['+8% to Fire Resistance'];

        expect($this->matcher->match($lines, null, ['default'], null, RARE_LIMITS))
            ->toBe(['stats' => [], 'dropped' => $lines, 'wordedAs' => []])
            ->and($this->matcher->match($lines, 'Item', [], null, RARE_LIMITS))
            ->toBe(['stats' => [], 'dropped' => $lines, 'wordedAs' => []])
            ->and($this->matcher->match($lines, 'Item', ['default'], null, ['prefix' => 0, 'suffix' => 0]))
            ->toBe(['stats' => [], 'dropped' => $lines, 'wordedAs' => []]);
    });

    it('takes as many prefixes and suffixes as the item takes, each on its own', function () {
        $lines = ['+8% to Fire Resistance', '45% reduced Charges used'];

        // No suffix slot left (a Dusk Amulet's -1 suffix on a magic one): the prefix is still placed.
        $result = $this->matcher->match($lines, 'Item', ['default'], null, ['prefix' => 1, 'suffix' => 0]);

        expect(array_column($result['stats'], 'modId'))->toBe(['ReducedCharges1'])
            ->and($result['dropped'])->toBe(['+8% to Fire Resistance']);
    });

    it('reads the roll of a line whose wording has a number of its own', function () {
        $stats = ['(26-30)% chance to gain Onslaught for 4 seconds on Hit'];

        expect(ModLineText::rolledNumbers('28% chance to gain Onslaught for 4 seconds on Hit', $stats, 1))->toBe([28])
            // Two rolls, one of them fixed: both numbers are rolls.
            ->and(ModLineText::rolledNumbers('28% chance to gain Onslaught for 4 seconds on Hit', $stats, 2))->toBe([28, 4])
            ->and(ModLineText::rolledNumbers('Adds 5 to 12 Damage', ['Adds (4-6) to (10-13) Damage'], 1))->toBe([5, 12]);
    });

    it('drops a second line of an already-claimed mutual-exclusion family', function () {
        $result = $this->matcher->match(
            ['+8% to Fire Resistance', '+15% to Fire Resistance'],
            'Item', ['default'], null, RARE_LIMITS,
        );

        expect($result['stats'])->toBe([
            affixSnapshot('FireResist1', [8], '+8% to Fire Resistance', 'of the Kiln', 'suffix', 'FireResist', 1, [['stat' => 'fire_resist', 'min' => 5, 'max' => 10]]),
        ])
            ->and($result['dropped'])->toBe(['+15% to Fire Resistance']);
    });

    it('keeps the second of two same lines where a split takes the first for its hybrid', function () {
        $prefix = static fn (string $id, string $family, int $level, array $stats, array $rolls): array => [
            'id' => $id, 'name' => $id, 'domain' => 'Item', 'group' => $family, 'type' => 'prefix', 'tier' => 1, 'level' => $level, 'stats' => $stats,
            'rolls' => array_map(static fn (array $roll, string $stat): array => ['stat' => $stat, 'min' => $roll[0], 'max' => $roll[1]], $rolls, $stats),
            'families' => [$family], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]],
        ];
        fakeGameData(['resources/poe2/ggpk/mods.json' => [
            $prefix('Life', 'Life', 1, ['+# to maximum Life'], [[20, 40]]),
            $prefix('ArmourLow', 'Armour', 1, ['#% increased Armour'], [[20, 40]]),
            $prefix('ArmourHigh', 'Armour', 80, ['#% increased Armour'], [[60, 70]]),
            $prefix('ArmourLife', 'ArmourLife', 1, ['#% increased Armour', '+# to maximum Life'], [[25, 25], [36, 36]]),
        ]]);

        // Only a tier above the item's level has the armour, so it is split, after the first
        // life line is placed and the second is left over by its family.
        $result = new AffixMatcher(new ModCatalogue)->match(
            ['+36 to maximum Life', '+36 to maximum Life', '65% increased Armour'],
            'Item', ['default'], null, RARE_LIMITS, itemLevel: 50,
        );

        expect(array_column($result['stats'], 'values', 'modId'))->toBe(['ArmourLife' => [25, 36], 'ArmourLow' => [40], 'Life' => [36]])
            ->and($result['dropped'])->toBe([]);
    });

    it('finds a hybrid whose lines are apart, where its first line alone fits another affix', function () {
        $affix = static fn (string $id, string $type, array $stats, array $rolls): array => [
            'id' => $id, 'name' => $id, 'domain' => 'Item', 'group' => $id, 'type' => $type, 'tier' => 1, 'level' => 1, 'stats' => $stats,
            'rolls' => array_map(static fn (array $roll, string $stat): array => ['stat' => $stat, 'min' => $roll[0], 'max' => $roll[1]], $rolls, $stats),
            'families' => [$id], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]],
        ];
        fakeGameData(['resources/poe2/ggpk/mods.json' => [
            $affix('Armour', 'prefix', ['#% increased Armour'], [[20, 40]]),
            $affix('ArmourStun', 'prefix', ['#% increased Armour', '+# to Stun Threshold'], [[27, 32], [41, 63]]),
            $affix('Cold', 'suffix', ['+#% to Cold Resistance'], [[20, 30]]),
        ]]);

        $result = new AffixMatcher(new ModCatalogue)->match(
            ['32% increased Armour', '+25% to Cold Resistance', '+58 to Stun Threshold'],
            'Item', ['default'], null, RARE_LIMITS,
        );

        expect(array_column($result['stats'], 'values', 'modId'))->toEqual(['ArmourStun' => [32, 58], 'Cold' => [25]])
            ->and($result['dropped'])->toBe([]);
    });

    it('leaves a value over every tier to the item as text, not lowered to the top one', function () {
        $line = '+25% to Fire Resistance';

        expect($this->matcher->match([$line], 'Item', ['default'], null, RARE_LIMITS))
            ->toBe(['stats' => [], 'dropped' => [$line], 'wordedAs' => [$line => 'FireResist2']]);
    });

    it("accepts PoB's alternate renderings: inverted, per-second and hidden-roll lines", function () {
        $result = $this->matcher->match(
            ['45% reduced Charges used', '2.5 Charges gained per Second', 'Instant Recovery'],
            'Item', ['default'], null, RARE_LIMITS,
        );

        expect($result['dropped'])->toBe([])
            ->and($result['stats'])->toBe([
                affixSnapshot('ReducedCharges1', [-45], '45% reduced Charges used', 'Sparing', 'prefix', 'ChargesUsed', 1, [['stat' => 'charges_used', 'min' => -60, 'max' => -40]]),
                affixSnapshot('ChargeGain1', [150], '2.5 Charges gained per Second', 'Replenishing', 'prefix', 'ChargeGain', 1, [['stat' => 'charge_recovery_every_minute', 'min' => 120, 'max' => 180]]),
                affixSnapshot('InstantRecovery1', [100], 'Instant Recovery', 'of Bursting', 'suffix', 'InstantRecovery', 1, [['stat' => 'instant_recovery', 'min' => 100, 'max' => 100]]),
            ]);
    });
});
