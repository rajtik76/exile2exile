import { pointUsage } from '@poe2-toolkit/tree-core';
import type { PointUsage, TreeData, WeaponSet } from '@poe2-toolkit/tree-core';
import { expect, test } from 'vitest';
import { exceededCap, hexColor } from './treeBudgets';

const LIMITS = { basic: 5, weaponSet: 2 };
const usage = (basic: number, s1 = 0, s2 = 0, s3 = 0): PointUsage => ({
    main: basic,
    basic,
    ascendancy: 0,
    weaponSets: { 1: s1, 2: s2, 3: s3 },
});

/** The basic count and per-set counts of tree-core's PoB count. */
const budgetUsage = (
    data: TreeData,
    allocated: number[],
    weaponSets: Record<number, WeaponSet>,
) => {
    const { basic, weaponSets: sets } = pointUsage(data, {
        allocated,
        weaponSets,
    });

    return { basic, sets };
};
const counted = (basic: number, s1 = 0, s2 = 0, s3 = 0) => ({
    basic,
    sets: { 1: s1, 2: s2, 3: s3 },
});

/** Main-tree nodes 1-7, the Witch start 100 and a free node 200. */
const DATA = {
    nodes: {
        ...Object.fromEntries(
            [1, 2, 3, 4, 5, 6, 7].map((skill) => [skill, { skill, stats: [] }]),
        ),
        100: { skill: 100, stats: [], classesStart: ['Witch'] },
        200: { skill: 200, stats: [], isFreeAllocate: true },
    },
} as unknown as TreeData;

test('basic points are the plain nodes plus the most used weapon set, as PoB pays them', function () {
    // A node tagged for a set is paid once for every set, so only the most used
    // set (I, two nodes) costs basic points. The class start and the free node
    // cost nothing.
    expect(
        budgetUsage(DATA, [100, 1, 2, 3, 200, 5, 6, 7], {
            2: 1,
            3: 1,
            5: 2,
            7: 3,
        }),
    ).toEqual(counted(4, 2, 1, 1));
});

test('the most used set is whichever holds the most nodes', function () {
    expect(budgetUsage(DATA, [1, 2, 3, 4], { 2: 1, 3: 3, 4: 3 })).toEqual(
        counted(3, 1, 0, 2),
    );
});

test('an empty allocation uses nothing', function () {
    expect(budgetUsage(DATA, [], {})).toEqual(counted(0));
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

test('formats a numeric colour as a padded CSS hex string', function () {
    expect(hexColor(0xecc878)).toBe('#ecc878');
    expect(hexColor(0x00ff00)).toBe('#00ff00');
    expect(hexColor(0x0000ff)).toBe('#0000ff');
});
