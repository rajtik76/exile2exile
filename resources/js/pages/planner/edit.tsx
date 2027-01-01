import { Head, router, useForm } from '@inertiajs/react';
import type { TreeData } from '@poe2-toolkit/tree-core';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import BuildClassGallery from '@/components/planner/BuildClassGallery';
import { CharacterLevelProvider } from '@/components/planner/CharacterLevelContext';
import DraftChoice from '@/components/planner/DraftChoice';
import DroppedModsNotice from '@/components/planner/DroppedModsNotice';
import { ModsProvider } from '@/components/planner/ModsContext';
import PhaseTabs from '@/components/planner/PhaseTabs';
import PlanConversionReport from '@/components/planner/PlanConversionReport';
import type { PlanConversion } from '@/components/planner/PlanConversionReport';
import PlanHeader, { PlanNameField } from '@/components/planner/PlanHeader';
import PlannerEquipment from '@/components/planner/PlannerEquipment';
import PlannerGems from '@/components/planner/PlannerGems';
import PlannerTree from '@/components/planner/PlannerTree';
import PlanTools from '@/components/planner/PlanTools';
import PobExportTool from '@/components/planner/PobExportTool';
import PobImportPanel from '@/components/planner/PobImportPanel';
import PortraitBackdrop from '@/components/planner/PortraitBackdrop';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import SaveProblems from '@/components/planner/SaveProblems';
import SectionEditor from '@/components/planner/SectionEditor';
import SectionNav from '@/components/planner/SectionNav';
import { SocketedSupportsProvider } from '@/components/planner/SocketedSupportsContext';
import SavedLinks from '@/components/SavedLinks';
import Button from '@/components/ui/button';
import { track } from '@/lib/analytics';
import {
    ascendancySkillIds,
    ascendancySkillSource,
    itemSkillIds,
    withoutLostSkills,
    withPhaseSkills,
} from '@/lib/ascendancySkills';
import { attempt } from '@/lib/brokenParts';
import {
    ascendancyLabel,
    classPortraitUrl,
    findAscendancy,
    useClassCatalog,
} from '@/lib/classCatalog';
import { reportCaught } from '@/lib/errorReport';
import { useLoadedGameData } from '@/lib/gameEra';
import { offSlotsAfter, withItemsChanged } from '@/lib/gemGroups';
import { isSameGear, withoutAttributes } from '@/lib/importedAttributes';
import { savedVersionOf } from '@/lib/localDraft';
import type { SavedPage } from '@/lib/localDraft';
import type { ModMap } from '@/lib/modLines';
import { usePhaseEquipment } from '@/lib/phaseEquipment';
import type { StoredPhaseEquipment } from '@/lib/phaseEquipment';
import { hasPlannedContent } from '@/lib/planContent';
import { namedByPhase } from '@/lib/planItems';
import { migratePlanTrees } from '@/lib/planMigration';
import {
    activeSectionKey,
    attributeOptionsAfter,
    clearDraft,
    clonePlanSection,
    conversionDraftKeyFor,
    draftKeyFor,
    emptyAllocation,
    emptySection,
    fallbackActiveTabId,
    moveTab,
    namedPhaseTab,
    PLAN_SCHEMA_VERSION,
    removeTab,
    samePhaseTree,
    sectionFor,
    SECTION_KEYS,
    SINGLE_KEY,
} from '@/lib/planner';
import type { ReferenceMap } from '@/lib/planReferences';
import { takePobCode } from '@/lib/pobCode';
import type { GivenSkills } from '@/lib/samePlan';
import { noteSavingDraft } from '@/lib/savedDraft';
import { firstWeaponSet } from '@/lib/skillLevels';
import type { SkillLevelPassive } from '@/lib/skillLevels';
import { useAscendancySkillsLoad } from '@/lib/tooltipData';
import { loadTreeData, patchTree } from '@/lib/tree-scene';
import { reconcileNotablePriority } from '@/lib/treeNotables';
import { useItemData } from '@/lib/useItemData';
import { usePhaseAttributes } from '@/lib/usePhaseAttributes';
import { usePhaseSkillLevels } from '@/lib/usePhaseSkillLevels';
import { usePlanContent } from '@/lib/usePlanContent';
import { useSavedCopy } from '@/lib/useSavedCopy';
import { useSettledTreeData, useTreeData } from '@/lib/useTreeData';
import { useWeaponSet } from '@/lib/weaponSets';
import planner from '@/routes/planner';
import type {
    ImportReport,
    ItemPlan,
    PlanBuild,
    PlanData,
    PlanGroup,
    PlanMode,
    PlanSection,
    PlanTab,
    SectionKey,
} from '@/types/planner';
import type { TreeAllocation } from '@/types/tree';

