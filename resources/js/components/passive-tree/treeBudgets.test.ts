import type { TreeData } from '@poe2-toolkit/tree-core';
import { expect, test } from 'vitest';
import {
    exceededCap,
    grantedPassivePoints,
    hexColor,
    pointUsage,
} from './treeBudgets';
import type { PointUsage } from './treeBudgets';

const LIMITS = { basic: 5, weaponSet: 2 };
const noneOutside = () => false;

const usage = (basic: number, s1 = 0, s2 = 0, s3 = 0): PointUsage => ({
    basic,
    sets: { 1: s1, 2: s2, 3: s3 },
});

test('counts basic nodes plus the most used weapon set, skipping nodes outside the budget', function () {
    // Node 4 is outside the main budget (ascendancy or free). A node tagged for a
    // set is paid once for every set, so only the most used set (I, two nodes)
    // costs basic points, as in PoB's EstimatePlayerProgress.
    const used = pointUsage(
        [1, 2, 3, 4, 5, 6, 7],
        { 2: 1, 3: 1, 5: 2, 7: 3 },
        (id) => id === 4,
    );

    expect(used).toEqual(usage(4, 2, 1, 1));
});

test('the most used set is whichever holds the most nodes', function () {
    expect(pointUsage([1, 2, 3, 4], { 2: 1, 3: 3, 4: 3 }, noneOutside)).toEqual(
        usage(3, 1, 0, 2),
    );
});

test('an empty allocation uses nothing', function () {
    expect(pointUsage([], {}, noneOutside)).toEqual(usage(0));
});

test('names the first budget a step would overspend', function () {
    expect(exceededCap(usage(5), usage(6), LIMITS)).toEqual({
        label: 'Passive point',
        limit: 5,
    });
    expect(exceededCap(usage(2, 2), usage(3, 3), LIMITS)).toEqual({
        label: 'Weapon set I',
        limit: 2,
    });
    expect(exceededCap(usage(2, 0, 2), usage(2, 0, 3), LIMITS)).toEqual({
        label: 'Weapon set II',
        limit: 2,
    });
    expect(exceededCap(usage(2, 0, 0, 2), usage(2, 0, 0, 3), LIMITS)).toEqual({
        label: 'Weapon set III',
        limit: 2,
    });
});

test('a step within every budget passes', function () {
    expect(exceededCap(usage(1), usage(2, 1, 1, 1), LIMITS)).toBeNull();
});

test('a build already over a cap stays editable - only growth is stopped', function () {
    // Before is already past the basic limit, so the step is not blamed on it.
    expect(exceededCap(usage(7), usage(8), LIMITS)).toBeNull();
});

test('sums the passive points allocated nodes grant, a variant node through its pick', function () {
    const data = {
        nodes: {
            1: { skill: 1, stats: ['Grants 1 Passive Skill Point'] },
            2: {
                skill: 2,
                stats: [],
                isMultipleChoiceVariant: true,
                options: [
                    { id: 20, name: 'A', icon: '', stats: ['+5 to Strength'] },
                    {
                        id: 21,
                        name: 'B',
                        icon: '',
                        stats: ['Grants 4 Passive Skill Points'],
                    },
                ],
            },
            3: { skill: 3, stats: ['Grants 1 Passive Skill Point'] },
        },
    } as unknown as TreeData;

    expect(grantedPassivePoints(data, [1, 2], undefined)).toBe(1);
    expect(grantedPassivePoints(data, [1, 2], { 2: 21 })).toBe(5);
});

test('formats a numeric colour as a padded CSS hex string', function () {
    expect(hexColor(0xecc878)).toBe('#ecc878');
    expect(hexColor(0x00ff00)).toBe('#00ff00');
    expect(hexColor(0x0000ff)).toBe('#0000ff');
});
