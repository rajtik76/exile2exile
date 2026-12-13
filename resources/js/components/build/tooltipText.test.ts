import { expect, test } from 'vitest';
import {
    displayedLevels,
    gemCostLine,
    gemDisplayOrder,
    gemEffectRows,
    gemMultiplierLine,
    gemQualityLines,
    gemStatLines,
    minMax,
    rangeText,
    rarityFrame,
    rarityTone,
    splitNumberedText,
} from './tooltipText';

test('maps a rarity to its accent and header banner, defaulting to normal/white', function () {
    expect(rarityTone('unique').text).toBe('#ef6916');
    expect(rarityTone('MAGIC').text).toBe('#8888ff');
    expect(rarityTone('anything else').text).toBe('#f7f7f3');

    expect(rarityFrame('magic')).toBe('magic');
    expect(rarityFrame('rare')).toBe('rare');
    expect(rarityFrame('UNIQUE')).toBe('unique');
    expect(rarityFrame('normal')).toBe('white');
});

test('minMax spans the present values and skips nulls', function () {
    expect(minMax([3, null, 9])).toEqual([3, 9]);
    expect(minMax([5, 5])).toEqual([5, 5]);
    expect(minMax([null, null])).toBeNull();
});

test('splits a line into text, number and range segments', function () {
    expect(splitNumberedText('Deals (1—20) to 13 Damage, +5% more')).toEqual([
        { kind: 'text', text: 'Deals ' },
        { kind: 'range', low: '1', high: '20' },
        { kind: 'text', text: ' to ' },
        { kind: 'number', text: '13' },
        { kind: 'text', text: ' Damage, ' },
        { kind: 'number', text: '+5' },
        { kind: 'text', text: '% more' },
    ]);
});

test('a line with no numbers stays one text segment', function () {
    expect(splitNumberedText('Cannot be Frozen')).toEqual([
        { kind: 'text', text: 'Cannot be Frozen' },
    ]);
});

/** A gem level whose stats and one extra stat set carry the given values. */
function gemLevel(level: number, value: number) {
    return {
        level,
        cost: null,
        castTime: null,
        cooldown: null,
        reservation: null,
        spellCritChance: null,
        attackCritChance: null,
        stats: [{ text: `Deals ${value} Cold Damage`, min: value, max: value }],
        additionalStatSets: [
            {
                label: 'Cold-Infused',
                stats: [
                    {
                        text: `Deals ${value * 2} Cold Damage`,
                        min: value * 2,
                        max: value * 2,
                    },
                ],
            },
        ],
    };
}

test('shows the gem levels up to its max level, level 1 alone without one', function () {
    const levels = [1, 20, 21, 40].map((level) => gemLevel(level, level));

    expect(displayedLevels(levels, 20).map((l) => l.level)).toEqual([1, 20]);
    expect(displayedLevels(levels, null).map((l) => l.level)).toEqual([1]);
});

test("lists the extractor's ranged stat lines and extra stat sets", function () {
    const scaling = {
        name: 'Ice Nova',
        levels: [gemLevel(1, 6), gemLevel(20, 131)],
        qualityStats: [],
        range: {
            from: 1,
            to: 20,
            stats: ['Deals (6-131) Cold Damage'],
            additionalStatSets: [
                {
                    label: 'Cold-Infused',
                    stats: ['Deals (12-262) Cold Damage'],
                },
            ],
        },
    };

    expect(gemStatLines(scaling, scaling.levels[0])).toEqual({
        stats: ['Deals (6-131) Cold Damage'],
        sets: [
            {
                label: 'Cold-Infused',
                lines: ['Deals (12-262) Cold Damage'],
                attackDamage: null,
            },
        ],
    });
});

test('a gem without a range lists its lowest level as it is', function () {
    const scaling = {
        name: 'Support',
        levels: [gemLevel(1, 4)],
        qualityStats: [],
    };

    expect(gemStatLines(scaling, scaling.levels[0])).toEqual({
        stats: ['Deals 4 Cold Damage'],
        sets: [
            {
                label: 'Cold-Infused',
                lines: ['Deals 8 Cold Damage'],
                attackDamage: null,
            },
        ],
    });
    expect(gemStatLines(null, null)).toEqual({ stats: [], sets: [] });
});

test("splits the extractor's hyphen ranges, negative ones included", function () {
    expect(splitNumberedText('Deals (6-131) to (8-196) Cold Damage')).toEqual([
        { kind: 'text', text: 'Deals ' },
        { kind: 'range', low: '6', high: '131' },
        { kind: 'text', text: ' to ' },
        { kind: 'range', low: '8', high: '196' },
        { kind: 'text', text: ' Cold Damage' },
    ]);
    expect(splitNumberedText('(-49--35)% reduced Cost')).toEqual([
        { kind: 'range', low: '-49', high: '-35' },
        { kind: 'text', text: '% reduced Cost' },
    ]);
});

/** A gem level with only its cost and multiplier fields set. */
function costLevel(
    costs: { resource: string; amount: number; text: string }[],
    costMultiplier: number | null = null,
    reservationMultiplier: number | null = null,
) {
    return {
        ...gemLevel(1, 1),
        costs,
        costMultiplier,
        reservationMultiplier,
    };
}

