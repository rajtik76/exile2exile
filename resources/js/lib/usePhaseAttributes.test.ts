import type { TreeData } from '@poe2-toolkit/tree-core';
import { renderHook } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import { usePhaseAttributes } from '@/lib/usePhaseAttributes';
import type { CharacterAttributes, PlanSection } from '@/types/planner';

let counted: CharacterAttributes | null;

const phaseStats = vi.fn();

vi.mock('@/lib/characterStats', () => ({
    phaseStats: (...args: unknown[]) => phaseStats(...args),
    certainAttributes: () => counted,
}));

vi.mock('@/lib/tooltipData', () => ({
    usePaperdollLayout: () => ({ data: {} }),
    useStatDescriptions: () => [],
    useQualityTypes: () => ({}),
}));

const IMPORTED = { str: 10, dex: 20, int: 30 };
const COUNTED = { str: 11, dex: 21, int: 31 };
const TREE = { nodes: { 1: { statValues: [5] } } } as unknown as TreeData;
const NO_BUILD = { className: 'Witch', ascendId: null };

const section = (
    allocated: number[] = [1],
    slots: object = {
        helmet: { base: null, sockets: [], stats: [], uniqueMods: [] },
    },
): PlanSection =>
    ({
        tree: { allocation: { allocated } },
        items: { slots },
        gems: { groups: [{ id: 'a', gems: [] }], attributes: IMPORTED },
    }) as unknown as PlanSection;

const attributes = (tree: TreeData | null, phase = section()) =>
    renderHook(() => usePhaseAttributes(tree, NO_BUILD, phase, {}, {}, 1))
        .result.current;

beforeEach(() => {
    counted = COUNTED;
    phaseStats.mockReset();
});

test('the counted attributes go before the imported ones', () => {
    expect(attributes(TREE)).toEqual(COUNTED);
});

test('an uncertain count leaves the imported ones', () => {
    counted = null;

    expect(attributes(TREE)).toEqual(IMPORTED);
});

test.each([
    ['before the tree loads', null, section()],
    [
        'on a tree of an older era',
        { nodes: { 1: {} } } as unknown as TreeData,
        section(),
    ],
    ['without passives', TREE, section([])],
    ['without gear', TREE, section([1], {})],
])('nothing is counted %s', (_when, tree, phase) => {
    expect(attributes(tree, phase)).toEqual(IMPORTED);
    expect(phaseStats).not.toHaveBeenCalled();
});

test('nothing is counted before what the gear names has loaded', () => {
    const phase = section([1], {
        helmet: {
            base: { type: 'base', id: 'Not loaded' },
            sockets: [],
            stats: [],
            uniqueMods: [],
        },
    });

    expect(attributes(TREE, phase)).toEqual(IMPORTED);
    expect(phaseStats).not.toHaveBeenCalled();
});
