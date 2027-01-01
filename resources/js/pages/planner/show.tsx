import { Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { gameVersionLabel } from '@/components/build/GameVersion';
import { PartBoundary } from '@/components/ErrorBoundary';
import { CharacterLevelProvider } from '@/components/planner/CharacterLevelContext';
import { GearingOrderHost } from '@/components/planner/equipment/GearingOrderHost';
import FilterPanel from '@/components/planner/FilterPanel';
import type {
    FilterCategoryPayload,
    FilterThemePayload,
    StrictnessPayload,
} from '@/components/planner/FilterPanel';
import Fold from '@/components/planner/Fold';
import { ModsProvider } from '@/components/planner/ModsContext';
import PhaseTabs from '@/components/planner/PhaseTabs';
import PlanHeader, { PlanName } from '@/components/planner/PlanHeader';
import PlannerEquipment from '@/components/planner/PlannerEquipment';
import PlannerGems from '@/components/planner/PlannerGems';
import PlannerTree from '@/components/planner/PlannerTree';
import PobExportTool from '@/components/planner/PobExportTool';
import PortraitBackdrop from '@/components/planner/PortraitBackdrop';
import QuestRewards from '@/components/planner/QuestRewards';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import RichText from '@/components/planner/RichText';
import SectionNav from '@/components/planner/SectionNav';
import { SocketedSupportsProvider } from '@/components/planner/SocketedSupportsContext';
import TreeJewelList, {
    filledSockets,
} from '@/components/planner/TreeJewelList';
import TreeNotablePriority from '@/components/planner/TreeNotablePriority';
import { Panel } from '@/components/planner/ui/Panel';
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
import type { SkillLevelPassive } from '@/lib/skillLevels';
import { useAscendancySkills } from '@/lib/tooltipData';
import { TreeSourceProvider } from '@/lib/treeSource';
import type { TreeSnapshotRef } from '@/lib/treeSource';
import { usePhaseAttributes } from '@/lib/usePhaseAttributes';
import { usePhaseSkillLevels } from '@/lib/usePhaseSkillLevels';
import { useSettledTreeData } from '@/lib/useTreeData';
import { useWeaponSet } from '@/lib/weaponSets';
import type { ShownWeaponSet } from '@/lib/weaponSets';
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

const NO_PASSIVES: SkillLevelPassive[] = [];

export default function PlannerShow({
    slug,
    archive = null,
    title,
    plan,
    ascendancyName,
    phaseEquipment: phaseEquipments = {},
    thirdWeaponSets = [],
    skillLevelPassives = NO_PASSIVES,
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
    /** The phases whose tree grants a third weapon set, for the same reason. */
    thirdWeaponSets?: string[];
    /** The passives that add levels to skills, for the same reason. */
    skillLevelPassives?: SkillLevelPassive[];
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

    // Whether the passive tree is currently fullscreen: its layer then goes over the
    // phase switcher (z-41) and the masthead, and the navigator is away (see
    // `PlannerTree`'s `onFullscreenChange`).
    const [treeFullscreen, setTreeFullscreen] = useState(false);

    const mode = plan.mode as PlanMode;
    const sectionKey = activeSectionKey(mode, activeTabId);
    const hasThirdWeaponSet = thirdWeaponSets.includes(sectionKey);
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
    const weaponSet = useWeaponSet(
        section.items.slots ?? {},
        hasThirdWeaponSet,
    );
    const levelBonuses = usePhaseSkillLevels(
        section,
        references,
        mods,
        skillLevelPassives,
        weaponSet.active,
    );
    // Loaded by the tree section: reading it here must not start the download.
    const treeData = useSettledTreeData();
    const attributes = usePhaseAttributes(
        archive === null ? treeData : null,
        build,
        section,
        references,
        mods,
        weaponSet.active,
    );
    const archiveVersion =
        archive &&
        gameVersionLabel({ era: archive.gameEra, name: archive.eraName });

    return (
        <TreeSourceProvider snapshot={archive}>
            <div className="relative page-width pt-8 pb-28">
                <Head title={meta.title || title}>
                    {meta.description && (
                        <meta name="description" content={meta.description} />
                    )}
                </Head>

                <ReferencesProvider map={references}>
                    <ModsProvider map={mods}>
                        {/* The phase switcher, as in the editor. */}
                        {mode === 'phases' && (
                            <PhaseTabs
                                mode={mode}
                                tabs={plan.tabs}
                                activeTabId={activeTabId}
                                onSelectTab={selectTab}
                            />
                        )}

                        <PortraitBackdrop portrait={portrait} />

                        <div
                            className={`planner-reading relative section-nav-room ${treeFullscreen ? 'z-[50]' : 'z-10'}`}
                        >
                            <PlanHeader
                                eyebrow="Build guide"
                                className={build.className}
                                ascendancyName={ascendancyName}
                                name={
                                    <PlanName>
                                        {title || 'Untitled build'}
                                    </PlanName>
                                }
                                description={plan.description}
                                actions={
                                    archive === null && (
                                        <PobExportTool
                                            source={{
                                                url: planner.pob.url(
                                                    { plan: slug },
                                                    {
                                                        query: {
                                                            phase: activeTabId,
                                                        },
                                                    },
                                                ),
                                            }}
                                            hasPhases={mode === 'phases'}
                                        />
                                    )
                                }
                            />

                            <div className="mt-8 flex flex-col gap-12 lg:mt-10 lg:gap-14">
                                {archive ? (
                                    <ArchiveNotice
                                        slug={slug}
                                        version={archiveVersion}
                                    />
                                ) : (
                                    <PartBoundary part="loot filter">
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
                                        />
                                    </PartBoundary>
                                )}

                                <CharacterLevelProvider
                                    value={section.gems.characterLevel ?? null}
                                >
                                    <SocketedSupportsProvider
                                        groups={section.gems.groups ?? []}
                                    >
                                        <div className="flex flex-col gap-12 lg:gap-14">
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
                                                                questRewards={
                                                                    section.tree
                                                                        .questRewards
                                                                }
                                                                onFullscreenChange={
                                                                    setTreeFullscreen
                                                                }
                                                            />
                                                        ) : key === 'items' ? (
                                                            <ReadEquipment
                                                                weaponSet={
                                                                    weaponSet
                                                                }
                                                                bodyRunes={
                                                                    section
                                                                        .items
                                                                        .bodyRunes
                                                                }
                                                                slots={
                                                                    section
                                                                        .items
                                                                        .slots ??
                                                                    {}
                                                                }
                                                                tree={
                                                                    section.tree
                                                                }
                                                                stored={
                                                                    phaseEquipments[
                                                                        sectionKey
                                                                    ]
                                                                }
                                                            />
                                                        ) : key === 'gems' &&
                                                          (section.gems.groups
                                                              ?.length ?? 0) >
                                                              0 ? (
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
                                                                slots={
                                                                    section
                                                                        .items
                                                                        .slots
                                                                }
                                                                weaponSet={
                                                                    weaponSet
                                                                }
                                                                attributes={
                                                                    attributes
                                                                }
                                                                levelBonuses={
                                                                    levelBonuses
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
                            </div>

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

                            {!treeFullscreen && (
                                <SectionNav
                                    sections={
                                        archive
                                            ? ['name', ...SECTION_KEYS]
                                            : [
                                                  'name',
                                                  'filter',
                                                  ...SECTION_KEYS,
                                              ]
                                    }
                                />
                            )}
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
    weaponSet,
    bodyRunes,
}: {
    weaponSet: ShownWeaponSet;
    bodyRunes: PlanGroup['bodyRunes'];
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
            weaponSet={weaponSet}
            bodyRunes={bodyRunes}
            charmSlots={options?.charmSlots}
            offHandRules={options?.offHandRules}
            tattoos={options?.tattoos}
        />
    );
}

function ArchiveNotice({
    slug,
    version,
}: {
    slug: string;
    version: string | null;
}) {
    return (
        <Panel>
            <div className="flex flex-wrap items-center gap-3">
                <p className="min-w-0 flex-1 text-[17px] text-bone">
                    This guide was made on an older version of the game
                    {version && ` (${version})`} and is shown with the items,
                    gems and passive tree of that version. It is read-only.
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
    const hasNotables = isTree && allocated.length > 0;
    const hasJewels =
        isTree &&
        group.allocation != null &&
        filledSockets(group.allocation).length > 0;
    const questRewards = isTree ? (group.questRewards ?? []) : [];
    const ordered = Object.values(group.slots ?? {}).filter(
        (item) => item.priority !== null,
    ).length;
    const [orderHost, setOrderHost] = useState<HTMLElement | null>(null);
    const level = sectionKey === 'gems' ? group.characterLevel : null;
    const hasAside =
        hasNotes ||
        ordered > 0 ||
        hasNotables ||
        hasJewels ||
        questRewards.length > 0 ||
        Boolean(level);

    return (
        <Panel
            section={sectionKey}
            title={meta.label}
            collapsible
            overflowVisible
            aside={
                hasAside ? (
                    <>
                        {hasNotes && (
                            // What the author has to say is never folded away at first.
                            <Fold title="Notes" lead defaultOpen>
                                <div className="refs-plain text-[var(--pl-text)]">
                                    <PartBoundary part="notes">
                                        <RichText text={group.notes} />
                                    </PartBoundary>
                                </div>
                            </Fold>
                        )}
                        {ordered > 0 && (
                            <Fold
                                title="Gearing order"
                                value={ordered}
                                defaultOpen
                            >
                                <div ref={setOrderHost} />
                            </Fold>
                        )}
                        {level && (
                            <p className="border-b border-pewter-900 py-3.5 font-display text-[19px] text-[#fbe6cb] lg:border-b-0 lg:py-0">
                                Character level{' '}
                                <span className="text-ember-400 max-lg:float-right">
                                    {level}
                                </span>
                            </p>
                        )}
                        {hasNotables && (
                            <Fold
                                title="Notables and keystones"
                                hint="In the order to take them"
                            >
                                <PartBoundary part="list of notables">
                                    <TreeNotablePriority
                                        editable={false}
                                        priority={group.notablePriority ?? []}
                                        allocated={allocated}
                                        variantChoices={
                                            group.allocation?.variantChoices
                                        }
                                        build={build}
                                    />
                                </PartBoundary>
                            </Fold>
                        )}
                        {hasJewels && group.allocation && (
                            <Fold
                                title="Jewels"
                                value={filledSockets(group.allocation).length}
                            >
                                <PartBoundary part="list of jewels">
                                    <TreeJewelList
                                        build={build}
                                        allocation={group.allocation}
                                    />
                                </PartBoundary>
                            </Fold>
                        )}
                        {questRewards.length > 0 && (
                            <Fold
                                title="Quest rewards"
                                value={questRewards.length}
                            >
                                <PartBoundary part="list of quest rewards">
                                    <QuestRewards ids={questRewards} />
                                </PartBoundary>
                            </Fold>
                        )}
                    </>
                ) : null
            }
        >
            {visual ? (
                <GearingOrderHost value={ordered > 0 ? orderHost : undefined}>
                    <PartBoundary part={meta.drawing}>{visual}</PartBoundary>
                </GearingOrderHost>
            ) : (
                !hasAside && (
                    <p className="pl-text-sm text-[var(--pl-muted)]">
                        Nothing here yet.
                    </p>
                )
            )}
        </Panel>
    );
}
