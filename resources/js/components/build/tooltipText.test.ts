import { expect, test } from 'vitest';
import type { GemScalingLevel } from '@/lib/planReferences';
import {
    gemDisplayOrder,
    gemEffectRows,
    gemLevelSpan,
    gemMultiplierLine,
    gemQualityLines,
    gemStatLines,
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
                attackDamage: null,
            },
        ],
    };
}

/** A skill shown at one level (a support, or data without ranges). */
function oneLevel(level: Partial<GemScalingLevel>) {
    return { levels: [{ ...gemLevel(1, 4), ...level }], qualityStats: [] };
}

test("lists the extractor's ranged stat lines and extra stat sets", function () {
    const scaling = {
        levels: [gemLevel(1, 6)],
        qualityStats: [],
        range: {
            from: 1,
            to: 20,
            stats: ['Deals (6-131) Cold Damage'],
            additionalStatSets: [
                {
                    label: 'Collision',
                    stats: ['Deals (12-262) Cold Damage'],
                    attackDamage: { from: 70, to: 254 },
                },
            ],
        },
    };

    expect(gemStatLines(scaling)).toEqual({
        stats: ['Deals (6-131) Cold Damage'],
        sets: [
            {
                label: 'Collision',
                lines: ['Deals (12-262) Cold Damage'],
                attackDamage: [70, 254],
            },
        ],
    });
    expect(gemLevelSpan(scaling)).toEqual([1, 20]);
});

test('a skill without a range lists its lowest level as it is', function () {
    expect(gemStatLines(oneLevel({}))).toEqual({
        stats: ['Deals 4 Cold Damage'],
        sets: [
            {
                label: 'Cold-Infused',
                lines: ['Deals 8 Cold Damage'],
                attackDamage: null,
            },
        ],
    });
    expect(gemLevelSpan(oneLevel({}))).toBeNull();
    expect(gemStatLines(null)).toEqual({ stats: [], sets: [] });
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

test("writes the header rows from the extractor's range", function () {
    const scaling = {
        levels: [gemLevel(1, 6)],
        qualityStats: [],
        range: {
            from: 1,
            to: 20,
            stats: [],
            costs: [
                { resource: 'Mana', from: 7, to: 73, text: '(7-73) Mana' },
                {
                    resource: 'ManaPerMinute',
                    from: 6,
                    to: 61.33,
                    text: '(6-61.33) Mana per second',
                },
            ],
            cooldown: { from: 5, to: 5 },
            storedUses: { from: 3, to: 3 },
            reservation: { from: null, to: null },
            attackSpeed: { from: null, to: null },
            attackTime: { from: 0.6, to: 0.6 },
            attackDamage: { from: 30, to: 94 },
            spellCritChance: { from: 0, to: 0 },
            attackCritChance: { from: 5, to: 5 },
        },
    };

    expect(gemEffectRows(scaling, { attack: true, support: false })).toEqual([
        { label: 'Cost:', value: '(7-73) Mana, (6-61.33) Mana per second' },
        { label: 'Cooldown Time:', value: '5.00 sec (3 uses)' },
        { label: 'Attack Time:', value: '0.60 sec' },
        { label: 'Attack Damage:', value: '(30—94)% of base' },
        { label: 'Critical Hit Chance:', value: '5.00%' },
    ]);
});

test('a skill shown at one level writes that level, cast time for a non-attack', function () {
    const scaling = oneLevel({
        castTime: 0.6,
        spellCritChance: 9,
        cooldown: 5,
        storedUses: 1,
        costs: [{ resource: 'Mana', amount: 8, text: '8 Mana' }],
    });

    expect(gemEffectRows(scaling, { attack: false, support: false })).toEqual([
        { label: 'Cost:', value: '8 Mana' },
        { label: 'Cooldown Time:', value: '5.00 sec' },
        { label: 'Cast Time:', value: '0.60 sec' },
        { label: 'Critical Hit Chance:', value: '9.00%' },
    ]);
});

test("lists a support's multiplier and its reservation as additional", function () {
    const scaling = oneLevel({
        costMultiplier: 140,
        reservationMultiplier: 140,
        reservation: 10,
    });

    expect(gemEffectRows(scaling, { attack: false, support: true })).toEqual([
        { label: 'Cost & Reservation Multiplier:', value: '140%' },
        { label: 'Additional Reservation:', value: '10 Spirit' },
    ]);
});

/** A gem level with only its multipliers set. */
function costLevel(
    costMultiplier: number | null = null,
    reservationMultiplier: number | null = null,
) {
    return { ...gemLevel(1, 1), costMultiplier, reservationMultiplier };
}

test('labels a support multiplier the way Path of Building does', function () {
    expect(gemMultiplierLine(costLevel(140, 140))).toEqual({
        label: 'Cost & Reservation Multiplier:',
        value: 140,
    });
    expect(gemMultiplierLine(costLevel(120))).toEqual({
        label: 'Cost Multiplier:',
        value: 120,
    });
    expect(gemMultiplierLine(costLevel(null, 130))).toEqual({
        label: 'Reservation Multiplier:',
        value: 130,
    });
    expect(gemMultiplierLine(costLevel())).toBeNull();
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

test('writes one number when both ends agree, a range otherwise', function () {
    expect(rangeText([55, 55])).toBe('55');
    expect(rangeText([0.6, 0.6], (value) => value.toFixed(2))).toBe('0.60');
    expect(rangeText([30, 94])).toBe('(30—94)');
});

test('lists the quality lines of the level the tooltip shows', function () {
    const level = (qualityRange: string[]) => ({
        ...gemLevel(1, 1),
        qualityStats: [],
        qualityRange,
    });
    const ranged = {
        levels: [level(['Gains a Stage every 1.25 seconds'])],
        qualityStats: [],
        qualityRange: ['Gains a Stage every 0.73 seconds'],
        range: { from: 1, to: 20, stats: [] },
    };

    // A level range shows the natural max level's lines, one level its own.
    expect(gemQualityLines(ranged)).toEqual([
        'Gains a Stage every 0.73 seconds',
    ]);
    expect(
        gemQualityLines({
            levels: [level(['Marked target takes (0-1)% increased damage'])],
            qualityStats: [],
            qualityRange: [],
        }),
    ).toEqual(['Marked target takes (0-1)% increased damage']);
});

test("older data without per-level quality lines lists the gem's own", function () {
    expect(
        gemQualityLines({
            levels: [gemLevel(1, 1)],
            qualityStats: [{ text: 'Chains +2 times', min: 2, max: 2 }],
        }),
    ).toEqual(['Chains +2 times']);
});
