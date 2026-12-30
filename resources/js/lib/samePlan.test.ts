import { expect, test } from 'vitest';
import { emptySection } from '@/lib/planner';
import type { PlanContent } from '@/lib/planner';
import { samePlan } from '@/lib/samePlan';
import type { GemGroup } from '@/types/planner';

let nextId = 0;

const group = (...gems: string[]): GemGroup => ({
    id: `gg-${nextId++}`,
    gems: gems.map((id) => ({ type: 'gem', id })),
});

function plan(...groups: GemGroup[]): PlanContent {
    const section = emptySection();

    return {
        title: 'Fire sorc',
        description: '',
        mode: 'phases',
        build: { className: 'Witch', ascendId: null },
        tabs: [{ id: 'act-1', label: 'Act I', kind: 'base' }],
        sections: {
            'act-1': { ...section, gems: { ...section.gems, groups } },
        },
    };
}

const given = () => ['Remnants'];

test("skills of the ascendancy's in one plan alone do not count, on either side", () => {
    const [bare, added] = [
        plan(group('Arc')),
        plan(group('Arc'), group('Remnants')),
    ];

    expect(samePlan(bare, added, given)).toBe(true);
    expect(samePlan(added, bare, given)).toBe(true);
    expect(samePlan({ ...bare, sections: {} }, plan(), given)).toBe(true);
});

test("everything of the author's counts", () => {
    const saved = plan(group('Arc'));

    for (const changed of [
        plan(),
        plan(group('Spark')),
        plan(group('Arc'), group('Spark')),
        plan(group('Arc'), group('Remnants', 'Heft')),
        plan(group('Remnants'), group('Arc')),
        { ...saved, title: 'Mine' },
    ]) {
        expect(samePlan(changed, saved, given)).toBe(false);
    }

    const levelled = group('Remnants');
    levelled.gems[0].level = 18;

    expect(samePlan(plan(group('Arc'), levelled), saved, given)).toBe(false);

    const ofOneSet = { ...group('Remnants'), weaponSets: [1] };

    expect(samePlan(plan(group('Arc'), ofOneSet), saved, given)).toBe(false);
});

test('cannot tell an added skill before the lists are loaded, but can tell the rest', () => {
    const saved = plan(group('Arc'));

    expect(samePlan(plan(group('Arc'), group('Remnants')), saved, null)).toBe(
        null,
    );
    expect(samePlan(plan(group('Arc')), saved, null)).toBe(true);
    expect(samePlan(plan(group('Spark')), saved, null)).toBe(false);
});

test('a tree reads the same from the canvas and from the server', () => {
    const withTree = (allocation: object): PlanContent => {
        const content = plan();
        const section = content.sections['act-1'];

        return {
            ...content,
            sections: {
                'act-1': {
                    ...section,
                    tree: { ...section.tree, allocation },
                } as typeof section,
            },
        };
    };
    const canvas = withTree({
        allocated: [1, 2],
        weaponSets: {},
        jewels: {},
        treeVersion: null,
    });
    const server = withTree({
        treeVersion: null,
        attributeChoices: [],
        allocated: [1, 2],
        jewels: [],
    });

    expect(samePlan(canvas, server, given)).toBe(true);
    expect(samePlan(canvas, withTree({ allocated: [1] }), given)).toBe(false);
});
