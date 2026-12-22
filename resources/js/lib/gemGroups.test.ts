import { expect, test } from 'vitest';
import type { GemGroup, ItemSlot } from '@/types/planner';
import {
    excludedSkillIds,
    gemsByPriority,
    withGemRemoved,
    withGemSet,
    withSupportMoved,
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

test('moves a support within its group and ignores a cross-group drop', function () {
    const moved = withSupportMoved(GROUPS, '0:1', '0:2');

    expect(moved[0].gems.map((g) => g.id)).toEqual([
        'Spark',
        'Chain',
        'Pierce',
    ]);

    expect(withSupportMoved(GROUPS, '0:1', '1:0')).toBe(GROUPS);
});

test("a skill slot's picker leaves out every other group's active skill", function () {
    expect(excludedSkillIds(GROUPS, 1)).toEqual(['Spark']);
    // A new group past the end leaves out them all; an empty group leads nothing.
    expect(excludedSkillIds([...GROUPS, { id: 'g-3', gems: [] }], 3)).toEqual([
        'Spark',
        'Arc',
    ]);
});

test('flattens every gem in priority order with stable keys', function () {
    expect(gemsByPriority(GROUPS)).toEqual([
        { gem: gem('Spark'), support: false, key: 'g-1:0' },
        { gem: gem('Pierce'), support: true, key: 'g-1:1' },
        { gem: gem('Chain'), support: true, key: 'g-1:2' },
        { gem: gem('Arc'), support: false, key: 'g-2:0' },
    ]);
});
