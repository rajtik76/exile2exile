import type { BuildAllocation, TreeData } from '@poe2-toolkit/tree-core';
import { memo, useMemo } from 'react';
import LazyMount from '@/components/LazyMount';
import ClassMedallion from '@/components/passive-tree/ClassMedallion';
import PassiveTreeView from '@/components/passive-tree/PassiveTreeView';
import { useTreeJewels } from '@/components/planner/useTreeJewels';
import { resolveAscendancyName, resolveClassId } from '@/lib/classCatalog';
import { TREE_VERSION } from '@/lib/tree-scene';
import { useTreeData } from '@/lib/useTreeData';
import type { PlanBuild } from '@/types/planner';
import type { TreeAllocation } from '@/types/tree';

/**
 * The frame's height, shared by the canvas and the placeholder that stands in for it: fixed,
 * but as tall as the column beside it where there is one (`Panel`'s `aside`) and it is taller.
 */
const FRAME = 'h-[560px] lg:h-full lg:min-h-[560px]';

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
    /** The passives quests granted in the phase, and what a click on one makes of them. */
    questRewards?: number[];
    onQuestRewardsChange?: (questRewards: number[]) => void;
    /**
     * Fired whenever the tree enters or leaves fullscreen. The page wraps this
     * component in its own `.planner-reading` stacking context (`relative z-10`,
     * to sit above the class-portrait backdrop) - that context traps the tree's
     * fullscreen stage's `z-[120]` inside it no matter how high the number is.
     * The page raises the context itself for the duration, over its phase
     * switcher, and hides `SectionNav`: there's nothing to scroll to while the
     * tree fills the screen (see `pages/planner/show.tsx` / `edit.tsx`).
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
            className="lg:h-full"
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
    questRewards,
    onQuestRewardsChange,
    onFullscreenChange,
}: PlannerTreeProps) {
    const { data } = useTreeData();
    const { jewelEditing, jewelEditor } = useTreeJewels({
        data,
        allocated: allocation.allocated,
        jewels: allocation.jewels,
        onChange: (jewels) =>
            data && onAllocationChange?.({ ...allocation, jewels }, data),
    });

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

    const clearTree = (): void => {
        handleAllocationChange({ allocated: [], treeVersion: TREE_VERSION });
        onQuestRewardsChange?.([]);
    };

    return (
        <div
            className={`planner-tree-frame ${FRAME} overflow-clip border border-pewter-900`}
        >
            <PassiveTreeView
                editable={editable}
                classId={classId}
                ascendancy={ascendancy}
                allocation={buildAllocation}
                showSearch
                showPointsCounter
                onAllocationChange={handleAllocationChange}
                questRewards={questRewards}
                onQuestRewardsChange={onQuestRewardsChange}
                jewelEditing={jewelEditing}
                onClearBuild={clearTree}
                onFullscreenChange={onFullscreenChange}
                hub={
                    <ClassMedallion
                        className={build.className}
                        ascendancy={build.ascendId}
                    />
                }
                className="h-full"
            />
            {editable && jewelEditor}
        </div>
    );
}

/**
 * Memoised: while the author types a title or notes field the whole page re-renders,
 * but this tree's props (build, allocation, the stable handler) don't change - so it
 * skips rendering entirely and the PIXI canvas stays untouched.
 */
export default memo(PlannerTree);
