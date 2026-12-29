import { expect, test } from 'vitest';
import { hasPlannedContent } from '@/lib/planContent';
import { emptyAllocation, emptyBuild, emptySection } from '@/lib/planner';
import { SINGLE_KEY } from '@/types/planner';
import type { PlanData, PlanSection } from '@/types/planner';

const plan = (over: Partial<PlanData> = {}): PlanData => ({
    description: '',
    mode: 'phases',
    build: { ...emptyBuild(), className: 'Witch' },
    tabs: [
        { id: 'act1', label: 'Act I', kind: 'base' },
        { id: 'act2', label: 'Act II', kind: 'base' },
    ],
    sections: {},
    ...over,
});

const withPassive = (): PlanSection => {
    const section = emptySection();
    section.tree.allocation = { ...emptyAllocation(), allocated: [1] };

    return section;
};

test('a build with only its class holds nothing', () => {
    expect(hasPlannedContent(plan())).toBe(false);
    expect(
        hasPlannedContent(plan({ sections: { act1: emptySection() } })),
    ).toBe(false);
});

test('one passive in any phase counts', () => {
    expect(hasPlannedContent(plan({ sections: { act2: withPassive() } }))).toBe(
        true,
    );
});

test('a quest reward alone counts', () => {
    const section = emptySection();
    section.tree.questRewards = [40];

    expect(hasPlannedContent(plan({ sections: { act1: section } }))).toBe(true);
});

test('a skill or a note counts', () => {
    const skill = emptySection();
    skill.gems.groups = [{ id: 'g', gems: [{ id: 'x' } as never] }];
    const note = emptySection();
    note.items.notes = 'Buy boots';

    expect(hasPlannedContent(plan({ sections: { act1: skill } }))).toBe(true);
    expect(hasPlannedContent(plan({ sections: { act1: note } }))).toBe(true);
});

test('what the current mode does not show does not count', () => {
    const sections = { [SINGLE_KEY]: withPassive() };

    expect(hasPlannedContent(plan({ sections }))).toBe(false);
    expect(hasPlannedContent(plan({ sections, mode: 'single' }))).toBe(true);
});
