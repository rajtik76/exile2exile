import type { RequestPayload } from '@inertiajs/core';
import { router, useHttp } from '@inertiajs/react';
import {
    clearAscendancyAllocation,
    freshAllocation,
    isPlayableClass,
} from '@poe2-toolkit/tree-core';
import type {
    BuildAllocation,
    ClassDef,
    TreeData,
} from '@poe2-toolkit/tree-core';
import { useEffect, useMemo, useState } from 'react';
import type { DraftDecision } from '@/components/planner/DraftChoice';
import { track } from '@/lib/analytics';
import { resolveClassId } from '@/lib/classCatalog';
import { useLoadedGameData } from '@/lib/gameEra';
import { isNumberArray, isRecord } from '@/lib/guards';
import { draftStanding, sameContent, savedVersionOf } from '@/lib/localDraft';
import type { SavedPage } from '@/lib/localDraft';
import { isPobbinLink } from '@/lib/pobCode';
import { noteSavingDraft } from '@/lib/savedDraft';
import { TREE_VERSION } from '@/lib/tree-scene';
import {
    clearTreeDraft,
    loadTreeDraft,
    saveTreeDraft,
    treeDraftKeyFor,
} from '@/lib/treeDraft';
import type { TreeDraft } from '@/lib/treeDraft';
import { jewelReplacer, namedJewels, upgradedJewels } from '@/lib/upgradeDraft';
import shared from '@/routes/shared';
import type { PlannedTree, TreeSnapshot } from '@/types/tree';

/**
 * The planner's build state, lifted out of {@link PassiveTreeView} so the page
 * can own it: the active class, ascendancy and allocation, plus the class /
 * ascendancy pickers and the Path of Building importer that drive them. The
 * tree component is now controlled - it draws this state and reports node edits
 * back through {@link applyAllocation}, but never holds the build itself.
 *
 * Node-click editing (and the 123-point budget it enforces) stays in the
 * component, on the canvas where it happens; this hook owns everything the
 * surrounding chrome touches.
 *
 * Saving mirrors the build planner's guest model: a first save POSTs the tree
 * and the server redirects into /t/{slug}/edit holding the freshly minted edit
 * token; later saves PUT the same slug from the unlocked editor.
 *
 * Like the build planner, the build in progress is autosaved to localStorage, so
 * a refresh never loses the clicked paths: only the Clear button and a class
 * switch reset it. A page seeded with a shared build (/tree?from=, a conversion)
 * shows that build instead and keeps no draft.
 */
export interface PlannerState {
    allocation: PlannedTree | null;
    classId: number | null;
    ascendancy: string | null;
    /** True once a build is imported: its class and ascendancy are then locked. */
    imported: boolean;
    /** Playable classes (legacy class entries with no ascendancies are dropped). */
    classes: ClassDef[];
    /** Bumped after an import so the canvas frames the freshly loaded allocation. */
    frameToken: number;
    /** PoB import field. */
    code: string;
    setCode: (value: string) => void;
    loading: boolean;
    buildError: string | null;
    /** Another class starts the tree anew, quest rewards aside; another ascendancy drops only the last one's passives. */
    selectBuild: (classId: number, ascendancy: string | null) => void;
    loadBuild: (onLoaded?: () => void) => void;
    /** Drops an import still running, so its answer cannot replace the tree. */
    cancelLoad: () => void;
    clearBuild: () => void;
    /** Store an allocation the controlled component emitted from a node edit; the quest rewards stay. */
    applyAllocation: (next: BuildAllocation) => void;
    /** Store the quest rewards the controlled component emitted; the allocation stays. */
    applyQuestRewards: (next: number[]) => void;
    /** True once there is a class and an allocation worth saving. */
    canSave: boolean;
    /** True while the tree differs from its last saved copy (always true unsaved). */
    dirty: boolean;
    /** A save request is in flight. */
    saving: boolean;
    /** Flashes true for a moment after a successful update. */
    saved: boolean;
    saveError: string | null;
    /**
     * Persist the tree: a first save creates the build and the server redirects
     * to its edit page (minting the public link and edit token); from the edit
     * page it updates the saved build in place.
     */
    save: () => void;
    /** The tree on screen as the server takes it; null while it is empty. */
    snapshot: TreeSnapshot | null;
    /** Set while the author has to choose between the draft and the saved copy. */
    decision: DraftDecision | null;
}

