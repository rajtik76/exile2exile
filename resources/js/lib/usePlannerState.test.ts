import type { TreeData } from '@poe2-toolkit/tree-core';
import { act, renderHook } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { usePlannerState } from '@/lib/usePlannerState';
import type { TreeSnapshot } from '@/types/tree';

/**
 * The planner build state was lifted out of PassiveTreeView so the page owns the
 * class, ascendancy and allocation. These tests pin the two behaviours that must
 * never regress: switching class wipes everything, switching ascendancy wipes
 * only the previous ascendancy's nodes. (The geometry-level reset helpers are
 * covered in @poe2-toolkit/tree-core; this is the app-side wiring.)
 */

/** Minimal useHttp stub: a controllable form whose post() invokes its callbacks. */
const httpForm = {
    data: { code: '' } as { code: string },
    setData: vi.fn((key: string, value: string) => {
        httpForm.data[key as 'code'] = value;
    }),
    post: vi.fn(),
    processing: false,
};

/** Router stub for the save flow: create POSTs, edit PUTs; callbacks are manual. */
// vi.hoisted: the mock factory below is hoisted above this file's const
// declarations, so the stub must be created in a hoisted block too.
const routerMock = vi.hoisted(() => ({
    post: vi.fn(),
    put: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    useHttp: () => httpForm,
    router: routerMock,
}));

vi.mock('@/lib/gameEra', () => ({
    useLoadedGameData: () => ({ patch: '4.5.5.4', era: '0.5' }),
}));

// Resolve a class name to the live id, the same join classCatalog does, but
// without dragging the portrait-sheet asset imports into the test.
vi.mock('@/lib/classCatalog', () => ({
    resolveClassId: (data: TreeData, name: string | null | undefined) =>
        name == null
            ? null
            : (data.classes.find(
                  (cls) => cls.name.toLowerCase() === name.toLowerCase(),
              )?.id ?? null),
}));

/**
 * A tree with two playable classes (Warrior, Witch), one legacy class with no
 * ascendancies (dropped from the picker), and nodes tagged so the ascendancy
 * reset has something to filter.
 */
function makeTreeData(): TreeData {
    const data = {
        classes: [
            {
                id: 0,
                name: 'Warrior',
                startNode: 1,
                ascendancies: [
                    { id: 'Titan', name: 'Titan' },
                    { id: 'Warbringer', name: 'Warbringer' },
                ],
            },
            {
                id: 1,
                name: 'Witch',
                ascendancies: [{ id: 'Infernalist', name: 'Infernalist' }],
            },
            { id: 2, name: 'Marauder', ascendancies: [] },
        ],
        // Warrior start 1 - 100 - 101 on the main tree; Titan 200 - 201.
        nodes: {
            1: {
                skill: 1,
                classesStart: ['Warrior'],
                connections: [{ id: 100, orbit: 0 }],
            },
            100: {
                skill: 100,
                connections: [
                    { id: 1, orbit: 0 },
                    { id: 101, orbit: 0 },
                ],
            },
            101: { skill: 101, connections: [{ id: 100, orbit: 0 }] },
            200: {
                skill: 200,
                ascendancyName: 'Titan',
                isAscendancyStart: true,
                connections: [{ id: 201, orbit: 0 }],
            },
            201: {
                skill: 201,
                ascendancyName: 'Titan',
                connections: [{ id: 200, orbit: 0 }],
            },
            300: {
                skill: 300,
                ascendancyName: 'Warbringer',
                connections: [],
            },
        },
    };

    return data as unknown as TreeData;
}

/** A full server-shaped snapshot; the server always emits every key. */
function makeSnapshot(
    build: Pick<TreeSnapshot, 'className' | 'ascendId' | 'allocated'> &
        Partial<TreeSnapshot>,
): TreeSnapshot {
    return {
        attributeChoices: {},
        weaponSets: {},
        jewels: {},
        treeVersion: null,
        ...build,
    };
}

const umamiTrack = vi.fn();