/**
 * The build-plan editor, used for both a fresh plan (mode "create") and an existing
 * one (mode "edit"). A create submit is a POST that the server answers with a
 * redirect back here in edit mode - so the author lands holding the slug and secret
 * token, with the shareable read link shown at the top.
 */
export default function PlannerEditPage(props: PlannerEditProps) {
    const savedCopy = useSavedCopy(props.mode === 'edit');

    if (savedCopy === 'failed') {
        return (
            <PlanProblem>
                The saved build could not be loaded. Reload the page to try
                again.
            </PlanProblem>
        );
    }

    if (savedCopy === 'loading') {
        return <PlanSkeleton />;
    }

    if (props.conversion) {
        return <ConvertedPlan {...props} conversion={props.conversion} />;
    }

    return <PlannerEdit {...props} />;
}

function PlanProblem({ children }: { children: ReactNode }) {
    return (
        <p className="pl-text-sm mx-auto max-w-lg px-4 pt-16 text-[var(--pl-danger-lit)]">
            {children}
        </p>
    );
}

function PlanSkeleton() {
    return (
        <div className="page-width pt-8">
            <div className="h-96 w-full animate-pulse rounded-[var(--pl-radius)] bg-[var(--pl-panel-2)]" />
        </div>
    );
}

// The editor only mounts once every phase's tree is mapped, so it never seeds from
// the unconverted plan.
function ConvertedPlan({
    conversion,
    plan,
    ...props
}: PlannerEditProps & { conversion: PlanConversion }) {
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

    const migration = useMemo(
        () =>
            previous && current
                ? migratePlanTrees(previous, current, plan)
                : null,
        [previous, current, plan],
    );

    const error = previousError ?? currentError;

    if (error !== null) {
        return (
            <PlanProblem>
                The build could not be converted: {error}. Reload the page to
                try again.
            </PlanProblem>
        );
    }

    if (migration === null) {
        return <PlanSkeleton />;
    }

    return (
        <PlannerEdit
            {...props}
            plan={migration.plan}
            draftKeyOverride={conversionDraftKeyFor(conversion.slug)}
            notice={
                <PlanConversionReport
                    source={conversion}
                    gear={conversion.gear}
                    tree={migration.report}
                />
            }
        />
    );
}

interface PlannerEditProps {
    mode: 'create' | 'edit';
    slug: string | null;
    editToken: string | null;
    /** Names the saved copy the page was served, null for a build not saved yet. */
    savedVersion?: string | null;
    title: string;
    plan: PlanData;
    references: ReferenceMap;
    mods: ModMap;
    /**
     * The saved build's ascendancy display name, resolved server-side from the stored
     * id. Only GGG's internal ids (what a PoB import stores) need it - anything picked
     * in the gallery is already a display name - so the page never downloads the
     * passive tree just to label the header and its backdrop art.
     */
    ascendancyName: string | null;
    /**
     * Phases whose saved tree grants a third weapon set, worked out on the server so
     * the gear section offers it before the lazily loaded tree arrives.
     */
    thirdWeaponSets?: string[];
    /** Likewise the phases whose saved tree grants a third ring slot. */
    thirdRings?: string[];
    /** What the stored trees and quest rewards let each phase's gear use, resolved likewise. */
    phaseEquipment?: StoredPhaseEquipment;
    /** The passives that add levels to skills, so the skills window needs no tree. */
    skillLevelPassives?: SkillLevelPassive[];
    conversion?: PlanConversion | null;
}

const NO_PASSIVES: SkillLevelPassive[] = [];

