import type {
    BuildAllocation,
    TreeData,
    TreeNode,
} from '@poe2-toolkit/tree-core';
import { memo, useMemo, useState } from 'react';
import LazyMount from '@/components/LazyMount';
import PassiveTreeView from '@/components/passive-tree/PassiveTreeView';
import TreeJewelEditor from '@/components/planner/TreeJewelEditor';
import { resolveAscendancyName, resolveClassId } from '@/lib/classCatalog';
import { useTreeData } from '@/lib/useTreeData';
import type { PlanBuild } from '@/types/planner';
import type { TreeAllocation, TreeJewel } from '@/types/tree';

/** Fixed frame height, shared by the canvas and the placeholder that stands in for it. */
const FRAME = 'h-[560px]';

/** Whether a jewel socket is a Sinister one: the extract's flag, which tree-core does not type. */
const isSinisterSocket = (node: TreeNode | undefined): boolean =>
    (node as { sinister?: boolean } | undefined)?.sinister === true;

interface PlannerTreeProps {
    build: PlanBuild;
    allocation: TreeAllocation;
    editable: boolean;
    /**
     * Receives the edited allocation plus the tree it was resolved against, so a caller
     * can reconcile derived state (e.g. the notable-priority list) without loading the
     * tree itself - only this component ever holds it.
     */
    onAllocationChange?: (
        allocation: TreeAllocation,
        treeData: TreeData,
    ) => void;
    /**
     * Fired whenever the tree enters or leaves fullscreen. The page wraps this
     * component in its own `.planner-reading` stacking context (`relative z-10`,
     * to sit above the class-portrait backdrop) - that context traps the tree's
     * fullscreen stage's `z-[120]` inside it no matter how high the number is,
     * so `ScrollToTop`'s own root-level z-index could still render on top of a
     * "fullscreen" tree. The page uses this to hide `ScrollToTop` for the
     * duration instead - there's nothing to scroll to while the tree fills the
     * screen anyway (see `pages/planner/show.tsx` / `edit.tsx`).
     */
    onFullscreenChange?: (fullscreen: boolean) => void;
}

/**
 * The planner's visual passive tree: a bounded, controlled {@link PassiveTreeView}
 * for the active phase. Class/ascendancy live on the plan build and are picked at the
 * top of the page (see {@link BuildClassGallery}); this only draws the allocation and
 * reports node edits back through {@link PlannerTreeProps.onAllocationChange}.
 *
 * Nothing here touches the network until the frame nears the viewport. The tree sits
 * far below the fold on both planner pages and costs ~450 kB of data plus ~3 MB of
 * sprite atlases, so {@link useTreeData} is deliberately called by the inner canvas
 * only - a page that renders this must not hold that hook itself, or the download
 * starts on mount again and this defer buys nothing.
 */
function PlannerTree(props: PlannerTreeProps) {
    return (
        <LazyMount
            fallback={
                // A textless skeleton on purpose: the panel this sits in is already
                // titled "Passive tree" (see SECTION_META), so a label here would just
                // say it twice. Keeps the canvas's exact height, so nothing shifts when
                // the real tree replaces it.
                <div
                    className={`${FRAME} w-full animate-pulse border border-pewter-900 bg-void/50`}
                />
            }
        >
            <PlannerTreeCanvas {...props} />
        </LazyMount>
    );
}