/** The quest rewards stay out of the allocation the canvas edits. */
describe('quest rewards', () => {
    beforeEach(() => localStorage.clear());

    it('are kept through node edits and another class, and saved', () => {
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => result.current.applyQuestRewards([40, 42]));
        expect(result.current.allocation?.classId).toBe(0);
        expect(result.current.snapshot?.questRewards).toEqual([40, 42]);

        act(() =>
            result.current.applyAllocation({ classId: 0, allocated: [100] }),
        );
        expect(result.current.snapshot).toMatchObject({
            allocated: [100],
            questRewards: [40, 42],
        });

        act(() => result.current.selectBuild(1, null));
        expect(result.current.snapshot).toMatchObject({
            className: 'Witch',
            allocated: [],
            questRewards: [40, 42],
        });
    });

    it('outlive a node edit reported by an older render', () => {
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => result.current.applyQuestRewards([40]));
        const lateEdit = result.current.applyAllocation;

        act(() => result.current.applyQuestRewards([40, 42]));
        act(() => lateEdit({ classId: 0, allocated: [100] }));

        expect(result.current.snapshot).toMatchObject({
            allocated: [100],
            questRewards: [40, 42],
        });
    });

    it('a draft from before them equals its saved copy', () => {
        const build = makeSnapshot({
            className: 'Warrior',
            ascendId: null,
            allocated: [100],
            questRewards: [],
        });
        localStorage.setItem(
            'tree-draft:abc',
            JSON.stringify({
                gameEra: '0.5',
                classId: 0,
                ascendancy: null,
                imported: false,
                allocation: { ...build, classId: 0, questRewards: undefined },
                basedOn: 'older',
            }),
        );

        const { result } = renderHook(() =>
            usePlannerState(makeTreeData(), build, {
                mode: 'edit',
                slug: 'abc',
                savedVersion: 'newer',
            }),
        );

        expect(result.current.decision).toBeNull();
    });
});

