import { Head, Link } from '@inertiajs/react';
import type { BuildAllocation } from '@poe2-toolkit/tree-core';
import { useEffect, useMemo, useRef, useState } from 'react';
import { gameVersionLabel } from '@/components/build/GameVersion';
import { PartBoundary } from '@/components/ErrorBoundary';
import { BAR_GUTTER, TREE_MENU } from '@/components/passive-tree/chrome';
import ClassMedallion from '@/components/passive-tree/ClassMedallion';
import PassiveTreeView from '@/components/passive-tree/PassiveTreeView';
import TooltipSizeItems from '@/components/passive-tree/TooltipSizeItems';
import { ModsProvider } from '@/components/planner/ModsContext';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import { MoreActions } from '@/components/planner/ui/Menu';
import PobExportDialog from '@/components/PobExportDialog';
import Button, { buttonClass } from '@/components/ui/button';
import { ascendancyTint } from '@/lib/ascendancyTint';
import { resolveClassId } from '@/lib/classCatalog';
import { TreeSourceProvider } from '@/lib/treeSource';
import type { TreeSnapshotRef } from '@/lib/treeSource';
import { useJewelItemData } from '@/lib/useItemData';
import { useTreeData } from '@/lib/useTreeData';
import { tree } from '@/routes';
import shared from '@/routes/shared';
import type { TreeSnapshot } from '@/types/tree';

export interface ArchivedTree extends TreeSnapshotRef {
    gameEra: string;
    eraName: string | null;
    /** Can differ from `treePatch`: an era without its exact snapshot uses its newest one. */
    gamePatch: string;
}

/**
 * The read-only viewer for a shared passive tree (/t/{slug}). It drops the
 * planner's class/ascendancy pickers and PoB importer entirely: its name over
 * a full-screen, non-editable tree. There is deliberately no way in: like
 * a build-planner guide, editing starts from the edit link the author saved,
 * never from the public page.
 */
export default function SharedTree({
    archive = null,
    ...props
}: {
    build: TreeSnapshot;
    slug: string;
    archive?: ArchivedTree | null;
    meta?: { title: string; description: string; alternateJson?: string };
}) {
    return (
        <TreeSourceProvider snapshot={archive}>
            <SharedTreeView archive={archive} {...props} />
        </TreeSourceProvider>
    );
}

function SharedTreeView({
    build,
    slug,
    archive,
    meta,
}: {
    build: TreeSnapshot;
    slug: string;
    archive: ArchivedTree | null;
    meta?: { title: string; description: string; alternateJson?: string };
}) {
    const { data } = useTreeData();

    const classId = useMemo(
        () => (data ? (resolveClassId(data, build.className) ?? null) : null),
        [data, build.className],
    );

    // The ascendancy's display name, resolved from its id against the drawn tree.
    const ascendancyName = useMemo(() => {
        if (!data || !build.ascendId) {
            return null;
        }

        const ascendancies =
            data.classes.find((cls) => cls.id === classId)?.ascendancies ?? [];

        return (
            ascendancies.find((asc) => asc.id === build.ascendId)?.name ??
            build.ascendId
        );
    }, [data, classId, build.ascendId]);

    // An archived tree's jewels are of its era: today's data would word them wrong.
    const { refMap, modMap } = useJewelItemData(
        archive ? undefined : build.jewels,
    );

    const allocation: BuildAllocation = useMemo(
        () => ({
            classId: classId ?? undefined,
            ascendId: build.ascendId ?? undefined,
            allocated: build.allocated,
            attributeChoices: build.attributeChoices,
            weaponSets: build.weaponSets,
            variantChoices: build.variantChoices,
            jewels: build.jewels,
            treeVersion: build.treeVersion ?? undefined,
        }),
        [classId, build],
    );

    return (
        <>
            <Head
                title={
                    meta?.title ??
                    (archive
                        ? `${build.className} build (PoE2 ${archive.gameEra})`
                        : `${build.className} build`)
                }
            />

            <div className="relative flex h-[calc(100dvh-var(--masthead-h))] w-full flex-col">
                <div className="min-h-0 flex-1">
                    <PartBoundary part="passive tree" className="m-4">
                        <ReferencesProvider map={refMap}>
                            <ModsProvider map={modMap}>
                                <PassiveTreeView
                                    editable={false}
                                    classId={classId}
                                    ascendancy={build.ascendId ?? null}
                                    allocation={allocation}
                                    questRewards={build.questRewards}
                                    showSearch
                                    showPointsCounter
                                    frameToken={data ? 1 : 0}
                                    title={{
                                        name: ascendancyName ?? build.className,
                                        tint: ascendancyTint(ascendancyName),
                                        note: ascendancyName && build.className,
                                        isHeading: true,
                                    }}
                                    hub={
                                        <ClassMedallion
                                            className={build.className}
                                            ascendancy={build.ascendId}
                                        />
                                    }
                                    actions={
                                        <SharedTreeActions
                                            slug={archive ? null : slug}
                                            jsonUrl={meta?.alternateJson}
                                        />
                                    }
                                    banner={
                                        archive && (
                                            <ArchiveNotice
                                                archive={archive}
                                                slug={slug}
                                            />
                                        )
                                    }
                                    className="h-full"
                                />
                            </ModsProvider>
                        </ReferencesProvider>
                    </PartBoundary>
                </div>
            </div>
        </>
    );
}

