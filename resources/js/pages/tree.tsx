import { Head } from '@inertiajs/react';
import { pointUsage } from '@poe2-toolkit/tree-core';
import type { TreeData } from '@poe2-toolkit/tree-core';
import { useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { PartBoundary } from '@/components/ErrorBoundary';
import LazyMount from '@/components/LazyMount';
import { BAR_GUTTER } from '@/components/passive-tree/chrome';
import ClassPicker from '@/components/passive-tree/ClassPicker';
import PassiveTreeView from '@/components/passive-tree/PassiveTreeView';
import {
    NewTreeActions,
    SavedTreeActions,
} from '@/components/passive-tree/TreeActions';
import { TreeConversionReport } from '@/components/passive-tree/TreeConversionReport';
import type { ConversionSource } from '@/components/passive-tree/TreeConversionReport';
import DraftChoice from '@/components/planner/DraftChoice';
import { ModsProvider } from '@/components/planner/ModsContext';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import { useTreeJewels } from '@/components/planner/useTreeJewels';
import { ascendancyTint } from '@/lib/ascendancyTint';
import { reportCaught } from '@/lib/errorReport';
import { loadTreeData, patchTree } from '@/lib/tree-scene';
import { migrateTree } from '@/lib/treeMigration';
import type { TreeMigration } from '@/lib/treeMigration';
import type { TreeSnapshotRef } from '@/lib/treeSource';
import { useJewelItemData } from '@/lib/useItemData';
import { usePlannerState } from '@/lib/usePlannerState';
import { useSavedCopy } from '@/lib/useSavedCopy';
import { useTreeData } from '@/lib/useTreeData';
import type { TreeAllocation, TreeSnapshot } from '@/types/tree';

export interface TreeConversion extends ConversionSource, TreeSnapshotRef {
    slug: string;
}

interface TreeProps {
    /** `create` for /tree, `edit` for the unlocked /t/{slug}/edit editor. */
    mode?: 'create' | 'edit';
    /** Public slug of the saved build being edited, in `edit` mode. */
    slug?: string | null;
    /** Secret edit token of the saved build, present only in `edit` mode. */
    editToken?: string | null;
    /** Names the saved copy in `initialBuild`, present only in `edit` mode. */
    savedVersion?: string | null;
    /** Allocation to seed from: /tree?from={slug} or the saved build's own tree. */
    initialBuild?: TreeSnapshot | null;
    conversion?: TreeConversion | null;
}

/**
 * The passive-tree planner. The page owns the build (class, ascendancy,
 * allocation) via {@link usePlannerState}: the {@link ClassPicker} in its dock
 * picks the first two, and the {@link PassiveTreeView} canvas is a controlled view that
 * draws it, reports node edits back and carries the page's actions.
 *
 * The same component serves two routes: /tree authors a new build (`create`),
 * and /t/{slug}/edit - reached through the unlock gate - edits a saved one
 * (`edit`).
 *
 * In fullscreen the canvas keeps only its own tools: zoom, search and the dock.
 */
export default function Tree({
    conversion = null,
    initialBuild = null,
    ...props
}: TreeProps) {
    const savedCopy = useSavedCopy(props.mode === 'edit');

    if (savedCopy === 'failed') {
        return (
            <TreeProblem>
                The saved tree could not be loaded. Reload the page to try
                again.
            </TreeProblem>
        );
    }

    if (savedCopy === 'loading') {
        return <TreeSkeleton />;
    }

    if (conversion !== null && initialBuild !== null) {
        return (
            <ConvertedTree conversion={conversion} original={initialBuild} />
        );
    }

    return <TreeEditor {...props} initialBuild={initialBuild} />;
}

function TreeProblem({ children }: { children: ReactNode }) {
    return (
        <div className="mx-auto max-w-lg px-4 pt-16">
            <p className="notice notice-bad px-3.5 py-3 text-[17px] text-blood-lit">
                {children}
            </p>
        </div>
    );
}

function TreeSkeleton() {
    return (
        <div className="h-[calc(100dvh-var(--masthead-h))] w-full p-4">
            <div className="h-full w-full animate-pulse bg-stone-900" />
        </div>
    );
}

// The editor only mounts once the migration is done, so the planner never seeds
// from the unconverted build.
function ConvertedTree({
    conversion,
    original,
}: {
    conversion: TreeConversion;
    original: TreeSnapshot;
}) {
    const { data: current, error: currentError } = useTreeData();
    const [previous, setPrevious] = useState<TreeData | null>(null);
    const [previousError, setPreviousError] = useState<string | null>(null);

    useEffect(() => {
        let cancelled = false;

        loadTreeData(patchTree(conversion.treePatch, conversion.treeVersion))
            .then((loaded) => {
                if (!cancelled) {
                    setPrevious(loaded);
                }
            })
            .catch((err: unknown) => {
                reportCaught('loading the tree of an older era', err);

                if (!cancelled) {
                    setPreviousError(
                        err instanceof Error
                            ? err.message
                            : 'Failed to load tree',
                    );
                }
            });

        return () => {
            cancelled = true;
        };
    }, [conversion.treePatch, conversion.treeVersion]);

    const migration = useMemo<TreeMigration | null>(
        () =>
            previous && current
                ? migrateTree(previous, current, original)
                : null,
        [previous, current, original],
    );

    const error = previousError ?? currentError;

    if (error !== null) {
        return (
            <TreeProblem>
                The tree could not be converted: {error}. Reload the page to try
                again.
            </TreeProblem>
        );
    }

    if (migration === null) {
        return <TreeSkeleton />;
    }

    return (
        <TreeEditor
            initialBuild={migration.build}
            lockSeed={
                !migration.report.classMissing &&
                !migration.report.ascendancyMissing
            }
            notice={
                <TreeConversionReport
                    source={conversion}
                    className={original.className}
                    report={migration.report}
                />
            }
        />
    );
}

function TreeEditor({
    mode = 'create',
    slug = null,
    editToken = null,
    savedVersion = null,
    initialBuild = null,
    notice = null,
    lockSeed = true,
}: Omit<TreeProps, 'conversion'> & { notice?: ReactNode; lockSeed?: boolean }) {
    const { data } = useTreeData();
    const planner = usePlannerState(data, initialBuild, {
        mode,
        slug,
        savedVersion,
        lockSeed,
    });

    const allocation = planner.allocation;
    const activeClass = planner.classes.find(
        (cls) => cls.id === planner.classId,
    );
    const ascendancyName = activeClass?.ascendancies.find(
        (asc) => asc.id === planner.ascendancy,
    )?.name;
    const pointsToClear = useMemo(() => {
        if (!data || !allocation) {
            return 0;
        }

        const usage = pointUsage(data, {
            allocated: allocation.allocated,
            weaponSets: allocation.weaponSets ?? {},
            ascendId: allocation.ascendId,
        });

        // The number the dock counts as Main; without any, whatever else is taken.
        return (
            usage.basic ||
            Math.max(usage.ascendancy, ...Object.values(usage.weaponSets))
        );
    }, [data, allocation]);
    const jewels = allocation?.jewels as TreeAllocation['jewels'] | undefined;
    const { refMap, modMap, addReference, addMod } = useJewelItemData(jewels);

    const { jewelEditing, jewelEditor } = useTreeJewels({
        data,
        allocated: allocation?.allocated ?? [],
        jewels: jewels ?? {},
        onChange: (next) =>
            allocation &&
            planner.applyAllocation({ ...allocation, jewels: next }),
    });

    return (
        <ReferencesProvider map={refMap} addReference={addReference}>
            <ModsProvider map={modMap} addMod={addMod}>
                <Head title="PoE2 Passive Skill Tree" />

                {planner.decision && (
                    <DraftChoice noun="tree" decision={planner.decision} />
                )}

                <div className="relative flex h-[calc(100dvh-var(--masthead-h))] w-full flex-col">
                    <LazyMount
                        className="min-h-0 flex-1"
                        fallback={
                            <div className="grid h-full place-items-center">
                                <div className="h-full w-full animate-pulse bg-stone-900" />
                            </div>
                        }
                    >
                        <PartBoundary
                            part="passive tree"
                            resetKey={planner.allocation}
                            className="m-4"
                        >
                            <PassiveTreeView
                                editable
                                classId={planner.classId}
                                ascendancy={planner.ascendancy}
                                allocation={planner.allocation}
                                showSearch
                                showPointsCounter
                                onAllocationChange={planner.applyAllocation}
                                questRewards={planner.allocation?.questRewards}
                                onQuestRewardsChange={planner.applyQuestRewards}
                                jewelEditing={jewelEditing}
                                onClearBuild={planner.clearBuild}
                                title={
                                    activeClass && {
                                        name:
                                            ascendancyName ?? activeClass.name,
                                        tint: ascendancyTint(
                                            ascendancyName ?? null,
                                        ),
                                        note:
                                            ascendancyName && activeClass.name,
                                        isHeading: true,
                                    }
                                }
                                hub={
                                    planner.classes.length > 0 && (
                                        <ClassPicker
                                            // Another tree asks anew.
                                            key={slug}
                                            classes={planner.classes}
                                            classId={planner.classId}
                                            ascendancy={planner.ascendancy}
                                            isLocked={planner.imported}
                                            points={pointsToClear}
                                            startsOpen={
                                                mode === 'create' &&
                                                initialBuild === null &&
                                                allocation === null &&
                                                planner.decision === null
                                            }
                                            onPick={planner.selectBuild}
                                        />
                                    )
                                }
                                actions={
                                    mode === 'edit' && slug && editToken ? (
                                        <SavedTreeActions
                                            planner={planner}
                                            slug={slug}
                                            token={editToken}
                                        />
                                    ) : (
                                        <NewTreeActions planner={planner} />
                                    )
                                }
                                banner={
                                    <>
                                        {notice}
                                        {planner.saveError && (
                                            <p
                                                role="alert"
                                                className={`notice notice-bad relative py-2.5 text-[17px] text-blood-lit ${BAR_GUTTER}`}
                                            >
                                                {planner.saveError}
                                            </p>
                                        )}
                                    </>
                                }
                                frameToken={planner.frameToken}
                                className="h-full"
                            />
                        </PartBoundary>
                    </LazyMount>
                </div>

                {jewelEditor}
            </ModsProvider>
        </ReferencesProvider>
    );
}