describe('usePlannerState', () => {
    beforeEach(() => {
        umamiTrack.mockReset();
        window.umami = { track: umamiTrack };
        httpForm.data = { code: '' };
        httpForm.setData.mockClear();
        httpForm.post.mockReset();
        httpForm.processing = false;
        routerMock.post.mockReset();
        routerMock.put.mockReset();
        window.localStorage.clear();
    });

    it('defaults to the first playable class once the tree loads', () => {
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        expect(result.current.classId).toBe(0);
        // The legacy class with no ascendancies is dropped from the picker.
        expect(result.current.classes.map((cls) => cls.id)).toEqual([0, 1]);
    });

    it('clears every allocated node when the class changes', () => {
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => {
            result.current.applyAllocation({
                classId: 0,
                ascendId: 'Titan',
                allocated: [100, 101, 200],
            });
        });
        act(() => {
            result.current.selectBuild(1, null);
        });

        expect(result.current.classId).toBe(1);
        expect(result.current.ascendancy).toBeNull();
        // freshAllocation: the new class starts from an empty allocation.
        expect(result.current.allocation).toEqual({
            classId: 1,
            allocated: [],
        });
    });

    it('drops only the previous ascendancy nodes when the ascendancy changes', () => {
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => {
            result.current.selectBuild(result.current.classId!, 'Titan');
        });
        act(() => {
            result.current.applyAllocation({
                classId: 0,
                ascendId: 'Titan',
                allocated: [100, 101, 200, 201],
            });
        });
        act(() => {
            result.current.selectBuild(result.current.classId!, 'Warbringer');
        });

        expect(result.current.ascendancy).toBe('Warbringer');
        // Main-tree nodes survive; the Titan ascendancy nodes are dropped.
        expect(result.current.allocation?.allocated).toEqual([100, 101]);
        expect(result.current.allocation?.ascendId).toBe('Warbringer');
    });

    it('carries an ascendancy picked from none into the allocation, keeping its nodes', () => {
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => {
            result.current.applyAllocation({
                classId: 0,
                allocated: [100, 101],
            });
        });
        act(() => {
            result.current.selectBuild(result.current.classId!, 'Titan');
        });

        expect(result.current.allocation?.ascendId).toBe('Titan');
        expect(result.current.allocation?.allocated).toEqual([100, 101]);
    });

    it('keeps the allocation when re-selecting the same ascendancy', () => {
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => {
            result.current.selectBuild(result.current.classId!, 'Titan');
        });
        act(() => {
            result.current.applyAllocation({
                classId: 0,
                ascendId: 'Titan',
                allocated: [100, 200],
            });
        });
        act(() => {
            result.current.selectBuild(result.current.classId!, 'Titan');
        });

        expect(result.current.allocation?.allocated).toEqual([100, 200]);
    });

    it('says so when the server cannot be reached for an import', () => {
        httpForm.post.mockImplementation((_url: string, options) => {
            options.onNetworkError(new Error('offline'));

            return Promise.reject(new Error('offline'));
        });
        httpForm.data = { code: 'https://pobb.in/abc' };
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => result.current.loadBuild());
        expect(result.current.buildError).toContain('could not be reached');
        expect(umamiTrack).toHaveBeenCalledExactlyOnceWith('pob-import', {
            noun: 'tree',
            source: 'pobbin',
            result: 'network',
        });
    });

    it('loads an imported build, resolves its class and bumps the frame token', () => {
        httpForm.post.mockImplementation((_url: string, options) => {
            options.onSuccess({
                className: 'Witch',
                ascendId: 'Infernalist',
                allocated: [100],
            });
        });

        const { result } = renderHook(() => usePlannerState(makeTreeData()));
        const before = result.current.frameToken;

        act(() => {
            result.current.setCode('some-pob-code');
        });
        act(() => {
            result.current.loadBuild();
        });

        expect(result.current.classId).toBe(1);
        expect(result.current.ascendancy).toBe('Infernalist');
        expect(result.current.imported).toBe(true);
        expect(result.current.allocation?.classId).toBe(1);
        expect(result.current.frameToken).toBe(before + 1);
        expect(umamiTrack).toHaveBeenCalledExactlyOnceWith('pob-import', {
            noun: 'tree',
            source: 'code',
            result: 'ok',
        });
    });

    it('rejects a malformed import response instead of adopting it', () => {
        httpForm.post.mockImplementation((_url: string, options) => {
            // The allocated array is missing.
            options.onSuccess({ className: 'Witch' });
        });

        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => {
            result.current.setCode('some-pob-code');
        });
        act(() => {
            result.current.loadBuild();
        });

        expect(result.current.imported).toBe(false);
        expect(result.current.allocation).toBeNull();
        expect(result.current.buildError).toBe('Could not load build.');
    });

    it('clears an imported build', () => {
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => {
            result.current.applyAllocation({ classId: 0, allocated: [100] });
        });
        act(() => {
            result.current.clearBuild();
        });

        expect(result.current.allocation).toBeNull();
        expect(result.current.imported).toBe(false);
    });

    it('seeds an editable snapshot from a shared build', () => {
        const { result } = renderHook(() =>
            usePlannerState(
                makeTreeData(),
                makeSnapshot({
                    className: 'Witch',
                    ascendId: 'Infernalist',
                    allocated: [100, 200],
                }),
            ),
        );

        // The shared build sets the class itself; the first-class default must
        // not fire over it.
        expect(result.current.classId).toBe(1);
        expect(result.current.ascendancy).toBe('Infernalist');
        expect(result.current.imported).toBe(true);
        expect(result.current.allocation?.allocated).toEqual([100, 200]);
    });

    it('leaves the pickers open for a seed whose ascendancy has to be picked again', () => {
        const { result } = renderHook(() =>
            usePlannerState(
                makeTreeData(),
                makeSnapshot({
                    className: 'Witch',
                    ascendId: null,
                    allocated: [100, 200],
                }),
                { lockSeed: false },
            ),
        );

        expect(result.current.classId).toBe(1);
        expect(result.current.imported).toBe(false);
        expect(result.current.allocation?.allocated).toEqual([100, 200]);
    });

    it('creates the build with a POST on first save', () => {
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => {
            result.current.applyAllocation({ classId: 0, allocated: [100] });
        });

        expect(result.current.canSave).toBe(true);

        act(() => {
            result.current.save();
        });

        expect(routerMock.post).toHaveBeenCalledTimes(1);
        const [url, payload] = routerMock.post.mock.calls[0];
        expect(url).toBe('/tree/share');
        expect(payload).toMatchObject({
            className: 'Warrior',
            allocated: [100],
            gamePatch: '4.5.5.4',
        });
        expect(routerMock.put).not.toHaveBeenCalled();
    });

    it('updates the saved build with a PUT from the editor', () => {
        const { result } = renderHook(() =>
            usePlannerState(
                makeTreeData(),
                makeSnapshot({
                    className: 'Witch',
                    ascendId: 'Infernalist',
                    allocated: [100],
                }),
                { mode: 'edit', slug: 'abc123' },
            ),
        );

        act(() => {
            result.current.applyAllocation({
                classId: 1,
                ascendId: 'Infernalist',
                allocated: [100, 101],
            });
        });
        act(() => {
            result.current.save();
        });

        expect(routerMock.put).toHaveBeenCalledTimes(1);
        const [url, payload] = routerMock.put.mock.calls[0];
        expect(url).toBe('/t/abc123');
        expect(payload).toMatchObject({ allocated: [100, 101] });
        expect(routerMock.post).not.toHaveBeenCalled();
    });

    it('seeds the editor unlocked and clean, and a node edit marks it dirty', () => {
        const { result } = renderHook(() =>
            usePlannerState(
                makeTreeData(),
                makeSnapshot({
                    className: 'Witch',
                    ascendId: 'Infernalist',
                    allocated: [100],
                }),
                { mode: 'edit', slug: 'abc123' },
            ),
        );

        // The editor is the author's own build: pickers stay usable (no import
        // lock) and the just-loaded tree matches its saved copy.
        expect(result.current.imported).toBe(false);
        expect(result.current.dirty).toBe(false);

        act(() => {
            result.current.applyAllocation({
                classId: 1,
                ascendId: 'Infernalist',
                allocated: [100, 101],
            });
        });

        expect(result.current.dirty).toBe(true);
    });

    it('marks the tree clean again after a successful update', () => {
        routerMock.put.mockImplementation((_url, _payload, options) => {
            options.onSuccess({ props: { savedVersion: 'v2' } });
            options.onFinish();
        });

        const { result } = renderHook(() =>
            usePlannerState(
                makeTreeData(),
                makeSnapshot({
                    className: 'Witch',
                    ascendId: null,
                    allocated: [100],
                }),
                { mode: 'edit', slug: 'abc123' },
            ),
        );

        act(() => {
            result.current.applyAllocation({
                classId: 1,
                allocated: [100, 101],
            });
        });
        act(() => {
            result.current.save();
        });

        expect(result.current.dirty).toBe(false);
        expect(result.current.saved).toBe(true);
        expect(result.current.saving).toBe(false);
        expect(umamiTrack).toHaveBeenCalledExactlyOnceWith(
            'tree-update',
            undefined,
        );
    });

    it('surfaces the first validation message when a save fails', () => {
        routerMock.post.mockImplementation((_url, _payload, options) => {
            options.onError({ allocated: 'That node does not exist.' });
            options.onFinish();
        });

        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => {
            result.current.applyAllocation({ classId: 0, allocated: [100] });
        });
        act(() => {
            result.current.save();
        });

        expect(result.current.saveError).toBe('That node does not exist.');
        expect(result.current.saving).toBe(false);
    });

    it('does not save while a request is already in flight', () => {
        // post never calls onFinish, so the first save stays in flight.
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        act(() => {
            result.current.applyAllocation({ classId: 0, allocated: [100] });
        });
        act(() => {
            result.current.save();
        });
        act(() => {
            result.current.save();
        });

        expect(routerMock.post).toHaveBeenCalledTimes(1);
    });

    it('does not save an empty planner', () => {
        const { result } = renderHook(() => usePlannerState(makeTreeData()));

        expect(result.current.canSave).toBe(false);

        act(() => {
            result.current.save();
        });

        expect(routerMock.post).not.toHaveBeenCalled();
        expect(routerMock.put).not.toHaveBeenCalled();
    });

    it('keeps the live allocation when the editor props arrive after a first save', () => {
        // After the create POST the server redirects into edit mode; the same
        // component re-renders with the saved build as initialBuild. The live
        // allocation must not be overwritten (no canvas reframe), and it counts
        // as the saved copy.
        const initialProps: {
            build: Parameters<typeof usePlannerState>[1];
            options: Parameters<typeof usePlannerState>[2];
        } = { build: null, options: { mode: 'create', slug: null } };

        const { result, rerender } = renderHook(
            ({ build, options }) =>
                usePlannerState(makeTreeData(), build, options),
            { initialProps },
        );

        act(() => {
            result.current.applyAllocation({ classId: 0, allocated: [100] });
        });
        const liveAllocation = result.current.allocation;
        const frameBefore = result.current.frameToken;

        rerender({
            build: makeSnapshot({
                className: 'Warrior',
                ascendId: null,
                allocated: [100],
            }),
            options: { mode: 'edit', slug: 'abc123' },
        });

        expect(result.current.allocation).toBe(liveAllocation);
        expect(result.current.frameToken).toBe(frameBefore);
        expect(result.current.dirty).toBe(false);
    });

    it('keeps the picked class across the first-save redirect', () => {
        // Before the save the class comes from the derived default (nothing was
        // explicitly picked); once initialBuild appears that default yields to
        // it, so the transition must pin the class - otherwise the picker falls
        // back to "Choose a class" and the canvas centre goes blank.
        const initialProps: {
            build: Parameters<typeof usePlannerState>[1];
            options: Parameters<typeof usePlannerState>[2];
        } = { build: null, options: { mode: 'create', slug: null } };

        const { result, rerender } = renderHook(
            ({ build, options }) =>
                usePlannerState(makeTreeData(), build, options),
            { initialProps },
        );

        expect(result.current.classId).toBe(0);

        act(() => {
            result.current.applyAllocation({ classId: 0, allocated: [100] });
        });

        rerender({
            build: makeSnapshot({
                className: 'Warrior',
                ascendId: null,
                allocated: [100],
            }),
            options: { mode: 'edit', slug: 'abc123' },
        });

        expect(result.current.classId).toBe(0);
    });

    it('wipes the build when the editor navigates back to the blank planner', () => {
        // A delete redirects to /tree on this same component: every trace of the
        // dead build must leave with it, or it would keep haunting the canvas.
        const initialProps: {
            build: Parameters<typeof usePlannerState>[1];
            options: Parameters<typeof usePlannerState>[2];
        } = {
            build: makeSnapshot({
                className: 'Witch',
                ascendId: null,
                allocated: [100],
            }),
            options: { mode: 'edit', slug: 'abc123' },
        };

        const { result, rerender } = renderHook(
            ({ build, options }) =>
                usePlannerState(makeTreeData(), build, options),
            { initialProps },
        );

        expect(result.current.allocation?.allocated).toEqual([100]);

        rerender({
            build: null,
            options: { mode: 'create', slug: null },
        });

        expect(result.current.allocation).toBeNull();
        // Back to the blank planner's derived default class.
        expect(result.current.classId).toBe(0);
        expect(result.current.ascendancy).toBeNull();
        expect(result.current.imported).toBe(false);
    });

    describe('autosaved draft', () => {
        const edited = {
            classId: 0,
            ascendId: 'Titan',
            allocated: [100, 101, 200],
        };

        it('restores the clicked paths after a refresh', () => {
            const first = renderHook(() => usePlannerState(makeTreeData()));

            act(() => {
                first.result.current.selectBuild(
                    first.result.current.classId!,
                    'Titan',
                );
            });
            act(() => {
                first.result.current.applyAllocation(edited);
            });
            first.unmount();

            const { result } = renderHook(() =>
                usePlannerState(makeTreeData()),
            );

            expect(result.current.allocation).toEqual(edited);
            expect(result.current.classId).toBe(0);
            expect(result.current.ascendancy).toBe('Titan');
        });

        /** The editor of a saved tree and the blank page its delete leads to. */
        const deleteAfterLeaving = (left: typeof edited) => {
            const blank = renderHook(() => usePlannerState(makeTreeData()));
            act(() => blank.result.current.applyAllocation(left));
            blank.unmount();

            const initialProps: {
                build: Parameters<typeof usePlannerState>[1];
                options: Parameters<typeof usePlannerState>[2];
            } = {
                build: makeSnapshot({
                    className: 'Warrior',
                    ascendId: 'Titan',
                    allocated: [100, 101, 200],
                }),
                options: { mode: 'edit', slug: 'abc123' },
            };
            const hook = renderHook(
                ({ build, options }) =>
                    usePlannerState(makeTreeData(), build, options),
                { initialProps },
            );
            hook.rerender({
                build: null,
                options: { mode: 'create', slug: null },
            });

            return hook.result;
        };

        it('does not bring back the deleted tree it was made of', () => {
            const result = deleteAfterLeaving(edited);

            expect(result.current.allocation).toBeNull();
            expect(result.current.decision).toBeNull();
        });

        it('of another tree is asked about after a delete', () => {
            const result = deleteAfterLeaving({ ...edited, allocated: [100] });

            expect(result.current.allocation).toBeNull();
            expect(result.current.decision?.isUnsaved).toBe(true);

            act(() => result.current.decision?.openDraft());
            expect(result.current.allocation?.allocated).toEqual([100]);
        });

        it('is gone after the Clear button', () => {
            const first = renderHook(() => usePlannerState(makeTreeData()));

            act(() => {
                first.result.current.applyAllocation(edited);
            });
            act(() => {
                first.result.current.clearBuild();
            });
            first.unmount();

            const { result } = renderHook(() =>
                usePlannerState(makeTreeData()),
            );

            expect(result.current.allocation).toBeNull();
        });

        it('keeps a class switch, which starts the tree over', () => {
            const first = renderHook(() => usePlannerState(makeTreeData()));

            act(() => {
                first.result.current.applyAllocation(edited);
            });
            act(() => {
                first.result.current.selectBuild(1, null);
            });
            first.unmount();

            const { result } = renderHook(() =>
                usePlannerState(makeTreeData()),
            );

            expect(result.current.classId).toBe(1);
            expect(result.current.allocation).toEqual({
                classId: 1,
                allocated: [],
            });
        });

        it('is dropped when written on another game era', () => {
            window.localStorage.setItem(
                'tree-draft:new',
                JSON.stringify({
                    gameEra: '0.4',
                    classId: 0,
                    ascendancy: null,
                    imported: false,
                    allocation: edited,
                }),
            );

            const { result } = renderHook(() =>
                usePlannerState(makeTreeData()),
            );

            expect(result.current.allocation).toBeNull();
        });

        it('never overrides a shared build the page is seeded with', () => {
            const first = renderHook(() => usePlannerState(makeTreeData()));

            act(() => {
                first.result.current.applyAllocation(edited);
            });
            first.unmount();

            const { result } = renderHook(() =>
                usePlannerState(
                    makeTreeData(),
                    makeSnapshot({
                        className: 'Witch',
                        ascendId: null,
                        allocated: [100],
                    }),
                ),
            );

            expect(result.current.allocation?.allocated).toEqual([100]);
        });

        it("saving a shared build leaves the blank planner's draft alone", () => {
            routerMock.post.mockImplementation((_url, _payload, options) => {
                options.onSuccess({ props: { savedVersion: 'v2' } });
                options.onFinish();
            });
            const blank = renderHook(() => usePlannerState(makeTreeData()));

            act(() => {
                blank.result.current.applyAllocation(edited);
            });
            blank.unmount();

            const shared = renderHook(() =>
                usePlannerState(
                    makeTreeData(),
                    makeSnapshot({
                        className: 'Witch',
                        ascendId: null,
                        allocated: [100],
                    }),
                ),
            );

            act(() => {
                shared.result.current.save();
            });
            shared.unmount();

            const { result } = renderHook(() =>
                usePlannerState(makeTreeData()),
            );

            expect(result.current.allocation).toEqual(edited);
        });

        it('takes the draft back on the blank planner reached from a shared build', () => {
            const blank = renderHook(() => usePlannerState(makeTreeData()));

            act(() => {
                blank.result.current.applyAllocation(edited);
            });
            blank.unmount();

            const { result, rerender } = renderHook(
                ({ build }: { build: TreeSnapshot | null }) =>
                    usePlannerState(makeTreeData(), build),
                {
                    initialProps: {
                        build: makeSnapshot({
                            className: 'Witch',
                            ascendId: null,
                            allocated: [100],
                        }),
                    } as { build: TreeSnapshot | null },
                },
            );

            expect(result.current.allocation?.allocated).toEqual([100]);

            rerender({ build: null });

            expect(result.current.allocation).toEqual(edited);
            expect(
                JSON.parse(
                    window.localStorage.getItem('tree-draft:new') ?? 'null',
                )?.allocation,
            ).toEqual(edited);
        });

        it('starts the blank planner clean when it is reached from a shared build and no draft exists', () => {
            const { result, rerender } = renderHook(
                ({ build }: { build: TreeSnapshot | null }) =>
                    usePlannerState(makeTreeData(), build),
                {
                    initialProps: {
                        build: makeSnapshot({
                            className: 'Witch',
                            ascendId: null,
                            allocated: [100],
                        }),
                    } as { build: TreeSnapshot | null },
                },
            );

            expect(result.current.imported).toBe(true);

            rerender({ build: null });

            expect(result.current.allocation).toBeNull();
            expect(result.current.imported).toBe(false);
            expect(window.localStorage.getItem('tree-draft:new')).toBeNull();
        });

        it('keeps a saved shared build on screen in the editor the save leads to', () => {
            routerMock.post.mockImplementation((_url, _payload, options) => {
                options.onSuccess({ props: { savedVersion: 'v2' } });
                options.onFinish();
            });
            const shared = makeSnapshot({
                className: 'Witch',
                ascendId: null,
                allocated: [100],
            });
            const { result, rerender } = renderHook(
                ({
                    build,
                    options,
                }: {
                    build: TreeSnapshot | null;
                    options: Parameters<typeof usePlannerState>[2];
                }) => usePlannerState(makeTreeData(), build, options),
                {
                    initialProps: {
                        build: shared,
                        options: { mode: 'create', slug: null },
                    } as {
                        build: TreeSnapshot | null;
                        options: Parameters<typeof usePlannerState>[2];
                    },
                },
            );

            act(() => {
                result.current.save();
            });
            rerender({
                build: shared,
                options: { mode: 'edit', slug: 'abc123' },
            });

            expect(result.current.allocation?.allocated).toEqual([100]);
            expect(result.current.classId).toBe(1);
            expect(result.current.dirty).toBe(false);
        });

        it('keeps the blank draft empty when nodes are clicked while the first save settles', () => {
            let finish = () => {};
            routerMock.post.mockImplementation((_url, _payload, options) => {
                options.onSuccess({ props: { savedVersion: 'v2' } });
                finish = options.onFinish;
            });
            const { result } = renderHook(() =>
                usePlannerState(makeTreeData()),
            );

            act(() => {
                result.current.applyAllocation(edited);
            });
            act(() => {
                result.current.save();
            });
            // Still on the create page: Inertia has not rendered the editor yet.
            act(() => {
                result.current.applyAllocation({
                    ...edited,
                    allocated: [100, 101],
                });
            });
            act(() => {
                finish();
            });

            expect(window.localStorage.getItem('tree-draft:new')).toBeNull();
        });

        it("keeps the editor's unsaved edits apart per tree, and drops them once saved", () => {
            routerMock.put.mockImplementation((_url, _payload, options) => {
                options.onSuccess({ props: { savedVersion: 'v2' } });
                options.onFinish();
            });
            const seed = makeSnapshot({
                className: 'Witch',
                ascendId: null,
                allocated: [100],
            });
            const editor = () =>
                renderHook(() =>
                    usePlannerState(makeTreeData(), seed, {
                        mode: 'edit',
                        slug: 'abc123',
                    }),
                );

            const first = editor();

            act(() => {
                first.result.current.applyAllocation({
                    classId: 1,
                    allocated: [100, 101],
                });
            });
            first.unmount();

            const second = editor();

            expect(second.result.current.allocation?.allocated).toEqual([
                100, 101,
            ]);
            expect(second.result.current.dirty).toBe(true);

            act(() => {
                second.result.current.save();
            });
            second.unmount();

            const third = editor();

            expect(third.result.current.allocation?.allocated).toEqual([100]);
            expect(third.result.current.dirty).toBe(false);
        });

        describe('against a saved copy that moved on', () => {
            const DRAFT_KEY = 'tree-draft:abc123';
            const edits = { classId: 1, allocated: [100, 101] };

            const openEditor = (allocated: number[], savedVersion: string) =>
                renderHook(() =>
                    usePlannerState(
                        makeTreeData(),
                        makeSnapshot({
                            className: 'Witch',
                            ascendId: null,
                            allocated,
                        }),
                        { mode: 'edit', slug: 'abc123', savedVersion },
                    ),
                );

            const leaveEdits = () => {
                const first = openEditor([100], 'v1');

                act(() => {
                    first.result.current.applyAllocation(edits);
                });
                first.unmount();
            };

            it('asks which version to open and keeps the draft until answered', () => {
                leaveEdits();

                const { result } = openEditor([100, 1], 'v2');

                expect(result.current.decision).not.toBeNull();
                expect(result.current.allocation?.allocated).toEqual([100, 1]);
                expect(window.localStorage.getItem(DRAFT_KEY)).not.toBeNull();
            });

            it('drops a draft that was saved without its editor hearing of it', () => {
                const first = openEditor([100], 'v1');

                act(() => {
                    // As an import leaves it, with the class by name too.
                    first.result.current.applyAllocation({
                        ...edits,
                        className: 'Witch',
                    } as typeof edits);
                });
                first.unmount();

                const { result } = openEditor(edits.allocated, 'v2');

                expect(result.current.decision).toBeNull();
                expect(result.current.dirty).toBe(false);
                expect(window.localStorage.getItem(DRAFT_KEY)).toBeNull();
            });

            it('opens the draft, which is not asked about again', () => {
                leaveEdits();

                const second = openEditor([100, 1], 'v2');

                act(() => {
                    second.result.current.decision?.openDraft();
                });

                expect(second.result.current.allocation).toEqual(edits);
                expect(second.result.current.dirty).toBe(true);
                second.unmount();

                const { result } = openEditor([100, 1], 'v2');

                expect(result.current.decision).toBeNull();
                expect(result.current.allocation).toEqual(edits);
            });

            it('opens the saved tree and drops the draft', () => {
                leaveEdits();

                const { result } = openEditor([100, 1], 'v2');

                act(() => {
                    result.current.decision?.openSaved();
                });

                expect(result.current.decision).toBeNull();
                expect(result.current.dirty).toBe(false);
                expect(window.localStorage.getItem(DRAFT_KEY)).toBeNull();
            });

            it('asks about a draft from before drafts named their version', () => {
                window.localStorage.setItem(
                    DRAFT_KEY,
                    JSON.stringify({
                        gameEra: '0.5',
                        classId: 1,
                        ascendancy: null,
                        imported: false,
                        allocation: edits,
                    }),
                );

                expect(
                    openEditor([100], 'v1').result.current.decision,
                ).not.toBeNull();
            });

            it('takes the version a save stored as the start of later edits', () => {
                routerMock.put.mockImplementation((_url, _payload, options) => {
                    options.onSuccess({ props: { savedVersion: 'v2' } });
                    options.onFinish();
                });

                const { result } = openEditor([100], 'v1');

                act(() => {
                    result.current.applyAllocation(edits);
                });
                act(() => {
                    result.current.save();
                });
                act(() => {
                    result.current.applyAllocation({ ...edits });
                });

                expect(
                    JSON.parse(window.localStorage.getItem(DRAFT_KEY) ?? 'null')
                        ?.basedOn,
                ).toBe('v2');
            });
        });
    });
});
