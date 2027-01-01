import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import {
    draftKeyFor,
    emptySection,
    FIRST_DRAFT_VERSION,
    loadDraft,
    PLAN_SCHEMA_VERSION,
} from '@/lib/planner';
import type { GivenSkills } from '@/lib/samePlan';
import { usePlanContent } from '@/lib/usePlanContent';
import type { PlanData } from '@/types/planner';

vi.mock('@/lib/upgradeDraft', () => ({
    // The server gives the plan back in the current shape; here one it cannot be asked for.
    upgradedDraft: (draft: unknown) => Promise.resolve(draft),
}));

/** Lets the answer about an old draft in. */
const answered = () => act(async () => {});

const KEY = draftKeyFor('fire-sorc');

/** The ascendancy gives every phase the one skill. */
const GIVEN: GivenSkills = () => ['Remnants'];

function plan(description: string): PlanData {
    return {
        description,
        mode: 'phases',
        build: { className: 'Witch', ascendId: null },
        tabs: [
            { id: 'act-1', label: 'Act I', kind: 'base' },
            { id: 'act-2', label: 'Act II', kind: 'base' },
        ],
        sections: { 'act-1': emptySection() },
    };
}

/** The editor opened on a saved copy, as a page load does. */
function open(
    description: string,
    savedVersion: string | null,
    draftKey = KEY,
    givenSkills: GivenSkills | null = GIVEN,
) {
    return renderHook(
        (props: Parameters<typeof usePlanContent>[0]) => usePlanContent(props),
        {
            initialProps: {
                plan: plan(description),
                title: 'Fire sorc',
                draftKey,
                savedVersion,
                gameEra: '1.0',
                givenSkills: givenSkills as GivenSkills | null,
            },
        },
    );
}

function settle(): void {
    act(() => {
        vi.advanceTimersByTime(1000);
    });
}

function describeAs(
    hook: ReturnType<typeof open>['result'],
    description: string,
): void {
    act(() => {
        hook.current.change((previous) => ({ ...previous, description }));
    });
    settle();
}

const draft = () => loadDraft(KEY, '1.0');

beforeEach(() => {
    window.localStorage.clear();
    vi.useFakeTimers();
});

afterEach(() => vi.useRealTimers());

test('an editor that only opened a build leaves no draft', () => {
    const { result } = open('saved', 'v1');

    settle();
    act(() => result.current.setActiveTabId('act-2'));
    settle();

    expect(draft()).toBeNull();
});

test('what the editor changes by itself leaves no draft, but stays in one the author starts', () => {
    const { result } = open('saved', 'v1');

    act(() =>
        result.current.change((previous) => ({
            ...previous,
            sections: { ...previous.sections, 'act-2': emptySection() },
        })),
    );
    settle();

    expect(draft()).toBeNull();

    describeAs(result, 'mine');

    expect(Object.keys(draft()?.sections ?? {})).toEqual(['act-1', 'act-2']);
});

test('unsaved changes and the open tab survive a refresh', () => {
    const first = open('saved', 'v1');

    act(() => first.result.current.setActiveTabId('act-2'));
    describeAs(first.result, 'mine');
    first.unmount();

    const { result } = open('saved', 'v1');

    expect(result.current.content.description).toBe('mine');
    expect(result.current.activeTabId).toBe('act-2');
    expect(result.current.decision).toBeNull();
});

test('an import keeps its id over a refresh, for the save to name it', () => {
    const first = open('', null);

    act(() =>
        first.result.current.change((previous) => ({
            ...previous,
            description: 'imported',
            importId: 'abc',
        })),
    );
    settle();
    first.unmount();

    expect(open('', null).result.current.content.importId).toBe('abc');
});

test('changes taken back leave no draft', () => {
    const { result } = open('saved', 'v1');

    describeAs(result, 'mine');
    expect(draft()).not.toBeNull();

    describeAs(result, 'saved');
    expect(draft()).toBeNull();
});

test('asks where a newer version was saved, and keeps the draft until answered', () => {
    const first = open('saved', 'v1');

    describeAs(first.result, 'mine');
    first.unmount();

    const { result } = open('newer', 'v2');

    settle();

    expect(result.current.content.description).toBe('newer');
    expect(result.current.decision).not.toBeNull();
    expect(draft()?.description).toBe('mine');
});

