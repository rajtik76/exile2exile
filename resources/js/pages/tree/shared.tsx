import { Head, Link } from '@inertiajs/react';
import type { BuildAllocation } from '@poe2-toolkit/tree-core';
import { useEffect, useMemo, useRef, useState } from 'react';
import { gameVersionLabel, TreeVersion } from '@/components/build/GameVersion';
import { PartBoundary } from '@/components/ErrorBoundary';
import { BAR_GUTTER } from '@/components/passive-tree/chrome';
import PassiveTreeView from '@/components/passive-tree/PassiveTreeView';
import TooltipSizeItems from '@/components/passive-tree/TooltipSizeItems';
import { ModsProvider } from '@/components/planner/ModsContext';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import { MoreActions } from '@/components/planner/ui/Menu';
import PobExportDialog from '@/components/PobExportDialog';
import Button, { buttonClass } from '@/components/ui/button';
import Notch from '@/components/ui/Notch';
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
 * planner's class/ascendancy pickers and PoB importer entirely: its name in the
 * masthead's notch over a full-screen, non-editable tree. There is deliberately no way in: like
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
                <h1 className="absolute -top-0.5 left-1/2 z-[41] -translate-x-1/2">
                    <Notch name={ascendancyName ?? build.className} />
                </h1>
                <TreeVersion
                    version={
                        archive
                            ? { era: archive.gameEra, name: archive.eraName }
                            : undefined
                    }
                />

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
                                    notched
                                    actions={
                                        <>
                                            {archive === null && (
                                                <PobExportButton slug={slug} />
                                            )}
                                            {meta?.alternateJson && (
                                                <JsonCopyButton
                                                    url={meta.alternateJson}
                                                />
                                            )}
                                            <span className="hidden pointer-fine:inline-flex">
                                                <MoreActions label="More for this tree">
                                                    <TooltipSizeItems />
                                                </MoreActions>
                                            </span>
                                        </>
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

export function PobExportButton({ slug }: { slug: string }) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <>
            <Button
                variant="outline"
                size="tall"
                onClick={() => setIsOpen(true)}
                className="flex-1 @4xl:flex-none @4xl:px-3.5 @6xl:px-5"
            >
                PoB code
            </Button>
            {isOpen && (
                <PobExportDialog
                    noun="tree"
                    source={{ url: shared.pob.url({ sharedTree: slug }) }}
                    onClose={() => setIsOpen(false)}
                />
            )}
        </>
    );
}

export function JsonCopyButton({ url }: { url: string }) {
    const [feedback, setFeedback] = useState<'copied' | 'failed' | null>(null);
    const [copying, setCopying] = useState(false);
    const feedbackTimer = useRef<number | null>(null);

    useEffect(() => {
        return () => {
            if (feedbackTimer.current !== null) {
                window.clearTimeout(feedbackTimer.current);
            }
        };
    }, []);

    async function copyJson(): Promise<void> {
        setCopying(true);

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
            setCopying(false);

            if (feedbackTimer.current !== null) {
                window.clearTimeout(feedbackTimer.current);
            }

            feedbackTimer.current = window.setTimeout(
                () => setFeedback(null),
                3000,
            );
        }
    }

    return (
        <span className="relative inline-flex">
            <Button
                variant="outline"
                size="tall"
                onClick={copyJson}
                disabled={copying}
                aria-label="Copy build JSON"
                className="disabled:cursor-wait"
            >
                JSON
            </Button>
            {feedback !== null && (
                <span
                    role="status"
                    className={`notice absolute top-full right-0 z-30 mt-2 w-max px-3 py-2 text-base text-paper shadow-lg shadow-black/45 ${feedback === 'copied' ? 'notice-ok' : 'notice-bad'}`}
                >
                    {feedback === 'copied' ? 'JSON copied' : 'Copy failed'}
                </span>
            )}
        </span>
    );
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
