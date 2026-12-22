import { expect, test } from 'vitest';
import type { GemGroup, ItemSlot } from '@/types/planner';
import { excludedSkillIds, withGemRemoved, withGemSet } from './gemGroups';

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