test('the draft chosen over the newer version is not asked about again', () => {
    const first = open('saved', 'v1');

    describeAs(first.result, 'mine');
    first.unmount();

    const second = open('newer', 'v2');

    act(() => second.result.current.decision?.openDraft());
    settle();

    expect(second.result.current.content.description).toBe('mine');
    second.unmount();

    const { result } = open('newer', 'v2');

    expect(result.current.content.description).toBe('mine');
    expect(result.current.decision).toBeNull();
});

test('the saved version chosen drops the draft', () => {
    const first = open('saved', 'v1');

    describeAs(first.result, 'mine');
    first.unmount();

    const { result } = open('newer', 'v2');

    act(() => result.current.decision?.openSaved());
    settle();

    expect(result.current.content.description).toBe('newer');
    expect(result.current.decision).toBeNull();
    expect(draft()).toBeNull();
});

test('a draft from before drafts named their version is asked about, unless it is the saved copy', async () => {
    const old = (description: string) =>
        window.localStorage.setItem(
            KEY,
            JSON.stringify({
                ...plan(description),
                title: 'Fire sorc',
                activeTabId: 'act-1',
                gameEra: '1.0',
            }),
        );

    old('mine');
    const changed = open('saved', 'v1');

    // Nothing may be edited before it is in the current shape.
    expect(changed.result.current.isComparing).toBe(true);
    await answered();

    expect(changed.result.current.decision).not.toBeNull();
    changed.unmount();

    old('saved');
    const untouched = open('saved', 'v1');
    await answered();

    settle();

    expect(untouched.result.current.decision).toBeNull();
    expect(draft()).toBeNull();
});

test('a save ends the draft, and later changes start from the saved version', () => {
    const { result } = open('saved', 'v1');

    describeAs(result, 'mine');
    act(() => result.current.markSaved(result.current.content, 'v2'));
    settle();

    expect(draft()).toBeNull();

    describeAs(result, 'mine again');

    expect(draft()?.basedOn).toBe('v2');
});

test('a refused save that brings a newer version does not count as made from it', () => {
    const { result, rerender } = open('saved', 'v1');

    describeAs(result, 'mine');
    rerender({
        plan: plan('newer'),
        title: 'Fire sorc',
        draftKey: KEY,
        savedVersion: 'v2',
        gameEra: '1.0',
        givenSkills: GIVEN,
    });
    describeAs(result, 'still mine');

    expect(draft()?.basedOn).toBe('v1');
});

test('the first save opens the editor on the saved copy without a draft', () => {
    const { result, rerender } = open('', null, draftKeyFor(null));

    describeAs(result, 'mine');
    rerender({
        plan: plan('mine'),
        title: 'Fire sorc',
        draftKey: KEY,
        savedVersion: 'v1',
        gameEra: '1.0',
        givenSkills: GIVEN,
    });
    settle();

    expect(result.current.content.description).toBe('mine');
    expect(draft()).toBeNull();
});

/** The plan with a skill in its first phase, as the editor adds one. */
function withSkill<T extends Pick<PlanData, 'sections'>>(
    content: T,
    skill: string,
    id: string,
): T {
    const section = emptySection();

    return {
        ...content,
        sections: {
            ...content.sections,
            'act-1': {
                ...section,
                gems: {
                    ...section.gems,
                    groups: [{ id, gems: [{ type: 'gem', id: skill }] }],
                },
            },
        },
    };
}

/** A draft as the editor wrote on every open, before drafts named their version. */
function storeOldDraft(skill: string): void {
    window.localStorage.setItem(
        KEY,
        JSON.stringify({
            ...withSkill(plan('saved'), skill, 'gg-old'),
            title: 'Fire sorc',
            activeTabId: 'act-1',
            gameEra: '1.0',
        }),
    );
}