/** The tree itself, mounted only once {@link PlannerTree}'s frame nears the viewport. */
function PlannerTreeCanvas({
    build,
    allocation,
    editable,
    onAllocationChange,
    onFullscreenChange,
}: PlannerTreeProps) {
    const { data } = useTreeData();
    const [jewelSocket, setJewelSocket] = useState<number | null>(null);

    const classId = useMemo(
        () =>
            data && build.className
                ? resolveClassId(data, build.className)
                : null,
        [data, build.className],
    );

    // The renderer keys ascendancy nodes by display name; the build may store the
    // GGG internal id instead (PoB imports), so resolve before handing it over.
    const ascendancy = useMemo(
        () =>
            data
                ? resolveAscendancyName(data, build.className, build.ascendId)
                : null,
        [data, build.className, build.ascendId],
    );

    // Memoised for a stable reference across unrelated edits (typing the title or a
    // notes field re-renders this component). PassiveTreeView rebuilds the whole tree
    // scene whenever this object's identity changes, so a fresh object per render would
    // run buildScene on every keystroke - the source of the typing stutter.
    const buildAllocation = useMemo<BuildAllocation>(
        () => ({
            classId: classId ?? 0,
            ascendId: ascendancy ?? undefined,
            allocated: allocation.allocated,
            attributeChoices: allocation.attributeChoices,
            weaponSets: allocation.weaponSets,
            variantChoices: allocation.variantChoices,
            jewels: allocation.jewels as BuildAllocation['jewels'],
            treeVersion: allocation.treeVersion ?? undefined,
        }),
        [classId, ascendancy, allocation],
    );

    if (!data) {
        return (
            <div
                className={`pl-text-sm flex ${FRAME} items-center justify-center border border-pewter-900 bg-void/50 text-mist`}
            >
                Loading passive tree…
            </div>
        );
    }

    if (classId === null) {
        return (
            <div
                className={`pl-text-sm flex ${FRAME} items-center justify-center border border-pewter-900 bg-void/50 text-mist`}
            >
                {editable
                    ? 'Pick a class at the top to start the tree.'
                    : 'No tree for this build.'}
            </div>
        );
    }

    // Narrowed past the guards above, so the tree handed to the caller alongside an
    // edit is always the one that edit was resolved against.
    const treeData = data;

    const handleAllocationChange = (next: BuildAllocation): void => {
        onAllocationChange?.(
            {
                allocated: next.allocated,
                attributeChoices: next.attributeChoices ?? {},
                weaponSets: next.weaponSets ?? {},
                variantChoices: next.variantChoices ?? {},
                jewels: (next.jewels ?? {}) as TreeAllocation['jewels'],
                treeVersion: next.treeVersion ?? null,
            },
            treeData,
        );
    };

    const setJewel = (socket: number, jewel: TreeJewel | null): void => {
        const jewels = { ...allocation.jewels };

        if (jewel) {
            jewels[socket] = jewel;
        } else {
            delete jewels[socket];
        }

        onAllocationChange?.({ ...allocation, jewels }, treeData);
    };

    return (
        <div
            className={`planner-tree-frame ${FRAME} overflow-hidden border border-pewter-900`}
        >
            <PassiveTreeView
                editable={editable}
                classId={classId}
                ascendancy={ascendancy}
                allocation={buildAllocation}
                showSearch
                showPointsCounter
                onAllocationChange={handleAllocationChange}
                jewelEditing={{
                    onEdit: setJewelSocket,
                    onRemove: (socket) => setJewel(socket, null),
                }}
                onFullscreenChange={onFullscreenChange}
                className="h-full"
            />
            {editable && jewelSocket !== null && (
                <TreeJewelEditor
                    key={jewelSocket}
                    jewel={allocation.jewels[jewelSocket]}
                    others={allocation.allocated.flatMap((node) =>
                        node !== jewelSocket && allocation.jewels[node]
                            ? [allocation.jewels[node]]
                            : [],
                    )}
                    basesOnly={isSinisterSocket(data.nodes[jewelSocket])}
                    onSave={(jewel) => setJewel(jewelSocket, jewel)}
                    onClose={() => setJewelSocket(null)}
                />
            )}
        </div>
    );
}

/**
 * Memoised: while the author types a title or notes field the whole page re-renders,
 * but this tree's props (build, allocation, the stable handler) don't change - so it
 * skips rendering entirely and the PIXI canvas stays untouched.
 */
export default memo(PlannerTree);