test('writes each cost resource in the game words, ranged where it changes', function () {
    const first = costLevel([
        { resource: 'Mana', amount: 7, text: '7 Mana' },
        { resource: 'ManaPerMinute', amount: 6, text: '6 Mana per second' },
    ]);
    const last = costLevel([
        { resource: 'Mana', amount: 73, text: '73 Mana' },
        {
            resource: 'ManaPerMinute',
            amount: 61.33,
            text: '61.33 Mana per second',
        },
    ]);

    expect(gemCostLine(first, last)).toBe(
        '(7-73) Mana, (6-61.33) Mana per second',
    );
    expect(gemCostLine(last, last)).toBe('73 Mana, 61.33 Mana per second');
    expect(
        gemCostLine(
            costLevel([
                { resource: 'LifePercent', amount: 5, text: '5% Life' },
            ]),
            costLevel([
                { resource: 'LifePercent', amount: 8, text: '8% Life' },
            ]),
        ),
    ).toBe('(5-8)% Life');
    expect(gemCostLine(null, costLevel([]))).toBeNull();
});

test('labels a support multiplier the way Path of Building does', function () {
    expect(gemMultiplierLine(costLevel([], 140, 140))).toEqual({
        label: 'Cost & Reservation Multiplier:',
        value: 140,
    });
    expect(gemMultiplierLine(costLevel([], 120))).toEqual({
        label: 'Cost Multiplier:',
        value: 120,
    });
    expect(gemMultiplierLine(costLevel([], null, 130))).toEqual({
        label: 'Reservation Multiplier:',
        value: 130,
    });
    expect(gemMultiplierLine(costLevel([]))).toBeNull();
});

test('lists the quality range, or the quality 20 lines in older data', function () {
    const qualityStats = [{ text: 'Chains +2 times', min: 2, max: 2 }];

    expect(
        gemQualityLines({
            levels: [],
            qualityStats,
            qualityRange: ['Chains +(0-2) times'],
        }),
    ).toEqual(['Chains +(0-2) times']);
    expect(gemQualityLines({ levels: [], qualityStats })).toEqual([
        'Chains +2 times',
    ]);
    expect(gemQualityLines(null)).toEqual([]);
});

test("pairs a stat set's attack damage by label across the displayed levels", function () {
    const level = (n: number, damage: number) => ({
        ...gemLevel(n, n),
        additionalStatSets: [
            { label: 'Collision', stats: [], attackDamage: damage },
        ],
    });

    expect(
        gemStatLines(
            { levels: [], qualityStats: [] },
            level(1, 70),
            level(20, 254),
        ).sets,
    ).toEqual([{ label: 'Collision', lines: [], attackDamage: [70, 254] }]);
});

test("lists a gem's skills in the game's order, its own first without one", function () {
    const granted = {
        id: 'Wave',
        name: 'Arcane Wave',
        description: null,
        support: false,
        weaponRequirement: null,
        levels: [],
        qualityStats: [],
    };

    expect(
        gemDisplayOrder({
            name: 'Blitz',
            levels: [],
            qualityStats: [],
            grantedSkills: [granted],
            displayOrder: [1, 0],
        }),
    ).toEqual([1, 0]);
    expect(
        gemDisplayOrder({
            name: 'Parry',
            levels: [],
            qualityStats: [],
            grantedSkills: [granted],
        }),
    ).toEqual([0, 1]);
    expect(gemDisplayOrder(null)).toEqual([0]);
});

test('writes one number when both ends agree, a range otherwise', function () {
    expect(rangeText([55, 55])).toBe('55');
    expect(rangeText([0.6, 0.6], (value) => value.toFixed(2))).toBe('0.60');
    expect(rangeText([30, 94])).toBe('(30—94)');
});

test("lists an attack's speed, time and damage instead of its cast time", function () {
    const level = (damage: number) => ({
        ...gemLevel(1, 1),
        castTime: 0.6,
        attackTime: 0.6,
        attackDamage: damage,
        attackCritChance: 5,
        costs: [],
    });

    expect(
        gemEffectRows(level(30), level(94), { attack: true, support: false }),
    ).toEqual([
        { label: 'Attack Time:', value: '0.60 sec' },
        { label: 'Attack Damage:', value: '(30—94)% of base' },
        { label: 'Critical Hit Chance:', value: '5.00%' },
    ]);
    expect(
        gemEffectRows(level(30), level(30), { attack: false, support: false }),
    ).toEqual([
        { label: 'Cast Time:', value: '0.60 sec' },
        { label: 'Critical Hit Chance:', value: '5.00%' },
    ]);
});

test("lists a support's multiplier and its reservation as additional", function () {
    const level = {
        ...costLevel([], 140, 140),
        reservation: 10,
    };

    expect(
        gemEffectRows(level, level, { attack: false, support: true }),
    ).toEqual([
        { label: 'Cost & Reservation Multiplier:', value: '140%' },
        { label: 'Additional Reservation:', value: '10 Spirit' },
    ]);
});

test('adds the stored uses to a cooldown when the skill keeps more than one', function () {
    const level = (uses: number) => ({
        ...gemLevel(1, 1),
        castTime: null,
        cooldown: 5,
        storedUses: uses,
    });

    expect(
        gemEffectRows(level(3), level(3), { attack: false, support: false }),
    ).toContainEqual({ label: 'Cooldown Time:', value: '5.00 sec (3 uses)' });
    expect(
        gemEffectRows(level(1), level(1), { attack: false, support: false }),
    ).toContainEqual({ label: 'Cooldown Time:', value: '5.00 sec' });
});