test("an old draft with nothing but the ascendancy's skills added is dropped without asking", async () => {
    storeOldDraft('Remnants');
    const { result, rerender } = open('saved', 'v1', KEY, null);
    await answered();

    settle();

    // Not told yet whose the skill is.
    expect(result.current.isComparing).toBe(true);
    expect(result.current.decision).toBeNull();
    expect(draft()).not.toBeNull();

    rerender({
        plan: plan('saved'),
        title: 'Fire sorc',
        draftKey: KEY,
        savedVersion: 'v1',
        gameEra: '1.0',
        givenSkills: GIVEN,
    });
    act(() =>
        result.current.change((previous) =>
            withSkill(previous, 'Remnants', 'gg-new'),
        ),
    );
    settle();

    expect(result.current.isComparing).toBe(false);
    expect(result.current.decision).toBeNull();
    expect(draft()).toBeNull();
});

test("an old draft with a skill of the author's own is asked about", async () => {
    storeOldDraft('Arc');
    const { result, rerender } = open('saved', 'v1', KEY, null);
    await answered();

    expect(result.current.isComparing).toBe(true);
    expect(result.current.decision).toBeNull();

    rerender({
        plan: plan('saved'),
        title: 'Fire sorc',
        draftKey: KEY,
        savedVersion: 'v1',
        gameEra: '1.0',
        givenSkills: GIVEN,
    });

    expect(result.current.isComparing).toBe(false);
    expect(result.current.decision).not.toBeNull();
});

test("changes taken back leave no draft where the editor added the ascendancy's skills meanwhile", () => {
    const { result } = open('saved', 'v1');

    describeAs(result, 'mine');
    act(() =>
        result.current.change((previous) =>
            withSkill(previous, 'Remnants', 'gg-new'),
        ),
    );
    settle();
    expect(draft()).not.toBeNull();

    describeAs(result, 'saved');
    expect(draft()).toBeNull();
});

test('a draft from before drafts said their version keeps the older one until it is saved', async () => {
    storeOldDraft('Arc');
    const { result } = open('saved', null);
    await answered();

    expect(result.current.content.schemaVersion).toBe(FIRST_DRAFT_VERSION);

    describeAs(result, 'mine');
    expect(draft()?.schemaVersion).toBe(FIRST_DRAFT_VERSION);
});

test('a draft of the current version says so and restores as any other plan', () => {
    const { result, unmount } = open('saved', 'v1');

    describeAs(result, 'mine');
    unmount();

    expect(draft()?.schemaVersion).toBe(PLAN_SCHEMA_VERSION);
    expect(open('saved', 'v1').result.current.content).not.toHaveProperty(
        'schemaVersion',
    );
});

/** The page of a saved build once it is deleted: the same one, on a new build. */
function afterDelete(rerender: ReturnType<typeof open>['rerender']): void {
    rerender({
        plan: plan(''),
        title: '',
        draftKey: draftKeyFor(null),
        savedVersion: null,
        gameEra: '1.0',
        givenSkills: GIVEN,
    });
    settle();
}

/** Leaves the draft of a new build in the browser. */
function leaveNewDraft(description: string): void {
    const { result, unmount } = open('', null, draftKeyFor(null));
    describeAs(result, description);
    unmount();
}

test('a deleted build does not come back from the draft it was made of', () => {
    leaveNewDraft('deleted');
    const { result, rerender } = open('deleted', 'v1');

    afterDelete(rerender);

    expect(result.current.decision).toBeNull();
    expect(result.current.content.description).toBe('');
    expect(loadDraft(draftKeyFor(null), '1.0')).toBeNull();
});

test('another unsaved build found after a delete is asked about', () => {
    leaveNewDraft('another');
    const { result, rerender } = open('deleted', 'v1');

    afterDelete(rerender);

    expect(result.current.content.description).toBe('');
    expect(result.current.decision?.isUnsaved).toBe(true);
    expect(loadDraft(draftKeyFor(null), '1.0')?.description).toBe('another');

    act(() => result.current.decision?.openDraft());
    expect(result.current.content.description).toBe('another');
});

test('a new build started after a delete drops the unsaved one', () => {
    leaveNewDraft('another');
    const { result, rerender } = open('deleted', 'v1');
    afterDelete(rerender);

    act(() => result.current.decision?.openSaved());
    settle();

    expect(result.current.content.description).toBe('');
    expect(loadDraft(draftKeyFor(null), '1.0')).toBeNull();
});