/** What a shared tree offers; a phone has it all under the three dots. */
export function SharedTreeActions({
    slug,
    jsonUrl,
}: {
    /** Null for an archived tree, which has no export. */
    slug: string | null;
    jsonUrl?: string;
}) {
    const [isExporting, setIsExporting] = useState(false);
    const json = useJsonCopy(jsonUrl ?? '');

    return (
        <>
            {slug && (
                <Button
                    variant="outline"
                    size="tall"
                    onClick={() => setIsExporting(true)}
                    className="max-sm:hidden"
                >
                    PoB code
                </Button>
            )}
            {jsonUrl && (
                <span className="relative inline-flex max-sm:hidden">
                    <Button
                        variant="outline"
                        size="tall"
                        onClick={json.copy}
                        disabled={json.isCopying}
                        aria-label="Copy build JSON"
                        className="disabled:cursor-wait"
                    >
                        JSON
                    </Button>
                    {json.feedback !== null && (
                        <span
                            role="status"
                            className={`notice absolute top-full right-0 z-30 mt-2 w-max px-3 py-2 text-base text-paper shadow-lg shadow-black/45 ${json.feedback === 'copied' ? 'notice-ok' : 'notice-bad'}`}
                        >
                            {FEEDBACK[json.feedback]}
                        </span>
                    )}
                </span>
            )}
            {/* With a mouse it holds the size of the tooltips too, on a phone only the actions. */}
            <span
                className={
                    slug || jsonUrl
                        ? 'inline-flex sm:pointer-coarse:hidden'
                        : 'hidden pointer-fine:inline-flex'
                }
            >
                <MoreActions
                    label="More for this tree"
                    className={TREE_MENU}
                    actions={[
                        ...(slug
                            ? [
                                  {
                                      label: 'PoB code',
                                      run: () => setIsExporting(true),
                                      isPhoneOnly: true,
                                  },
                              ]
                            : []),
                        ...(jsonUrl
                            ? [
                                  {
                                      label: json.feedback
                                          ? FEEDBACK[json.feedback]
                                          : 'Copy JSON',
                                      run: json.copy,
                                      isPhoneOnly: true,
                                      keepsOpen: true,
                                  },
                              ]
                            : []),
                    ]}
                >
                    <TooltipSizeItems />
                </MoreActions>
            </span>
            {slug && isExporting && (
                <PobExportDialog
                    noun="tree"
                    source={{ url: shared.pob.url({ sharedTree: slug }) }}
                    onClose={() => setIsExporting(false)}
                />
            )}
        </>
    );
}

const FEEDBACK = { copied: 'JSON copied', failed: 'Copy failed' };

/** Copies the JSON document at `url` and says for three seconds how it went. */
function useJsonCopy(url: string) {
    const [feedback, setFeedback] = useState<keyof typeof FEEDBACK | null>(
        null,
    );
    const [isCopying, setIsCopying] = useState(false);
    const feedbackTimer = useRef<number | null>(null);

    useEffect(() => {
        return () => {
            if (feedbackTimer.current !== null) {
                window.clearTimeout(feedbackTimer.current);
            }
        };
    }, []);

    async function copy(): Promise<void> {
        setIsCopying(true);

        try {
            const response = await fetch(url);

            if (!response.ok) {
                throw new Error('Failed to load JSON');
            }

            await navigator.clipboard.writeText(await response.text());
            setFeedback('copied');
        } catch {
            setFeedback('failed');
        } finally {
            setIsCopying(false);

            if (feedbackTimer.current !== null) {
                window.clearTimeout(feedbackTimer.current);
            }

            feedbackTimer.current = window.setTimeout(
                () => setFeedback(null),
                3000,
            );
        }
    }

    return { feedback, isCopying, copy };
}

function ArchiveNotice({
    archive,
    slug,
}: {
    archive: ArchivedTree;
    slug: string;
}) {
    return (
        <div
            className={`notice relative z-10 flex flex-wrap items-center gap-3 py-3 ${BAR_GUTTER}`}
        >
            <p className="min-w-0 flex-1 text-[17px]">
                Made on{' '}
                {gameVersionLabel({
                    era: archive.gameEra,
                    name: archive.eraName,
                })}{' '}
                and shown on the tree of that version. It is read-only.
            </p>
            <Link
                href={tree.url({ query: { from: slug } })}
                className={buttonClass({ size: 'sm', className: 'shrink-0' })}
            >
                Convert to current version
            </Link>
        </div>
    );
}