function PlannerEdit({
    mode: pageMode,
    slug,
    editToken,
    savedVersion = null,
    plan,
    title,
    references,
    mods,
    ascendancyName,
    thirdWeaponSets = [],
    thirdRings = [],
    phaseEquipment: phaseEquipments = {},
    skillLevelPassives = NO_PASSIVES,
    draftKeyOverride,
    notice = null,
}: PlannerEditProps & { draftKeyOverride?: string; notice?: ReactNode }) {
    const { patch: gamePatch, era: gameEra } = useLoadedGameData();
    const draftKey =
        draftKeyOverride ?? draftKeyFor(pageMode === 'edit' ? slug : null);

    // Display-only data by id: the server's live resolution of the saved plan, then what the
    // pickers add and what a draft brings (resolved below).
    const {
        refMap,
        modMap,
        addReference,
        addMod,
        resolveReferences,
        resolveMods,
        reset: resetItemData,
    } = useItemData(references, mods);

    // The editable plan lives in local state, NOT Inertia's useForm: useForm deep-clones
    // its whole data object on every setData call, which for a plan this size (six phases
    // of items/gems/tree + up-to-600-node allocations) both costs milliseconds per
    // keystroke AND hands every consumer new object references - busting the memoisation
    // that keeps the PIXI passive tree idle while typing. Local state with structural
    // sharing keeps untouched branches referentially stable, so the tree never re-renders
    // on a keystroke. useForm stays purely as the submit + validation-error vehicle.
    const form = useForm<Record<string, never>>({});
    // Errors are keyed by the transformed payload's fields (title, tabs, sections…), not
    // the form's own data shape, so read them through a wider type.
    const formErrors = form.errors as Partial<
        Record<'title' | 'tabs' | 'description' | 'gamePatch', string>
    >;

    const { classes, failed: classesFailed } = useClassCatalog();
    const { data: grantedSkills, missed: skillsMissed } =
        useAscendancySkillsLoad();
    const givenSkills = useMemo<GivenSkills | null>(() => {
        if (classes === null || grantedSkills === null) {
            return classesFailed || skillsMissed ? () => [] : null;
        }

        return ({ build, sections }, key) =>
            attempt(
                () =>
                    ascendancySkillIds(
                        grantedSkills,
                        findAscendancy(
                            classes,
                            build.className,
                            build.ascendId,
                        ),
                        sections[key]?.tree.allocation,
                    ),
                [],
            );
    }, [classes, classesFailed, grantedSkills, skillsMissed]);

    const {
        content: data,
        change: setPlanData,
        markSaved,
        activeTabId,
        setActiveTabId,
        ascendancyName: resolvedAscName,
        setAscendancyName: setResolvedAscName,
        isComparing,
        decision,
    } = usePlanContent({
        plan,
        title,
        draftKey,
        savedVersion,
        gameEra,
        givenSkills,
    });

    // Create and edit both render this same 'planner/edit' component, so an Inertia
    // visit between them (e.g. a fresh plan created by PoB import redirecting into the
    // editor) reuses this mounted instance and only swaps props. The plan opens anew by
    // its draft key (`usePlanContent`); what its items are shown by starts over here.
    const loadedSlug = useRef(slug);
    useEffect(() => {
        if (loadedSlug.current === slug) {
            return;
        }

        loadedSlug.current = slug;
        resetItemData(references, mods);
        // Only the slug change drives a re-seed; the guard above keeps a same-plan prop
        // update (e.g. after saving) from clobbering in-progress edits.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [slug]);

    // Whether the PoB import modal is open (create only). Opened from a button on the
    // class gallery or by a code from the landing; an import seeds the editor and closes it.
    const [showImport, setShowImport] = useState(false);
    // A code pasted on the landing page: the import opens with it, over a restored
    // draft too.
    const [handedCode, setHandedCode] = useState('');
    useEffect(() => {
        const code = pageMode === 'create' ? takePobCode() : null;

        if (code !== null) {
            // Reading sessionStorage after hydration, as with the draft above.

            setHandedCode(code);
            setShowImport(true);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
    const closeImport = (): void => {
        setShowImport(false);
        setHandedCode('');
    };
    // What a PoB import couldn't map, kept until the author dismisses it.
    const [importReport, setImportReport] = useState<ImportReport | null>(null);
    // Whether the passive tree is currently fullscreen: its layer then goes over the
    // phase switcher (z-41) and the masthead, and SectionNav is away (see
    // `PlannerTree`'s `onFullscreenChange`).
    const [treeFullscreen, setTreeFullscreen] = useState(false);

    // The tree once its own section has loaded it: reading it here must not start
    // the download, or the section's lazy mount would be for nothing.
    const treeData = useSettledTreeData();
    const mode = data.mode as PlanMode;
    const tabs = data.tabs as PlanTab[];
    const sectionKey = activeSectionKey(mode, activeTabId);
    const currentSection = sectionFor(data as PlanData, sectionKey);

    // Resolve what the open phase names and the maps lack yet (an import, tokens restored
    // from a draft on a hard refresh, or pasted); another phase once it is opened. Freshly
    // picked ones are already added by the pickers.
    useEffect(() => {
        const named = namedByPhase(data.description, currentSection);

        resolveReferences(named.references);
        resolveMods(named.modIds);
    }, [data.description, currentSection, resolveReferences, resolveMods]);

    // What the phase's tree lets its gear use (`phaseEquipment`): a third
    // weapon set (Manifold Master), a third ring (Unfurled Finger), more charm slots, an off
    // hand beside a two-handed weapon (Giant's Blood). From the tree once it is loaded (it follows every
    // tree edit). Until then the server's answer on the third set and ring holds only
    // while the phase's tree is still the saved one - a restored draft or an import may
    // have changed it, and gear already planned shows either way.
    const savedTree = samePhaseTree(
        currentSection.tree,
        sectionFor(plan, sectionKey).tree,
    );
    const storedThirdSet = savedTree && thirdWeaponSets.includes(sectionKey);
    const storedThirdRing = savedTree && thirdRings.includes(sectionKey);
    const storedOptions = savedTree ? phaseEquipments[sectionKey] : undefined;
    const hasBodyRunes = currentSection.items.bodyRunes?.some(Boolean) ?? false;
    const storedEquipment = useMemo(
        () => ({
            weaponSets: storedThirdSet ? (3 as const) : (2 as const),
            thirdRing: storedThirdRing,
            charmSlots: 0,
            offHandRules: [],
            // Shown for the runes planned until the tree says.
            tattoos: hasBodyRunes,
            ...storedOptions,
        }),
        [storedThirdSet, storedThirdRing, storedOptions, hasBodyRunes],
    );
    const equipment = usePhaseEquipment(
        treeData,
        currentSection.tree,
        storedEquipment,
    );

    // The chosen class/ascendancy drives the gallery gate, the header label and the
    // faded backdrop, and the portrait is the game's own centre art. The display name
    // needs no tree: a gallery pick already stores it, and a stored internal id was
    // resolved server-side (see `ascendancyName`).
    const build = data.build as PlanBuild;
    const selectedAscName = ascendancyLabel(
        classes,
        build.className,
        build.ascendId,
        resolvedAscName ?? ascendancyName,
    );
    const ascendancy = findAscendancy(
        classes ?? [],
        build.className,
        build.ascendId,
    );
    const itemSkills = useMemo(
        () =>
            attempt(
                () => itemSkillIds(currentSection.items.slots ?? {}, refMap),
                new Set<string>(),
            ),
        [currentSection.items.slots, refMap],
    );
    const weaponSet = useWeaponSet(
        currentSection.items.slots ?? {},
        equipment.weaponSets === 3,
    );
    const levelBonuses = usePhaseSkillLevels(
        currentSection,
        refMap,
        modMap,
        skillLevelPassives,
        weaponSet.active,
    );
    const attributes = usePhaseAttributes(
        treeData,
        build,
        currentSection,
        refMap,
        modMap,
        weaponSet.active,
    );
    // The skills the ascendancy gives each shown phase, which its gems then have.
    const phaseSkills = useMemo(
        () =>
            Object.fromEntries(
                (data.mode === 'single'
                    ? [SINGLE_KEY]
                    : data.tabs.map((tab) => tab.id)
                ).map((key) => [
                    key,
                    givenSkills?.(
                        { build: data.build, sections: data.sections },
                        key,
                    ) ?? [],
                ]),
            ),
        [data.mode, data.tabs, data.sections, data.build, givenSkills],
    );
    const ascendancySkills = phaseSkills[sectionKey];

    useEffect(
        () =>
            resolveReferences(
                Object.values(phaseSkills)
                    .flat()
                    .map((id) => ({ type: 'gem' as const, id })),
            ),
        [phaseSkills, resolveReferences],
    );

    const portrait =
        classes && build.className
            ? classPortraitUrl(classes, build.className, build.ascendId)
            : null;

    /** Persist an updated section set under the active key, preserving every other
     *  branch's reference (structural sharing) so unrelated components don't re-render. */
    function setSection(section: PlanSection): void {
        setPlanData((previous) => ({
            ...previous,
            sections: { ...previous.sections, [sectionKey]: section },
        }));
    }

    function setGroup(key: SectionKey, group: PlanGroup): void {
        const { tree, gems } = currentSection;
        const isTreeChanged =
            key === 'tree' &&
            (group.allocation !== tree.allocation ||
                group.questRewards !== tree.questRewards);

        setSection({
            ...currentSection,
            gems: isTreeChanged ? withoutAttributes(gems) : gems,
            [key]: group,
        });
    }

    function setSlots(slots: Record<string, ItemPlan>): void {
        const { items, gems } = currentSection;

        // Taking the weapons out of the shown set must not turn to another.
        if (firstWeaponSet(slots) !== firstWeaponSet(items.slots ?? {})) {
            weaponSet.select(weaponSet.active);
        }

        setSection({
            ...currentSection,
            items: {
                ...items,
                slots,
                offSlots: offSlotsAfter(
                    items.offSlots,
                    items.slots ?? {},
                    slots,
                ),
            },
            gems: {
                ...(isSameGear(items.slots ?? {}, slots)
                    ? gems
                    : withoutAttributes(gems)),
                groups: withItemsChanged(
                    gems.groups ?? [],
                    items.slots ?? {},
                    slots,
                ),
            },
        });
    }

    // The active section key, mirrored into a ref so the memoised tree handler always
    // targets the current phase without being re-created every render.
    const sectionKeyRef = useRef(sectionKey);
    useEffect(() => {
        sectionKeyRef.current = sectionKey;
    });

    // A stable allocation handler so <PlannerTree> can be memoised and stay idle while
    // the author types elsewhere. The functional state update touches only the active
    // phase's tree, leaving every other branch's reference intact. The tree data comes
    // from the canvas that emitted the edit - this page never loads it itself, so the
    // download stays deferred until the tree frame nears the viewport.
    const handleTreeAllocationChange = useCallback(
        (allocation: TreeAllocation, treeData: TreeData) => {
            setPlanData((previous) => {
                const key = sectionKeyRef.current;
                const section = previous.sections[key] ?? emptySection();
                const notablePriority = reconcileNotablePriority(
                    section.tree.notablePriority ?? [],
                    allocation.allocated,
                    treeData,
                );

                const groups = withoutLostSkills(
                    section.gems.groups ?? [],
                    ascendancySkillIds(
                        grantedSkills,
                        ascendancy,
                        section.tree.allocation,
                    ),
                    ascendancySkillIds(grantedSkills, ascendancy, allocation),
                );

                return {
                    ...previous,
                    sections: {
                        ...previous.sections,
                        [key]: {
                            ...section,
                            gems: {
                                ...withoutAttributes(section.gems),
                                groups,
                            },
                            tree: {
                                ...section.tree,
                                allocation,
                                notablePriority,
                                attributeOptions: attributeOptionsAfter(
                                    section.tree.attributeOptions,
                                    allocation,
                                ),
                            },
                        },
                    },
                };
            });
        },
        [setPlanData, grantedSkills, ascendancy],
    );

    // Stable for the same reason as the allocation handler above.
    const handleQuestRewardsChange = useCallback(
        (questRewards: number[]) => {
            setPlanData((previous) => {
                const key = sectionKeyRef.current;
                const section = previous.sections[key] ?? emptySection();

                return {
                    ...previous,
                    sections: {
                        ...previous.sections,
                        [key]: {
                            ...section,
                            gems: withoutAttributes(section.gems),
                            tree: { ...section.tree, questRewards },
                        },
                    },
                };
            });
        },
        [setPlanData],
    );

    useEffect(() => {
        // Whatever changed them (a class picked, a passive allocated, an import, a restored
        // draft), the plan follows.

        setPlanData((previous) =>
            withPhaseSkills(previous, phaseSkills, refMap, ({ tree }, gem) =>
                ascendancySkillSource(
                    grantedSkills,
                    ascendancy,
                    tree.allocation,
                    gem,
                ),
            ),
        );
    }, [setPlanData, phaseSkills, refMap, grantedSkills, ascendancy]);

    function setMode(next: PlanMode): void {
        setPlanData((previous) => ({ ...previous, mode: next }));
    }

    // After picking a class/ascendancy from the gallery, jump back to the top
    // and drop the cursor straight into the name field.
    const nameInputRef = useRef<HTMLTextAreaElement>(null);
    const focusNameAfterPick = useRef(false);

    useEffect(() => {
        if (build.className && focusNameAfterPick.current) {
            focusNameAfterPick.current = false;
            window.scrollTo({ top: 0 });
            nameInputRef.current?.focus();
        }
    }, [build.className]);

    function pickBuild(next: PlanBuild): void {
        focusNameAfterPick.current = true;
        setBuild(next);
    }

    /** Seed the editor from a PoB import (mapped server-side, not yet saved): load its
     *  whole plan into local state and open the editor. The gem/mod/rune references
     *  resolve lazily via the effects above. The author saves it like any fresh plan. */
    function loadImported(
        importedTitle: string,
        imported: PlanData,
        report: ImportReport,
        importedAscendancyName: string | null,
        importId: string | null,
    ): void {
        setPlanData(() => ({
            title: importedTitle,
            description: imported.description,
            mode: imported.mode,
            build: imported.build,
            tabs: imported.tabs,
            sections: imported.sections,
            importId,
        }));
        setImportReport(report);
        setResolvedAscName(importedAscendancyName);
        setActiveTabId(imported.tabs[0]?.id ?? 'act-1');
        window.scrollTo({ top: 0 });
    }

    /** Set the build; changing class invalidates every phase's tree (class-specific
     *  nodes), so drop all allocations when the class changes. */
    function setBuild(picked: PlanBuild): void {
        const next = { ...data.build, ...picked };

        if (next.className === data.build.className) {
            setPlanData((previous) => ({ ...previous, build: next }));

            return;
        }

        setPlanData((previous) => {
            const cleared: Record<string, PlanSection> = {};

            for (const [key, section] of Object.entries(previous.sections)) {
                cleared[key] = {
                    ...section,
                    tree: { ...section.tree, allocation: emptyAllocation() },
                };
            }

            return { ...previous, build: next, sections: cleared };
        });
    }

    /** Add a phase under the name given, inheriting the currently last
     *  tab's whole plan - paper-doll, gems, tree and every priority/note. */
    function addTab(label: string): void {
        const tab = namedPhaseTab(tabs, label);

        if (!tab) {
            return;
        }

        const previousId = tabs[tabs.length - 1].id;
        const inherited = clonePlanSection(
            sectionFor(data as PlanData, previousId),
        );

        setPlanData((previous) => ({
            ...previous,
            tabs: [...previous.tabs, tab],
            sections: { ...previous.sections, [tab.id]: inherited },
        }));
        setActiveTabId(tab.id);
    }

    function renameTab(id: string, label: string): void {
        setPlanData((previous) => ({
            ...previous,
            tabs: previous.tabs.map((tab) =>
                tab.id === id ? { ...tab, label } : tab,
            ),
        }));
    }

    /** Move a phase one slot left/right - phases are freely orderable, no fixed
     *  sequence is enforced. */
    function handleMoveTab(id: string, direction: 'left' | 'right'): void {
        setPlanData((previous) => ({
            ...previous,
            tabs: moveTab(previous.tabs, id, direction),
        }));
    }

    /** Remove a phase. At least one phase always remains. */
    function handleRemoveTab(id: string): void {
        const remaining = removeTab(tabs, id);

        if (remaining === tabs) {
            return;
        }

        setPlanData((previous) => {
            const nextSections = { ...previous.sections };
            delete nextSections[id];

            return {
                ...previous,
                tabs: removeTab(previous.tabs, id),
                sections: nextSections,
            };
        });

        if (activeTabId === id) {
            setActiveTabId(fallbackActiveTabId(tabs, remaining, id));
        }
    }

    /**
     * Start over with a brand-new build. This navigates to the create editor rather
     * than wiping state in place: on an existing plan the slug/token in the URL still
     * belong to the saved build, so a refresh would otherwise resurrect its share
     * panel and re-save over it. A fresh create page (slug null) has no such baggage -
     * the next save mints a new plan. Both drafts are dropped so nothing restores.
     */
    function clearBuild(): void {
        if (
            !window.confirm(
                'Clear the whole build? This starts a fresh build and drops the saved draft. It cannot be undone.',
            )
        ) {
            return;
        }

        clearDraft(draftKey);

        if (draftKeyOverride === undefined) {
            clearDraft(draftKeyFor(null));
        }

        router.visit(planner.create.url());
    }

    function submit(event: React.FormEvent): void {
        event.preventDefault();

        // The plan content lives in local state, so fold it into the request payload at
        // submit time. The edit is authorised by the unlocked session (never a token in
        // the body), so nothing secret rides along. The patch the editor loaded with
        // lets the server refuse a save made on data whose era has since moved on.
        form.transform(() => ({
            schemaVersion: PLAN_SCHEMA_VERSION,
            ...data,
            gamePatch,
        }));

        // On a successful save the server copy is now authoritative, so drop the
        // draft. For a new plan this clears the shared "new" draft before the
        // redirect carries the author to the slug-scoped editor.
        const options = {
            preserveScroll: true,
            onSuccess: (page: SavedPage) => {
                clearDraft(draftKey);

                if (pageMode === 'create') {
                    track('plan-create');

                    return;
                }

                track('plan-update');
                // Edits made while the request ran stay unsaved, on top of this save.
                markSaved(data, savedVersionOf(page));
            },
        };

        if (pageMode === 'create') {
            noteSavingDraft(draftKey);
            form.post(planner.store.url(), options);

            return;
        }

        if (slug) {
            form.put(planner.update.url({ plan: slug }), options);
        }
    }

    if (isComparing) {
        return <PlanSkeleton />;
    }

    const exportTool = (
        <PobExportTool
            source={{
                url: planner.export.url(),
                body: {
                    schemaVersion: PLAN_SCHEMA_VERSION,
                    ...data,
                    gamePatch,
                    phase: activeTabId,
                },
            }}
            hasPhases={mode === 'phases'}
            isEmpty={!hasPlannedContent(data)}
        />
    );

    const alerts = (
        <>
            {notice}
            {decision && <DraftChoice noun="build" decision={decision} />}
        </>
    );

    return (
        <form onSubmit={submit} className="relative page-width pt-8 pb-28">
            <Head
                title={
                    pageMode === 'create'
                        ? 'PoE2 Build Planner'
                        : `Edit - ${title}`
                }
            />

            <ReferencesProvider map={refMap} addReference={addReference}>
                <ModsProvider map={modMap} addMod={addMod}>
                    {build.className && (
                        <PhaseTabs
                            mode={mode}
                            tabs={tabs}
                            activeTabId={activeTabId}
                            editable
                            onSelectTab={setActiveTabId}
                            onSetMode={setMode}
                            onAddTab={addTab}
                            onRenameTab={renameTab}
                            onMoveTab={handleMoveTab}
                            onRemoveTab={handleRemoveTab}
                        />
                    )}

                    {build.className && (
                        <PortraitBackdrop portrait={portrait} />
                    )}

                    <div
                        className={`planner-reading relative ${build.className ? 'section-nav-room' : ''} ${treeFullscreen ? 'z-[50]' : 'z-10'}`}
                    >
                        {!build.className && alerts}
                        {slug && editToken && (
                            <SavedLinks
                                noun="build"
                                publicUrl={planner.show.url({ plan: slug })}
                                editUrl={planner.edit.url({ plan: slug })}
                                token={editToken}
                            />
                        )}
                        {showImport && (
                            <PobImportPanel
                                initialCode={handedCode}
                                replacesDraft={Boolean(build.className)}
                                onImported={(
                                    importedTitle,
                                    imported,
                                    report,
                                    importedAscendancyName,
                                    importId,
                                ) => {
                                    loadImported(
                                        importedTitle,
                                        imported,
                                        report,
                                        importedAscendancyName,
                                        importId,
                                    );
                                    closeImport();
                                }}
                                onClose={closeImport}
                            />
                        )}
                        {!build.className ? (
                            // A fresh plan can start from a PoB import (opened as a
                            // modal); an existing one is already past the class gate.
                            <BuildClassGallery
                                onPick={pickBuild}
                                onImport={
                                    pageMode === 'create'
                                        ? () => setShowImport(true)
                                        : undefined
                                }
                            />
                        ) : (
                            <>
                                <PlanHeader
                                    eyebrow="Build planner"
                                    className={build.className}
                                    ascendancyName={selectedAscName}
                                    name={
                                        <PlanNameField
                                            ref={nameInputRef}
                                            value={data.title}
                                            onChange={(title) =>
                                                setPlanData((previous) => ({
                                                    ...previous,
                                                    title,
                                                }))
                                            }
                                            error={formErrors.title}
                                        />
                                    }
                                    description={data.description}
                                    onDescriptionChange={(description) =>
                                        setPlanData((previous) => ({
                                            ...previous,
                                            description,
                                        }))
                                    }
                                    descriptionError={formErrors.description}
                                    actions={
                                        <>
                                            <Button
                                                type="submit"
                                                variant="primary"
                                                disabled={form.processing}
                                                size="tall"
                                                className="max-lg:grow"
                                            >
                                                {form.processing
                                                    ? 'Saving…'
                                                    : pageMode === 'create'
                                                      ? 'Save & get link'
                                                      : 'Save changes'}
                                            </Button>
                                            {exportTool}
                                            <Button
                                                onClick={clearBuild}
                                                size="tall"
                                                className="px-0 [text-shadow:0_1px_8px_#05080c] max-lg:grow"
                                            >
                                                New build
                                            </Button>
                                        </>
                                    }
                                    tools={
                                        slug &&
                                        editToken && (
                                            <PlanTools
                                                slug={slug}
                                                token={editToken}
                                            />
                                        )
                                    }
                                >
                                    {alerts}
                                    {/* What a PoB import couldn't map, per item - stays until dismissed. */}
                                    {importReport && (
                                        <DroppedModsNotice
                                            report={importReport}
                                            onDismiss={() =>
                                                setImportReport(null)
                                            }
                                        />
                                    )}
                                    <SaveProblems
                                        errors={form.errors}
                                        tabs={tabs}
                                    />
                                    {/* The game data moved to a new era since the editor
                                    opened: the save is refused until a reload. */}
                                    {[formErrors.gamePatch, formErrors.tabs]
                                        .filter((error) => error !== undefined)
                                        .map((error) => (
                                            <p
                                                key={error}
                                                className="notice notice-bad mb-4 px-4 py-2.5 text-[17px] text-[var(--pl-danger-lit)]"
                                            >
                                                {error}
                                            </p>
                                        ))}
                                </PlanHeader>

                                <CharacterLevelProvider
                                    value={
                                        currentSection.gems.characterLevel ??
                                        null
                                    }
                                >
                                    <SocketedSupportsProvider
                                        groups={
                                            currentSection.gems.groups ?? []
                                        }
                                    >
                                        <div className="mt-10 flex flex-col gap-12 lg:mt-12 lg:gap-14">
                                            {SECTION_KEYS.map((key) => (
                                                <SectionEditor
                                                    key={`${sectionKey}:${key}`}
                                                    sectionKey={key}
                                                    build={build}
                                                    group={currentSection[key]}
                                                    onChange={(group) =>
                                                        setGroup(key, group)
                                                    }
                                                    visual={
                                                        key === 'tree' ? (
                                                            <PlannerTree
                                                                editable
                                                                build={
                                                                    data.build as PlanBuild
                                                                }
                                                                allocation={
                                                                    currentSection
                                                                        .tree
                                                                        .allocation ??
                                                                    emptyAllocation()
                                                                }
                                                                onAllocationChange={
                                                                    handleTreeAllocationChange
                                                                }
                                                                questRewards={
                                                                    currentSection
                                                                        .tree
                                                                        .questRewards
                                                                }
                                                                onQuestRewardsChange={
                                                                    handleQuestRewardsChange
                                                                }
                                                                onFullscreenChange={
                                                                    setTreeFullscreen
                                                                }
                                                            />
                                                        ) : key === 'items' ? (
                                                            <PlannerEquipment
                                                                editable
                                                                bodyRunes={
                                                                    currentSection
                                                                        .items
                                                                        .bodyRunes
                                                                }
                                                                onBodyRunes={(
                                                                    bodyRunes,
                                                                ) =>
                                                                    setSection({
                                                                        ...currentSection,
                                                                        items: {
                                                                            ...currentSection.items,
                                                                            bodyRunes,
                                                                        },
                                                                        gems: withoutAttributes(
                                                                            currentSection.gems,
                                                                        ),
                                                                    })
                                                                }
                                                                tattoos={
                                                                    equipment.tattoos
                                                                }
                                                                charmSlots={
                                                                    equipment.charmSlots
                                                                }
                                                                offHandRules={
                                                                    equipment.offHandRules
                                                                }
                                                                weaponSet={
                                                                    weaponSet
                                                                }
                                                                thirdRing={
                                                                    equipment.thirdRing
                                                                }
                                                                slots={
                                                                    currentSection
                                                                        .items
                                                                        .slots ??
                                                                    {}
                                                                }
                                                                onChange={(
                                                                    slots,
                                                                ) =>
                                                                    setSlots(
                                                                        slots,
                                                                    )
                                                                }
                                                            />
                                                        ) : key === 'gems' ? (
                                                            <PlannerGems
                                                                editable
                                                                groups={
                                                                    currentSection
                                                                        .gems
                                                                        .groups ??
                                                                    []
                                                                }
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
                                                                    currentSection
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
                                                                    currentSection
                                                                        .gems
                                                                        .characterLevel
                                                                }
                                                                onChange={(
                                                                    groups,
                                                                ) =>
                                                                    setGroup(
                                                                        'gems',
                                                                        {
                                                                            ...currentSection.gems,
                                                                            groups,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        ) : undefined
                                                    }
                                                />
                                            ))}
                                        </div>
                                    </SocketedSupportsProvider>
                                </CharacterLevelProvider>
                            </>
                        )}

                        {build.className && !treeFullscreen && (
                            <SectionNav sections={['name', ...SECTION_KEYS]} />
                        )}
                    </div>
                </ModsProvider>
            </ReferencesProvider>
        </form>
    );
}