/** A tree the server sent, as the allocation the planner edits. */
function allocationOf(data: TreeData, build: TreeSnapshot): PlannedTree {
    return {
        classId: resolveClassId(data, build.className) ?? undefined,
        ascendId: build.ascendId ?? undefined,
        allocated: build.allocated,
        attributeChoices: build.attributeChoices,
        weaponSets: build.weaponSets,
        variantChoices: build.variantChoices,
        jewels: build.jewels,
        treeVersion: build.treeVersion ?? undefined,
        questRewards: build.questRewards ?? [],
    };
}

/** The part of an allocation a save keeps; an imported one carries more. */
function savedPart({
    classId,
    ascendId,
    allocated,
    attributeChoices,
    weaponSets,
    variantChoices,
    jewels,
    treeVersion,
    questRewards = [],
}: PlannedTree): PlannedTree {
    return {
        classId,
        ascendId,
        allocated,
        attributeChoices,
        weaponSets,
        variantChoices,
        jewels,
        treeVersion,
        questRewards,
    };
}

/** The tree as the server takes it, to save or to export. */
function snapshotOf(
    className: string,
    allocation: PlannedTree,
    gamePatch: string | null,
): TreeSnapshot & { gamePatch: string | null } {
    return {
        className,
        ascendId: allocation.ascendId ?? null,
        allocated: allocation.allocated,
        attributeChoices: allocation.attributeChoices ?? {},
        weaponSets: allocation.weaponSets ?? {},
        variantChoices: allocation.variantChoices ?? {},
        jewels: allocation.jewels ?? {},
        treeVersion: allocation.treeVersion ?? null,
        questRewards: allocation.questRewards ?? [],
        // The patch this tree was loaded with, so a save from a tab opened
        // before the data moved to a new era is refused, not mis-stamped.
        gamePatch,
    };
}

