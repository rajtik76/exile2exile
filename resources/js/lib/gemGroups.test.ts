import { expect, test } from 'vitest';
import type { GemGroup, ItemPlan, ItemSlot } from '@/types/planner';
import {
    excludedSkillIds,
    offSlotsAfter,
    withGemRemoved,
    withGemSet,
    withItemsChanged,
} from './gemGroups';

const gem = (id: string): ItemSlot => ({ type: 'gem', id });

const GROUPS: GemGroup[] = [
    { id: 'g-1', gems: [gem('Spark'), gem('Pierce'), gem('Chain')] },
    { id: 'g-2', gems: [gem('Arc')] },
];

test('replaces a gem at an existing index and appends past the end', function () {
    const replaced = withGemSet(GROUPS, 0, 1, gem('Fork'));

    expect(replaced[0].gems.map((g) => g.id)).toEqual([
        'Spark',
        'Fork',
        'Chain',
    ]);
    expect(replaced[1]).toBe(GROUPS[1]);

    const appended = withGemSet(GROUPS, 1, 5, gem('Fork'));

    expect(appended[1].gems.map((g) => g.id)).toEqual(['Arc', 'Fork']);
});

test('removes a gem and closes the gap', function () {
    const next = withGemRemoved(GROUPS, 0, 1);

    expect(next[0].gems.map((g) => g.id)).toEqual(['Spark', 'Chain']);
    expect(next[1]).toBe(GROUPS[1]);
});

test("a skill slot's picker leaves out every other group's active skill", function () {
    expect(excludedSkillIds(GROUPS, 1)).toEqual(['Spark']);
    // A new group past the end leaves out them all; an empty group leads nothing.
    expect(excludedSkillIds([...GROUPS, { id: 'g-3', gems: [] }], 3)).toEqual([
        'Spark',
        'Arc',
    ]);
});

test('another skill in a group is no longer from what granted the first', function () {
    const granted: GemGroup = {
        ...GROUPS[0],
        weaponSets: [1],
        source: { type: 'item', slot: 'weapon1' },
    };
    const leveled = withGemSet([granted], 0, 0, { ...gem('Spark'), level: 5 });
    const replaced = withGemSet([granted], 0, 0, gem('Arc'));

    expect(leveled[0].source).toEqual(granted.source);
    expect(replaced[0]).toEqual({
        id: 'g-1',
        gems: [gem('Arc'), gem('Pierce'), gem('Chain')],
        weaponSets: [1],
    });
});

test('a skill is from a slot as long as its item is there', function () {
    const wand = {
        name: 'Doom',
        base: { type: 'base', id: 'Wand' },
    } as ItemPlan;
    const groups: GemGroup[] = [
        { ...GROUPS[0], source: { type: 'item', slot: 'weapon1' } },
        { ...GROUPS[1], source: { type: 'tree', node: 1 } },
    ];
    const before = { weapon1: wand };

    expect(
        withItemsChanged(groups, before, {
            weapon1: { ...wand, name: 'Song' },
        }),
    ).toBe(groups);
    expect(withItemsChanged(groups, before, {})).toEqual([
        GROUPS[0],
        groups[1],
    ]);
});

test('the main skill holds until a gem before it changes', function () {
    const group = { ...GROUPS[0], mainSkill: 2, calcsMainSkill: 2 };
    const picked = (groups: GemGroup[]) => groups[0].mainSkill;

    expect(picked(withGemSet([group], 0, 3, gem('Fork')))).toBe(2);
    expect(picked(withGemSet([group], 0, 0, gem('Spark')))).toBe(2);
    expect(picked(withGemSet([group], 0, 0, gem('Arc')))).toBeUndefined();
    expect(picked(withGemSet([group], 0, 1, gem('Fork')))).toBeUndefined();
    expect(picked(withGemRemoved([group], 0, 1))).toBeUndefined();
});

test('another charm in a slot that was off is on', () => {
    const charm = (id: string) =>
        ({ base: { type: 'base', id } }) as unknown as ItemPlan;
    const before = { charm1: charm('Ruby'), charm2: charm('Stone') };

    expect(offSlotsAfter(['charm1'], before, { ...before })).toEqual([
        'charm1',
    ]);
    expect(
        offSlotsAfter(['charm1', 'charm2'], before, {
            ...before,
            charm1: charm('Topaz'),
        }),
    ).toEqual(['charm2']);
    expect(offSlotsAfter(['charm1'], before, {})).toBeUndefined();
});
