import { Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import {
    useLiveGameVersion,
    versionedEyebrow,
} from '@/components/build/GameVersion';
import { PartBoundary } from '@/components/ErrorBoundary';
import { CharacterLevelProvider } from '@/components/planner/CharacterLevelContext';
import FilterPanel from '@/components/planner/FilterPanel';
import type {
    FilterCategoryPayload,
    FilterThemePayload,
    StrictnessPayload,
} from '@/components/planner/FilterPanel';
import { ModsProvider } from '@/components/planner/ModsContext';
import PhaseTabs from '@/components/planner/PhaseTabs';
import PlannerEquipment from '@/components/planner/PlannerEquipment';
import PlannerGems from '@/components/planner/PlannerGems';
import PlannerTree from '@/components/planner/PlannerTree';
import QuestRewards from '@/components/planner/QuestRewards';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import RichText from '@/components/planner/RichText';
import ScrollToTop from '@/components/planner/ScrollToTop';
import { SocketedSupportsProvider } from '@/components/planner/SocketedSupportsContext';
import TreeJewelList from '@/components/planner/TreeJewelList';
import TreeNotablePriority from '@/components/planner/TreeNotablePriority';
import { Panel } from '@/components/planner/ui/Panel';
import { Eyebrow, Heading } from '@/components/planner/ui/Text';
import { buttonClass } from '@/components/ui/button';
import { ascendancySkillIds, itemSkillIds } from '@/lib/ascendancySkills';
import { attempt } from '@/lib/brokenParts';
import {
    classPortraitUrl,
    findAscendancy,
    useClassCatalog,
} from '@/lib/classCatalog';
import type { ModMap } from '@/lib/modLines';
import { usePhaseEquipment } from '@/lib/phaseEquipment';
import type { StoredPhaseEquipment } from '@/lib/phaseEquipment';
import {
    activeSectionKey,
    emptyAllocation,
    sectionFor,
    SECTION_KEYS,
    tabIdFromUrl,
    urlWithTab,
} from '@/lib/planner';
import type { ReferenceMap } from '@/lib/planReferences';
import { useAscendancySkills } from '@/lib/tooltipData';
import { TreeSourceProvider } from '@/lib/treeSource';
import type { TreeSnapshotRef } from '@/lib/treeSource';
import { useSettledTreeData } from '@/lib/useTreeData';
import planner from '@/routes/planner';
import { SECTION_META } from '@/types/planner';
import type {
    ItemPlan,
    PlanBuild,
    PlanData,
    PlanGroup,
    PlanMode,
    SectionKey,
} from '@/types/planner';

/**
 * The read-only build guide, resolved by public slug. It mirrors the editor's layout
 * one-to-one - same header, phase tabs, panels and passive-tree canvas - with every
 * field locked: prose renders as {@link RichText}, the paper-doll, gems and tree draw
 * un-editable. The tree keeps only its zoom, search and points-spent chrome so a
 * reader can explore the allocation without changing it.
 */
export interface ArchivedPlan extends TreeSnapshotRef {
    gameEra: string;
    eraName: string | null;
}

export default function PlannerShow({
    slug,
    archive = null,
    title,
    plan,
    ascendancyName,
    phaseEquipment: phaseEquipments = {},
    meta,
    references,
    mods,
    filterThemes,
    filterStrictness,
    filterCategories,
}: {
    slug: string;
    archive?: ArchivedPlan | null;
    title: string;
    plan: PlanData;
    /**
     * The build's ascendancy display name, resolved server-side from the id the plan
     * stores. Deliberately a prop and not a client-side lookup: resolving it here
     * would mean downloading the whole passive tree before the header and its backdrop
     * art could render, which is exactly what keeps the tree's payload deferred below.
     */
    ascendancyName: string | null;
    /** What each phase's gear may use, resolved server-side for the same reason. */
    phaseEquipment?: StoredPhaseEquipment;
    meta: { title: string; description: string };
    references: ReferenceMap;
    mods: ModMap;
    filterThemes: FilterThemePayload[];
    filterStrictness: StrictnessPayload[];
    filterCategories: Record<string, FilterCategoryPayload[]>;
}) {
    // The open phase lives in the address, so each one can be linked to.
    const { url } = usePage();
    const activeTabId = tabIdFromUrl(url, plan.tabs);
    const selectTab = (tabId: string): void =>
        router.replace({
            url: urlWithTab(url, tabId),
            preserveState: true,
            preserveScroll: true,
        });

    // Whether the passive tree is currently fullscreen - hides the ScrollToTop
    // waypoint for the duration, since there's nothing to scroll to while the
    // tree fills the screen (see `PlannerTree`'s `onFullscreenChange`).
    const [treeFullscreen, setTreeFullscreen] = useState(false);

    const mode = plan.mode as PlanMode;
    const sectionKey = activeSectionKey(mode, activeTabId);
    const section = sectionFor(plan, sectionKey);

    // The chosen class/ascendancy drives the header label and the faded backdrop. The
    // name arrives resolved from the server and the portrait is named by the few-KB
    // class catalog (preloaded in the document head), never by the multi-MB tree.
    const build = plan.build as PlanBuild;
    const { classes } = useClassCatalog();
    const portrait =
        classes && build.className
            ? classPortraitUrl(classes, build.className, ascendancyName)
            : null;
    const ascendancy = findAscendancy(
        classes ?? [],
        build.className,
        build.ascendId,
    );
    // The live tree's: an older era's passives are not the same.
    const grantedSkills = useAscendancySkills(archive === null);
    const ascendancySkills = useMemo(
        () =>
            attempt(
                () =>
                    ascendancySkillIds(
                        archive === null ? grantedSkills : null,
                        ascendancy,
                        section.tree.allocation,
                    ),
                [],
            ),
        [archive, grantedSkills, ascendancy, section.tree.allocation],
    );
    const itemSkills = useMemo(
        () =>
            attempt(
                () => itemSkillIds(section.items.slots ?? {}, references),
                new Set<string>(),
            ),
        [section.items.slots, references],
    );
    const liveVersion = useLiveGameVersion();
    const version = archive
        ? { era: archive.gameEra, name: archive.eraName }
        : liveVersion;

    return (
        <TreeSourceProvider snapshot={archive}>
            <div className="relative mx-auto max-w-5xl px-4 pt-8 pb-28">
                <Head title={meta.title || title}>
                    {meta.description && (
                        <meta name="description" content={meta.description} />
                    )}
                </Head>

                <ReferencesProvider map={references}>
                    <ModsProvider map={mods}>
                        {/* Class/ascendancy centre art as a page backdrop, mirroring the
                    editor: the round GGPK medallion faded into the page. */}
                        {portrait && (
                            <div
                                aria-hidden
                                className="pointer-events-none absolute inset-x-0 top-0 z-0 flex justify-center overflow-hidden"
                            >
                                <img
                                    alt=""
                                    src={portrait}
                                    className="w-[620px] max-w-none opacity-45 select-none"
                                    style={{
                                        maskImage:
                                            'radial-gradient(circle at 50% 42%, black 44%, transparent 64%)',
                                        WebkitMaskImage:
                                            'radial-gradient(circle at 50% 42%, black 44%, transparent 64%)',
                                    }}
                                />
                            </div>
                        )}

                        <div className="planner-reading relative z-10">
                            {/* Phase switcher pinned above the guide, mirroring the editor.
                        On the public page it opens revealed rather than collapsed. */}
                            {mode === 'phases' && (
                                <PhaseTabs
                                    mode={mode}
                                    tabs={plan.tabs}
                                    activeTabId={activeTabId}
                                    defaultOpen
                                    onSelectTab={selectTab}
                                />
                            )}

                            <header className="mb-6 pt-4">
                                <Eyebrow>
                                    {versionedEyebrow('Build guide', version)}
                                </Eyebrow>
                                {build.className && (
                                    <p className="pl-text-lg mt-1">
                                        <span className="text-[var(--pl-text-strong)]">
                                            {build.className}
                                        </span>
                                        {ascendancyName && (
                                            <>
                                                <span className="px-1.5 text-[var(--pl-faint)]">
                                                    ·
                                                </span>
                                                <span className="text-[var(--pl-muted)]">
                                                    {ascendancyName}
                                                </span>
                                            </>
                                        )}
                                    </p>
                                )}
                                <Heading level={1} className="mt-6">
                                    {title || 'Untitled build'}
                                </Heading>
                            </header>

                            {plan.description.trim() !== '' && (
                                <Panel
                                    title="Build description"
                                    collapsible
                                    className="mb-4"
                                >
                                    <div className="max-w-3xl text-[var(--pl-text)]">
                                        <PartBoundary part="build description">
                                            <RichText text={plan.description} />
                                        </PartBoundary>
                                    </div>
                                </Panel>
                            )}

                            {archive ? (
                                <ArchiveNotice slug={slug} />
                            ) : (
                                <PartBoundary
                                    part="loot filter"
                                    className="mb-4"
                                >
                                    <FilterPanel
                                        themes={filterThemes}
                                        strictness={filterStrictness}
                                        categories={filterCategories}
                                        buildSlug={slug}
                                        phase={
                                            mode === 'phases'
                                                ? (plan.tabs.find(
                                                      (tab) =>
                                                          tab.id ===
                                                          activeTabId,
                                                  )?.label ?? null)
                                                : null
                                        }
                                        className="mb-4"
                                    />
                                </PartBoundary>
                            )}

                            <CharacterLevelProvider
                                value={section.gems.characterLevel ?? null}
                            >
                                <SocketedSupportsProvider
                                    groups={section.gems.groups ?? []}
                                >
                                    <div className="flex flex-col gap-6">
                                        {SECTION_KEYS.map((key) => (
                                            <ReadSection
                                                key={`${sectionKey}:${key}`}
                                                sectionKey={key}
                                                build={build}
                                                group={section[key]}
                                                visual={
                                                    // Paper-doll and the passive tree always draw -
                                                    // an empty build reads as an unfilled slot grid /
                                                    // unallocated tree, never a hidden section. Gems
                                                    // only appear once a group exists.
                                                    key === 'tree' ? (
                                                        <PlannerTree
                                                            editable={false}
                                                            build={build}
                                                            allocation={
                                                                section.tree
                                                                    .allocation ??
                                                                emptyAllocation()
                                                            }
                                                            onFullscreenChange={
                                                                setTreeFullscreen
                                                            }
                                                        />
                                                    ) : key === 'items' ? (
                                                        <ReadEquipment
                                                            slots={
                                                                section.items
                                                                    .slots ?? {}
                                                            }
                                                            tree={section.tree}
                                                            stored={
                                                                phaseEquipments[
                                                                    sectionKey
                                                                ]
                                                            }
                                                        />
                                                    ) : key === 'gems' &&
                                                      (section.gems.groups
                                                          ?.length ?? 0) > 0 ? (
                                                        <PlannerGems
                                                            editable={false}
                                                            ascendancy={
                                                                ascendancy
                                                            }
                                                            ascendancySkills={
                                                                ascendancySkills
                                                            }
                                                            itemSkills={
                                                                itemSkills
                                                            }
                                                            characterLevel={
                                                                section.gems
                                                                    .characterLevel
                                                            }
                                                            groups={
                                                                section.gems
                                                                    .groups ??
                                                                []
                                                            }
                                                        />
                                                    ) : undefined
                                                }
                                            />
                                        ))}
                                    </div>
                                </SocketedSupportsProvider>
                            </CharacterLevelProvider>

                            <div className="mt-12 flex flex-wrap items-center gap-4 border-t border-[var(--pl-divider)] pt-6">
                                <p className="pl-text-sm text-[var(--pl-muted)]">
                                    Want to write your own?
                                </p>
                                <Link
                                    href={planner.create.url()}
                                    className={buttonClass()}
                                >
                                    Start a build plan
                                </Link>
                            </div>

                            {!treeFullscreen && <ScrollToTop />}
                        </div>
                    </ModsProvider>
                </ReferencesProvider>
            </div>
        </TreeSourceProvider>
    );
}

/**
 * Old-era guides get no loot filter: its item tiers belong to the live game.
 */
/**
 * The phase's read-only paper doll, its charm slots and off hand rules (Giant's Blood) from the
 * phase's tree (`phaseEquipment`) once the tree section has loaded it, until then the
 * server's (`stored`): reading the tree here must not start the download.
 */
function ReadEquipment({
    slots,
    tree,
    stored,
}: {
    slots: Record<string, ItemPlan>;
    tree: PlanGroup;
    stored: StoredPhaseEquipment[string] | undefined;
}) {
    const treeData = useSettledTreeData();
    const options = usePhaseEquipment(treeData, tree, stored);

    return (
        <PlannerEquipment
            editable={false}
            slots={slots}
            charmSlots={options?.charmSlots}
            offHandRules={options?.offHandRules}
        />
    );
}

function ArchiveNotice({ slug }: { slug: string }) {
    return (
        <Panel className="mb-4">
            <div className="flex flex-wrap items-center gap-3">
                <p className="min-w-0 flex-1 text-[17px] text-bone">
                    This guide was made on an older version of the game and is
                    shown with the items, gems and passive tree of that version.
                    It is read-only.
                </p>
                <Link
                    href={planner.convert.url(slug)}
                    className={buttonClass({ className: 'shrink-0' })}
                >
                    Convert to current version
                </Link>
            </div>
        </Panel>
    );
}

/**
 * One content group rendered read-only, mirroring {@link SectionEditor}: the visual
 * (paper-doll, gems or the passive-tree canvas) sits above the tree's notable-priority
 * list, with the author's notes as prose below. Empty groups say so.
 */
function ReadSection({
    sectionKey,
    group,
    visual,
    build,
}: {
    sectionKey: SectionKey;
    group: PlanGroup;
    build: PlanBuild;
    visual?: React.ReactNode;
}) {
    const meta = SECTION_META[sectionKey];
    const isTree = sectionKey === 'tree';
    const allocated = group.allocation?.allocated ?? [];
    const hasNotes = group.notes.trim() !== '';
    const showPriority = isTree && allocated.length > 0;
    const hasContent = Boolean(visual) || showPriority || hasNotes;

    return (
        <Panel title={meta.label} collapsible overflowVisible>
            {visual && (
                <div className="mb-5">
                    <PartBoundary part={meta.drawing}>{visual}</PartBoundary>
                </div>
            )}

            {showPriority && (
                <div className="mb-4">
                    <p className="pl-text-sm mb-4 text-[var(--pl-muted)]">
                        {meta.hint}
                    </p>
                    <PartBoundary part="list of notables">
                        <TreeNotablePriority
                            editable={false}
                            priority={group.notablePriority ?? []}
                            allocated={allocated}
                            variantChoices={group.allocation?.variantChoices}
                            build={build}
                        />
                    </PartBoundary>
                    {group.allocation && (
                        <PartBoundary part="list of jewels">
                            <TreeJewelList
                                build={build}
                                allocation={group.allocation}
                            />
                        </PartBoundary>
                    )}
                    <PartBoundary part="list of quest rewards">
                        <QuestRewards ids={group.questRewards ?? []} />
                    </PartBoundary>
                </div>
            )}

            {hasNotes && (
                <div className="mt-4 text-[var(--pl-text)]">
                    <PartBoundary part="notes">
                        <RichText text={group.notes} />
                    </PartBoundary>
                </div>
            )}

            {!hasContent && (
                <p className="pl-text-sm text-[var(--pl-muted)]">
                    Nothing here yet.
                </p>
            )}
        </Panel>
    );
}