export function usePlannerState(
    data: TreeData | null,
    initialBuild: TreeSnapshot | null = null,
    options: {
        mode?: 'create' | 'edit';
        slug?: string | null;
        /** Names the saved copy in `initialBuild`, null for a tree not saved yet. */
        savedVersion?: string | null;
        /** Off when the seed's class or ascendancy has to be picked again. */
        lockSeed?: boolean;
    } = {},
): PlannerState {
    const mode = options.mode ?? 'create';
    const slug = options.slug ?? null;
    const savedVersion = options.savedVersion ?? null;
    const lockSeed = options.lockSeed ?? true;

    const [allocation, setAllocation] = useState<PlannedTree | null>(null);
    const [selectedClassId, setSelectedClassId] = useState<number | null>(null);
    const [ascendancy, setAscendancy] = useState<string | null>(null);
    const [imported, setImported] = useState(false);
    const [frameToken, setFrameToken] = useState(0);
    const [buildError, setBuildError] = useState<string | null>(null);
    // The allocation as last persisted, compared by reference: any node edit
    // produces a new allocation object, so identity alone tells us the tree on
    // screen has drifted from its saved copy.
    const [lastSaved, setLastSaved] = useState<PlannedTree | null>(null);
    const [saving, setSaving] = useState(false);
    const { patch: gamePatch, era: gameEra } = useLoadedGameData();
    const [saved, setSaved] = useState(false);
    const [saveError, setSaveError] = useState<string | null>(null);
    // A first save moved this build to its own editor: the blank /tree's draft
    // must stay empty however the page swap and the save callbacks interleave.
    const [movedToEditor, setMovedToEditor] = useState(false);

    const buildForm = useHttp({ code: '' });

    // Playable classes only (tree-core's rule): GGG's export can carry PoE1
    // placeholder classes, which must not appear in the picker or be the default.
    const classes = useMemo(
        () => (data?.classes ?? []).filter(isPlayableClass),
        [data],
    );

    // The active class id, derived rather than stored so the first-class default
    // needs no effect: until the user (or an import/share seed) picks one, fall
    // back to the first playable class - except when seeding a shared build, which
    // resolves its own class below.
    const classId =
        selectedClassId ?? (initialBuild ? null : (classes[0]?.id ?? null));

    // Which page (create, or a build's editor) the seed below already ran for.
    // Keying it this way lets a navigation to a *different* build's editor seed
    // again on the same mounted component.
    const [seededFor, setSeededFor] = useState<string | null>(null);
    const identity =
        mode === 'edit' && slug !== null ? `edit:${slug}` : 'create';

    // Seed the planner from a server-provided build once the tree data is in:
    // a shared snapshot (/tree?from={slug}) or the editor of a saved tree
    // (/t/{slug}/edit). A snapshot locks class/ascendancy like a PoB import
    // does; the editor keeps them pickable - it IS the author's own build.
    //
    // The seed is skipped when an allocation is already on screen: after a first
    // save the server redirects back into edit mode with the same page component
    // mounted, and overwriting the live allocation with its just-saved copy would
    // only reframe the canvas.
    //
    // A render-phase adjustment, not an effect: React re-renders immediately with the
    // seeded state instead of first painting the unseeded frame.
    if (seededFor !== identity && data && initialBuild) {
        setSeededFor(identity);

        if (allocation === null) {
            const seededAllocation = allocationOf(data, initialBuild);

            setAllocation(seededAllocation);
            setSelectedClassId(seededAllocation.classId ?? null);
            setAscendancy(initialBuild.ascendId ?? null);
            setImported(mode !== 'edit' && lockSeed);
            setFrameToken((token) => token + 1);

            if (mode === 'edit') {
                setLastSaved(seededAllocation);
            }
        }
    }

    // Inertia reuses this page component across navigations, so mode/slug changes
    // arrive as prop changes on live state. React to the transitions with a
    // render-phase state adjustment (not an effect - React re-renders immediately
    // with the fixed state):
    //
    //  - create → edit (the redirect after a first save): the tree on screen IS
    //    the saved copy - adopt it, and pin the picked class so the derived
    //    default (which yields to a present initialBuild) doesn't blank the
    //    pickers and the canvas centre.
    //  - anything → create (a delete, or navigating to the blank /tree): wipe
    //    everything, or the dead build would keep haunting the canvas.
    //  - edit → a different edit: wipe and let the seed take the new build in.
    const [lastIdentity, setLastIdentity] = useState(identity);

    function wipe(): void {
        setAllocation(null);
        setSelectedClassId(null);
        setAscendancy(null);
        setImported(false);
        setLastSaved(null);
        setBuildError(null);
        setSaveError(null);
        setMovedToEditor(false);
    }

    if (identity !== lastIdentity) {
        const cameFromCreate = lastIdentity === 'create';

        setLastIdentity(identity);

        if (identity !== 'create' && cameFromCreate) {
            if (allocation !== null && lastSaved === null) {
                setLastSaved(allocation);
            }

            if (selectedClassId === null && data && initialBuild) {
                setSelectedClassId(
                    resolveClassId(data, initialBuild.className) ?? null,
                );
            }
        } else {
            wipe();
        }
    }

    // Restore the build in progress once the tree data is in - per saved tree in
    // its editor, one shared draft on the blank /tree. Render-phase, like the seed:
    // React re-renders straight away with the restored build. In the editor it
    // overrides the seed, which stays the saved copy, so the edits read as unsaved.
    const draftKey = treeDraftKeyFor(mode === 'edit' ? slug : null);
    const keepsDraft = mode === 'edit' || initialBuild === null;
    const [restoredFor, setRestoredFor] = useState<string | null>(null);
    // The saved version the tree on screen was made from, kept in its draft.
    const [basedOn, setBasedOn] = useState<string | null>(null);
    const [undecided, setUndecided] = useState<TreeDraft | null>(null);
    const [seededPage, setSeededPage] = useState(!keepsDraft);

    // A seeded page neither restores nor writes the draft. The blank /tree reached
    // from it keeps the same mounted page and identity, so the shared build would
    // stay on screen and be autosaved as the author's own: start that page clean
    // and restore its draft afresh. Saving the shared build leads to its editor
    // instead, which adopts the tree on screen as the saved copy (see above).
    if (seededPage === keepsDraft) {
        setSeededPage(!keepsDraft);
        setRestoredFor(null);

        if (keepsDraft && mode === 'create') {
            wipe();
        }
    }

    function restore(draft: TreeDraft): void {
        setAllocation(draft.allocation);
        setSelectedClassId(draft.classId);
        setAscendancy(draft.ascendancy);
        setImported(draft.imported);
        setFrameToken((token) => token + 1);
    }

    if (data && keepsDraft && restoredFor !== draftKey) {
        setRestoredFor(draftKey);
        setBasedOn(savedVersion);

        const draft = loadTreeDraft(draftKey, gameEra, data);
        // Only a delete leads from a tree's editor to a blank tree on the same page.
        const isAfterDelete = restoredFor !== null && mode === 'create';
        const isCopyOfDeleted =
            isAfterDelete &&
            draft?.allocation != null &&
            lastSaved !== null &&
            sameContent(savedPart(draft.allocation), savedPart(lastSaved));
        const standing =
            draft === null || isCopyOfDeleted
                ? 'drop'
                : isAfterDelete
                  ? 'ask'
                  : draftStanding(
                        draft.basedOn,
                        savedVersion,
                        initialBuild !== null &&
                            draft.allocation !== null &&
                            sameContent(
                                savedPart(draft.allocation),
                                allocationOf(data, initialBuild),
                            ),
                    );

        setUndecided(standing === 'ask' ? draft : null);

        if (draft !== null && standing === 'restore') {
            restore(draft);
        }
    }

    // A draft from before bases had ids: its jewels get theirs from the server.
    useEffect(() => {
        const named = namedJewels(allocation?.jewels);

        if (named.length === 0) {
            return;
        }

        void upgradedJewels(named).then((jewels) => {
            if (jewels) {
                const replace = jewelReplacer(named, jewels);

                setAllocation(replace);
                // The saved copy too: the author changed nothing.
                setLastSaved(replace);
            }
        });
    }, [allocation?.jewels]);

    // Autosave every change. A tree with nothing on it, or exactly its saved copy,
    // leaves no draft behind.
    useEffect(() => {
        if (
            !data ||
            !keepsDraft ||
            restoredFor !== draftKey ||
            undecided !== null
        ) {
            return;
        }

        if (
            allocation === null ||
            allocation === lastSaved ||
            (mode === 'create' && movedToEditor)
        ) {
            clearTreeDraft(draftKey);

            return;
        }

        saveTreeDraft(draftKey, {
            gameEra,
            classId,
            ascendancy,
            imported,
            allocation,
            basedOn,
        });
    }, [
        data,
        keepsDraft,
        restoredFor,
        undecided,
        draftKey,
        basedOn,
        allocation,
        lastSaved,
        mode,
        movedToEditor,
        gameEra,
        classId,
        ascendancy,
        imported,
    ]);

    // A node edit or another class leaves what quests granted as it is.
    const keptRewards = allocation?.questRewards?.length
        ? { questRewards: allocation.questRewards }
        : {};

    // Switching ascendancy deactivates the previous ascendancy's nodes; the main
    // tree, attributes and jewels carry through. The allocation always carries
    // the new ascendancy, even picked from none: a replacing one (the Abyssal
    // Lich) only shows its own passives when the scene knows it is active.
    const selectAscendancy = (nextAscendancy: string | null) => {
        if (data && allocation && ascendancy !== nextAscendancy) {
            const mainStart = data.classes.find(
                (cls) => cls.id === allocation.classId,
            )?.startNode;
            const cleared =
                ascendancy && mainStart !== undefined
                    ? clearAscendancyAllocation(
                          data,
                          {
                              allocated: allocation.allocated,
                              weaponSets: allocation.weaponSets ?? {},
                              variantChoices: allocation.variantChoices,
                          },
                          ascendancy,
                          mainStart,
                      )
                    : null;

            setAllocation({
                ...allocation,
                ascendId: nextAscendancy ?? undefined,
                allocated: cleared?.allocated ?? allocation.allocated,
                ...(cleared
                    ? {
                          weaponSets: cleared.weaponSets,
                          variantChoices: cleared.variantChoices,
                      }
                    : {}),
            });
        }

        setAscendancy(nextAscendancy);
    };

    const selectBuild = (
        nextClassId: number,
        nextAscendancy: string | null,
    ) => {
        if (nextClassId === classId) {
            selectAscendancy(nextAscendancy);

            return;
        }

        setSelectedClassId(nextClassId);
        setAscendancy(nextAscendancy);
        // A different class starts from its own root: drop every allocated node
        // (main tree and ascendancy) so nothing carries over. Quests are the same for all.
        setAllocation({
            ...freshAllocation(nextClassId),
            ascendId: nextAscendancy ?? undefined,
            ...keptRewards,
        });
    };

    // The canvas may report a node edit late, from a render older than the last reward taken.
    const applyAllocation = (next: BuildAllocation) =>
        setAllocation((current) => ({
            ...next,
            questRewards: current?.questRewards?.length
                ? current.questRewards
                : undefined,
        }));

    const applyQuestRewards = (questRewards: number[]) => {
        if (classId === null) {
            return;
        }

        setAllocation((current) => ({
            ...(current ?? {
                ...freshAllocation(classId),
                ascendId: ascendancy ?? undefined,
                treeVersion: TREE_VERSION,
            }),
            questRewards,
        }));
    };

    const loadBuild = (onLoaded?: () => void) => {
        if (buildForm.data.code.trim() === '' || buildForm.processing) {
            return;
        }

        setBuildError(null);

        const source = isPobbinLink(buildForm.data.code) ? 'pobbin' : 'code';
        const report = (result: string): void =>
            track('pob-import', { noun: 'tree', source, result });

        const request = buildForm.post('/tree/allocation', {
            onSuccess: (response) => {
                // The fields the planner reads directly must be present and
                // well-typed before the response is adopted as an allocation.
                if (
                    !isRecord(response) ||
                    typeof response.className !== 'string' ||
                    !isNumberArray(response.allocated)
                ) {
                    report('error');
                    setBuildError('Could not load build.');

                    return;
                }

                const alloc = response as unknown as PlannedTree & {
                    className: string;
                };
                // The endpoint sends the class by name (the import's numeric
                // classId is not stable across versions); resolve it to the live
                // GGG id through the catalog before the planner takes it on.
                const resolvedClassId = data
                    ? (resolveClassId(data, alloc.className) ?? undefined)
                    : undefined;
                setAllocation({ ...alloc, classId: resolvedClassId });
                setSelectedClassId(resolvedClassId ?? null);
                setAscendancy(alloc.ascendId ?? null);
                setImported(true);
                setFrameToken((token) => token + 1);
                report('ok');
                onLoaded?.();
            },
            onError: (errors) => {
                report('invalid');
                setBuildError(errors.code ?? 'Could not load build.');
            },
            onHttpException: () => {
                report('error');
                setBuildError('Could not load build.');
            },
            onNetworkError: () => {
                report('network');
                setBuildError('The server could not be reached. Try again.');
            },
        });

        // It rejects as well, on a cancel too: all that matters is handled above.
        void Promise.resolve(request).catch(() => undefined);
    };

    const cancelLoad = () => {
        buildForm.cancel();
        setBuildError(null);
    };

    const clearBuild = () => {
        setAllocation(null);
        setBuildError(null);
        setImported(false);
        buildForm.setData('code', '');
    };

    const className = classes.find((cls) => cls.id === classId)?.name ?? null;
    const canSave = allocation !== null && className !== null;
    const dirty = allocation !== lastSaved;

    const save = () => {
        if (allocation === null || className === null || saving) {
            return;
        }

        // Capture the allocation this save is for: on success it becomes the
        // saved copy, even if the user kept editing while the request ran.
        const savedAllocation = allocation;

        // The typed shape is asserted here once; Inertia's RequestPayload wants
        // index-signature compatibility the toolkit's interfaces can't declare.
        const payload = snapshotOf(
            className,
            savedAllocation,
            gamePatch,
        ) as unknown as RequestPayload;

        setSaveError(null);
        setSaving(true);

        const options = {
            preserveScroll: true,
            onSuccess: (page: SavedPage) => {
                // A first save from the blank /tree moves the build to its own
                // editor (and draft key), so the blank page starts empty again. A
                // shared build saved from /tree?from= never touched that draft.
                if (mode === 'create' && keepsDraft) {
                    setMovedToEditor(true);
                    clearTreeDraft(treeDraftKeyFor(null));
                }

                track(mode === 'edit' ? 'tree-update' : 'tree-create');

                setLastSaved(savedAllocation);
                setBasedOn(savedVersionOf(page));
                setSaved(true);
                window.setTimeout(() => setSaved(false), 2000);
            },
            onError: (errors: Record<string, string>) => {
                setSaveError(
                    Object.values(errors)[0] ??
                        'Could not save the build. Try again.',
                );
            },
            onFinish: () => setSaving(false),
        };

        // A first save creates the row; the server redirects into the edit page
        // holding the fresh edit token. Later saves update the row in place.
        if (mode === 'edit' && slug !== null) {
            router.put(
                shared.update.url({ sharedTree: slug }),
                payload,
                options,
            );
        } else {
            noteSavingDraft(keepsDraft ? draftKey : null);
            router.post(shared.store.url(), payload, options);
        }
    };

    return {
        allocation,
        classId,
        ascendancy,
        imported,
        classes,
        frameToken,
        code: buildForm.data.code,
        setCode: (value) => buildForm.setData('code', value),
        loading: buildForm.processing,
        buildError,
        selectBuild,
        loadBuild,
        cancelLoad,
        clearBuild,
        applyAllocation,
        applyQuestRewards,
        canSave,
        dirty,
        saving,
        saved,
        saveError,
        save,
        snapshot:
            allocation !== null &&
            className !== null &&
            allocation.allocated.length +
                (allocation.questRewards?.length ?? 0) >
                0
                ? snapshotOf(className, allocation, gamePatch)
                : null,
        decision:
            undecided === null
                ? null
                : {
                      openDraft: () => {
                          restore(undecided);
                          setUndecided(null);
                      },
                      openSaved: () => setUndecided(null),
                      isUnsaved: mode === 'create',
                  },
    };
}
