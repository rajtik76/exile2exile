import { describe, expect, it } from 'vitest';
import {
    clonePlanSection,
    emptySection,
    namedPhaseTab,
    nextPhaseTab,
    tabIdFromUrl,
    urlWithTab,
} from '@/lib/planner';
import { BASE_PHASES, MAX_CUSTOM_TABS } from '@/types/planner';
import type { PlanTab } from '@/types/planner';

function base(id: string, label: string): PlanTab {
    return { id, label, kind: 'base' };
}

describe('nextPhaseTab', () => {
    it('reveals the next base phase in fixed order', () => {
        const next = nextPhaseTab([base('act-1', 'Act I')]);

        expect(next).toEqual({ id: 'act-2', label: 'Act II', kind: 'base' });
    });

    it('offers a custom phase once every base phase is shown', () => {
        const all = BASE_PHASES.map((phase) => base(phase.id, phase.label));
        const next = nextPhaseTab(all);

        expect(next?.kind).toBe('custom');
    });

    it('stops once the custom cap is reached', () => {
        const tabs: PlanTab[] = [
            ...BASE_PHASES.map((phase) => base(phase.id, phase.label)),
            ...Array.from({ length: MAX_CUSTOM_TABS }, (_, index): PlanTab => ({
                id: `c-${index}`,
                label: `Custom ${index}`,
                kind: 'custom',
            })),
        ];

        expect(nextPhaseTab(tabs)).toBeNull();
    });
});

describe('namedPhaseTab', () => {
    const tabs: PlanTab[] = [base('act-1', 'Act I')];

    it('takes the suggested phase under its own name', () => {
        expect(namedPhaseTab(tabs, 'Act II')).toEqual(base('act-2', 'Act II'));
    });

    it('makes a custom phase of any other name', () => {
        expect(namedPhaseTab(tabs, 'Bossing')).toMatchObject({
            label: 'Bossing',
            kind: 'custom',
        });
    });
});

describe('phase addresses', () => {
    const tabs: PlanTab[] = [
        base('act-1', 'Renamed'),
        base('act-2', 'Act II'),
        { id: 'c 1&2', label: 'Custom', kind: 'custom' },
    ];

    it('opens the tab the address names', () => {
        expect(tabIdFromUrl('/build-planner/abc?phase=act-2', tabs)).toBe(
            'act-2',
        );
    });

    it('opens the first tab when the address names none, or one the plan lacks', () => {
        expect(tabIdFromUrl('/build-planner/abc', tabs)).toBe('act-1');
        expect(tabIdFromUrl('/build-planner/abc?phase=gone', tabs)).toBe(
            'act-1',
        );
    });

    it('writes a tab into the address, keeping the rest of it', () => {
        expect(
            urlWithTab('/build-planner/abc?a=1&phase=act-1#tree', 'act-2'),
        ).toBe('/build-planner/abc?a=1&phase=act-2#tree');
    });

    it('reads back any id it writes', () => {
        const url = urlWithTab('/build-planner/abc', 'c 1&2');

        expect(tabIdFromUrl(url, tabs)).toBe('c 1&2');
    });
});

describe('clonePlanSection', () => {
    it('deep-copies a section so edits do not leak back', () => {
        const section = emptySection();
        section.items.notes = 'wear this';
        section.tree.notablePriority = [7, 12];
        section.tree.allocation = {
            allocated: [1, 2, 3],
            attributeChoices: {},
            weaponSets: {},
            jewels: {},
            treeVersion: null,
        };

        const copy = clonePlanSection(section);
        copy.items.notes = 'changed';
        copy.tree.notablePriority?.push(99);

        expect(section.items.notes).toBe('wear this');
        expect(section.tree.notablePriority).toEqual([7, 12]);
        expect(copy.tree.allocation?.allocated).toEqual([1, 2, 3]);
    });
});
