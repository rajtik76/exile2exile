import { expect, test } from 'vitest';
import { planSaveProblems } from '@/lib/planSaveProblems';
import type { PlanTab } from '@/types/planner';

const TABS: PlanTab[] = [{ id: 'act-1', label: 'Act I', kind: 'base' }];

test('an item error names its phase and slot', () => {
    expect(
        planSaveProblems(
            {
                'sections.act-1.items.slots.helmet':
                    "A modifier's value is outside its tier's range.",
            },
            TABS,
        ),
    ).toEqual([
        "Act I · Helmet: A modifier's value is outside its tier's range.",
    ]);
});

test('a plan without phases names only the slot', () => {
    expect(
        planSaveProblems(
            { 'sections.single.items.slots.helmet': 'Wrong.' },
            TABS,
        ),
    ).toEqual(['Helmet: Wrong.']);
});

test('slots sharing a label are told apart by their number', () => {
    expect(
        planSaveProblems(
            { 'sections.act-1.items.slots.ring2': 'Wrong.' },
            TABS,
        ),
    ).toEqual(['Act I · Ring 2: Wrong.']);
});

test('a default message loses the payload path', () => {
    const key = 'sections.act-1.gems.notes';

    expect(
        planSaveProblems(
            {
                [key]: `The ${key} field must not be greater than 20000 characters.`,
            },
            TABS,
        ),
    ).toEqual([
        'Act I · Gems: The notes field must not be greater than 20000 characters.',
    ]);
});

test('errors shown at their own field are left out, unknown ones are kept', () => {
    expect(
        planSaveProblems(
            {
                title: 'Name it.',
                tabs: 'Too many.',
                mode: 'The selected mode is invalid.',
            },
            TABS,
        ),
    ).toEqual(['The selected mode is invalid.']);
});
