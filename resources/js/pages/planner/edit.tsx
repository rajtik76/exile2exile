import { Head, router, useForm } from '@inertiajs/react';
import type { TreeData } from '@poe2-toolkit/tree-core';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import {
    useLiveGameVersion,
    versionedEyebrow,
} from '@/components/build/GameVersion';
import BuildClassGallery from '@/components/planner/BuildClassGallery';
import DroppedModsNotice from '@/components/planner/DroppedModsNotice';
import MarkdownField from '@/components/planner/MarkdownField';
import { ModsProvider } from '@/components/planner/ModsContext';
import PhaseTabs from '@/components/planner/PhaseTabs';
import PlanConversionReport from '@/components/planner/PlanConversionReport';
import type { PlanConversion } from '@/components/planner/PlanConversionReport';
import PlannerEquipment from '@/components/planner/PlannerEquipment';
import PlannerGems from '@/components/planner/PlannerGems';
import PlannerTree from '@/components/planner/PlannerTree';
import PobImportPanel from '@/components/planner/PobImportPanel';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import SaveProblems from '@/components/planner/SaveProblems';
import ScrollToTop from '@/components/planner/ScrollToTop';
import SectionEditor from '@/components/planner/SectionEditor';
import SharePanel from '@/components/planner/SharePanel';
import { SocketedSupportsProvider } from '@/components/planner/SocketedSupportsContext';
import { Modal } from '@/components/planner/ui/Overlay';
import { Panel } from '@/components/planner/ui/Panel';
import { Eyebrow } from '@/components/planner/ui/Text';
import Button from '@/components/ui/button';
import { TextInput } from '@/components/ui/field';
import { useRequestOnce } from '@/hooks/use-request-once';
import { track } from '@/lib/analytics';
import {
    ascendancySkillIds,
    itemSkillIds,
    withoutLostSkills,
    withPhaseSkills,
} from '@/lib/ascendancySkills';
import {
    ascendancyLabel,
    classPortraitUrl,
    findAscendancy,
    useClassCatalog,
} from '@/lib/classCatalog';
import { xsrfToken } from '@/lib/csrf';
import { useLoadedGameData } from '@/lib/gameEra';
import { enchantRefs } from '@/lib/itemTooltip';
import type { ModInfo, ModMap } from '@/lib/modLines';
import { phaseEquipment } from '@/lib/phaseEquipment';
import type { StoredPhaseEquipment } from '@/lib/phaseEquipment';
import { migratePlanTrees } from '@/lib/planMigration';
import {
    activeSectionKey,
    clearDraft,
    clonePlanSection,
    conversionDraftKeyFor,
    draftKeyFor,
    emptyAllocation,
    emptySection,
    fallbackActiveTabId,
    loadDraft,
    moveTab,
    nextPhaseTab,
    removeTab,
    saveDraft,
    sameTreeAllocation,
    sectionFor,
    SECTION_KEYS,
    SINGLE_KEY,
} from '@/lib/planner';
import type { PlanDraft } from '@/lib/planner';
import { collectTokens, refKey } from '@/lib/planReferences';
import type {
    PlanReference,
    ReferenceMap,
    RefType,
} from '@/lib/planReferences';
import { takePobCode } from '@/lib/pobCode';
import { useAscendancySkills } from '@/lib/tooltipData';
import { loadTreeData, patchTree } from '@/lib/tree-scene';
import { reconcileNotablePriority } from '@/lib/treeNotables';
import { useSettledTreeData, useTreeData } from '@/lib/useTreeData';
import planner from '@/routes/planner';
import { resolve as resolveMods } from '@/routes/planner/mods';
import { resolve as resolveReferences } from '@/routes/planner/references';
import type {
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
    if (props.conversion) {
        return <ConvertedPlan {...props} conversion={props.conversion} />;
    }

    return <PlannerEdit {...props} />;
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
            <p className="pl-text-sm mx-auto max-w-lg px-4 pt-16 text-[var(--pl-danger-lit)]">
                The build could not be converted: {error}. Reload the page to
                try again.
            </p>
        );
    }

    if (migration === null) {
        return (
            <div className="mx-auto max-w-5xl px-4 pt-8">
                <div className="h-96 w-full animate-pulse rounded-[var(--pl-radius)] bg-[var(--pl-panel-2)]" />
            </div>
        );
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
    conversion?: PlanConversion | null;
}

/** A JSON answer to a JSON request; rejects for any but a successful one. */
async function postJson<T>(url: string, body: unknown): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    return response.json() as Promise<T>;
}

interface PlanContent {
    title: string;
    description: string;
    mode: PlanMode;
    build: PlanBuild;
    tabs: PlanTab[];
    sections: Record<string, PlanSection>;
}

/** The editable plan content: the draft's fields where present, the server copy otherwise. */
function planContentFrom(
    draft: PlanDraft | null,
    plan: PlanData,
    title: string,
): PlanContent {
    return {
        title: draft?.title ?? title,
        description: draft?.description ?? plan.description,
        mode: (draft?.mode ?? plan.mode) as PlanMode,
        build: (draft?.build ?? plan.build) as PlanBuild,
        tabs: (draft?.tabs ?? plan.tabs) as PlanTab[],
        sections: (draft?.sections ?? plan.sections) as Record<
            string,
            PlanSection
        >,
    };
}

function PlannerEdit({
    mode: pageMode,
    slug,
    editToken,
    plan,
    title,
    references,
    mods,
    ascendancyName,
    thirdWeaponSets = [],
    thirdRings = [],
    phaseEquipment: phaseEquipments = {},
    draftKeyOverride,
    notice = null,
}: PlannerEditProps & { draftKeyOverride?: string; notice?: ReactNode }) {
    const { patch: gamePatch, era: gameEra } = useLoadedGameData();
    const liveVersion = useLiveGameVersion();
    const draftKey =
        draftKeyOverride ?? draftKeyFor(pageMode === 'edit' ? slug : null);

    // The reference map (icon/tooltip/flavour for each token) is display-only data,
    // never persisted: only the token id lives in the text. Seeded from the server's
    // live resolution of saved tokens; tokens restored from a draft but not yet in
    // the map are re-resolved live below, so references can never go stale.
    const [refMap, setRefMap] = useState<ReferenceMap>(() => ({
        ...references,
    }));

    const addReference = useCallback((reference: PlanReference): void => {
        setRefMap((previous) => {
            const key = refKey(reference.type, reference.id);

            return previous[key] ? previous : { ...previous, [key]: reference };
        });
    }, []);

    // The mod map (tier line, ranges, type for each stored affix id) is display-only,
    // like the reference map: only the mod id and rolled values are persisted. Seeded
    // from the server's resolution of saved ids; ids restored from a draft but not yet
    // in the map are re-resolved live below. The picker adds a freshly picked mod itself.
    const [modMap, setModMap] = useState<ModMap>(() => ({ ...mods }));

    const addMod = useCallback((mod: ModInfo): void => {
        setModMap((previous) =>
            previous[mod.id] ? previous : { ...previous, [mod.id]: mod },
        );
    }, []);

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

    // The first render always matches the server copy: a draft lives in localStorage,
    // which the server render cannot see, so seeding from it here would break hydration.
    const [data, setPlanData] = useState<PlanContent>(() =>
        planContentFrom(null, plan, title),
    );

    const [activeTabId, setActiveTabId] = useState<string>(
        plan.tabs[0]?.id ?? 'act-1',
    );

    // An import replaces the whole build in this session and stores GGG's internal
    // ascendancy id, so the `ascendancyName` prop (resolved for the *saved* plan) no
    // longer describes it - the import response brings its own resolved name along. It
    // rides in the draft too, so a refresh before the first save does not lose the label
    // (nothing on the client can turn `Mercenary2` back into `Witchhunter`).
    const [resolvedAscName, setResolvedAscName] = useState<string | null>(null);

    // A draft autosaved before the last save survives a hard refresh; when present it
    // replaces the server copy once mounted, so unsaved work isn't lost. The token is
    // never taken from the draft - it always comes fresh from props.
    useEffect(() => {
        const saved = loadDraft(draftKey, gameEra);

        if (saved === null) {
            return;
        }

        // Reading localStorage after hydration is the point here, not a render-time
        // decision, so the rule's usual objection doesn't apply.

        setPlanData(planContentFrom(saved, plan, title));
        setActiveTabId(saved.activeTabId ?? plan.tabs[0]?.id ?? 'act-1');
        setResolvedAscName(saved.ascendancyName ?? null);
        // Mount only: later prop updates are handled by the slug re-seed below.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const { request: requestReferences, forget: forgetReferences } =
        useRequestOnce();
    const { request: requestMods, forget: forgetMods } = useRequestOnce();

    // Create and edit both render this same 'planner/edit' component, so an Inertia
    // visit between them (e.g. a fresh plan created by PoB import redirecting into the
    // editor) reuses this mounted instance and only swaps props - it never remounts, so
    // the state seeded on mount keeps the previous page's plan (a blank build, hence
    // the class gallery). Re-seed the whole editor from the new props whenever the
    // plan identity (its slug) changes, honouring any draft saved for that slug.
    const loadedSlug = useRef(slug);
    useEffect(() => {
        if (loadedSlug.current === slug) {
            return;
        }

        loadedSlug.current = slug;
        const fresh = loadDraft(
            draftKeyFor(pageMode === 'edit' ? slug : null),
            gameEra,
        );

        setPlanData(planContentFrom(fresh, plan, title));
        setActiveTabId(fresh?.activeTabId ?? plan.tabs[0]?.id ?? 'act-1');
        setRefMap({ ...references });
        setModMap({ ...mods });
        forgetReferences();
        forgetMods();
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
    // Author-mod lines a PoB import couldn't map, kept until the author dismisses them.
    const [droppedMods, setDroppedMods] = useState<Record<string, string[]>>(
        {},
    );
    // Whether the passive tree is currently fullscreen - hides the ScrollToTop
    // waypoint for the duration, since there's nothing to scroll to while the
    // tree fills the screen (see `PlannerTree`'s `onFullscreenChange`).
    const [treeFullscreen, setTreeFullscreen] = useState(false);
    // The class opened in the gallery (before an ascendancy is picked), so its base
    // portrait can back the page while the author browses.
    const [galleryClass, setGalleryClass] = useState<string | null>(null);

    // Mirror every edit into the draft so a refresh can restore it. Only the text
    // (tokens included) is stored - never resolved reference data. Debounced: a draft
    // serialises the whole plan (every phase's sections + allocations) to localStorage,
    // so doing it per keystroke stutters fast typing - save once typing settles.
    useEffect(() => {
        const timer = window.setTimeout(() => {
            saveDraft(draftKey, {
                title: data.title,
                description: data.description,
                mode: data.mode,
                build: data.build as PlanBuild,
                tabs: data.tabs as PlanTab[],
                sections: data.sections as Record<string, PlanSection>,
                activeTabId,
                ascendancyName: resolvedAscName,
                gameEra,
            });
        }, 400);

        return () => window.clearTimeout(timer);
    }, [draftKey, data, activeTabId, resolvedAscName, gameEra]);

    // Resolve any reference token present in the text but not yet in the map (e.g.
    // tokens restored from a draft on a hard refresh, or pasted) to live catalogue
    // data. Freshly picked tokens are already added by the picker.
    const resolveMissing = useCallback(
        (tokens: readonly { type: RefType; id: string }[]): void => {
            const missing = new Map(
                tokens
                    .map(
                        (token) =>
                            [refKey(token.type, token.id), token] as const,
                    )
                    .filter(([key]) => !refMap[key]),
            );

            requestReferences([...missing.keys()], async (keys) => {
                const { references: resolved } = await postJson<{
                    references?: ReferenceMap;
                }>(resolveReferences.url(), {
                    refs: keys.map((key) => missing.get(key)),
                });

                if (resolved && Object.keys(resolved).length > 0) {
                    setRefMap((previous) => ({ ...previous, ...resolved }));
                }
            });
        },
        [refMap, requestReferences],
    );

    useEffect(() => {
        const sections = data.sections as Record<string, PlanSection>;
        const texts = [
            data.description,
            ...Object.values(sections).flatMap((section) =>
                SECTION_KEYS.map((key) => section[key]?.notes ?? ''),
            ),
        ];

        // References come from text tokens, equipment slots (base, runes, jewels, enchantments) and gems.
        const slotRefs = Object.values(sections).flatMap((section) =>
            Object.values(section.items?.slots ?? {}).flatMap((item) => [
                ...(item.base ? [item.base] : []),
                ...item.sockets.filter((socket) => socket !== null),
                ...(item.jewels ?? []).flatMap((jewel) =>
                    jewel ? [jewel.base] : [],
                ),
                ...enchantRefs(item),
            ]),
        );
        const gemRefs = Object.values(sections).flatMap((section) =>
            (section.gems?.groups ?? []).flatMap((group) => group.gems),
        );

        resolveMissing([...collectTokens(texts), ...slotRefs, ...gemRefs]);
    }, [data, resolveMissing]);

    // Resolve any stored affix id present in an equipment slot but not yet in the mod
    // map (e.g. ids restored from a draft on refresh) to its live tier line. Freshly
    // picked mods are already added by the picker.
    useEffect(() => {
        const sections = data.sections as Record<string, PlanSection>;
        const missing = Object.values(sections)
            .flatMap((section) => Object.values(section.items?.slots ?? {}))
            .flatMap((item) => [
                ...item.stats,
                ...(item.jewels ?? []).flatMap((jewel) => jewel?.stats ?? []),
            ])
            .map((stat) => stat.modId)
            .filter((id): id is string => Boolean(id) && !modMap[id!]);

        requestMods(missing, async (ids) => {
            const { mods: resolved } = await postJson<{ mods?: ModMap }>(
                resolveMods.url(),
                { ids },
            );

            if (resolved && Object.keys(resolved).length > 0) {
                setModMap((previous) => ({ ...previous, ...resolved }));
            }
        });
    }, [data, modMap, requestMods]);

    // The tree once its own section has loaded it: reading it here must not start
    // the download, or the section's lazy mount would be for nothing.
    const treeData = useSettledTreeData();
    const mode = data.mode as PlanMode;
    const tabs = data.tabs as PlanTab[];
    const sectionKey = activeSectionKey(mode, activeTabId);
    const currentSection = sectionFor(data as PlanData, sectionKey);
    // What the phase's tree lets its gear use (`phaseEquipment`): a third
    // weapon set (Manifold Master), a third ring (Unfurled Finger), more charm slots, an off
    // hand beside a two-handed weapon (Giant's Blood). From the tree once it is loaded (it follows every
    // tree edit). Until then the server's answer on the third set and ring holds only
    // while the phase's tree is still the saved one - a restored draft or an import may
    // have changed it, and gear already planned shows either way.
    const savedTree = sameTreeAllocation(
        currentSection.tree.allocation,
        sectionFor(plan, sectionKey).tree.allocation,
    );
    const equipment =
        treeData !== null
            ? phaseEquipment(treeData, currentSection.tree)
            : {
                  weaponSets:
                      thirdWeaponSets.includes(sectionKey) && savedTree
                          ? (3 as const)
                          : (2 as const),
                  thirdRing: thirdRings.includes(sectionKey) && savedTree,
                  charmSlots: 0,
                  offHandRules: [],
                  ...(savedTree && phaseEquipments[sectionKey]),
              };

    // The chosen class/ascendancy drives the gallery gate, the header label and the
    // faded backdrop, and the portrait is the game's own centre art. The display name
    // needs no tree: a gallery pick already stores it, and a stored internal id was
    // resolved server-side (see `ascendancyName`).
    const build = data.build as PlanBuild;
    const { classes } = useClassCatalog();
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
        () => itemSkillIds(currentSection.items.slots ?? {}, refMap),
        [currentSection.items.slots, refMap],
    );
    const grantedSkills = useAscendancySkills();
    // The skills the ascendancy gives each shown phase, which its gems then have.
    const phaseSkills = useMemo(
        () =>
            Object.fromEntries(
                (data.mode === 'single'
                    ? [SINGLE_KEY]
                    : data.tabs.map((tab) => tab.id)
                ).map((key) => [
                    key,
                    ascendancySkillIds(
                        grantedSkills,
                        ascendancy,
                        data.sections[key]?.tree.allocation,
                    ),
                ]),
            ),
        [data.mode, data.tabs, data.sections, ascendancy, grantedSkills],
    );
    const ascendancySkills = phaseSkills[sectionKey];

    useEffect(
        () =>
            resolveMissing(
                Object.values(phaseSkills)
                    .flat()
                    .map((id) => ({ type: 'gem' as const, id })),
            ),
        [phaseSkills, resolveMissing],
    );

    const portraitClass = build.className ?? galleryClass;
    const portrait =
        classes && portraitClass
            ? classPortraitUrl(
                  classes,
                  portraitClass,
                  build.className ? build.ascendId : null,
              )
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
        setSection({ ...currentSection, [key]: group });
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
                            gems: { ...section.gems, groups },
                            tree: {
                                ...section.tree,
                                allocation,
                                notablePriority,
                            },
                        },
                    },
                };
            });
        },
        [setPlanData, grantedSkills, ascendancy],
    );

    useEffect(() => {
        // Whatever changed them (a class picked, a passive allocated, an import, a restored
        // draft), the plan follows.

        setPlanData((previous) =>
            withPhaseSkills(previous, phaseSkills, refMap),
        );
    }, [phaseSkills, refMap]);

    function setMode(next: PlanMode): void {
        setPlanData((previous) => ({ ...previous, mode: next }));
    }

    // After picking a class/ascendancy from the gallery, jump back to the top
    // and drop the cursor straight into the name field.
    const nameInputRef = useRef<HTMLInputElement>(null);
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
        importedDroppedMods: Record<string, string[]>,
        importedAscendancyName: string | null,
    ): void {
        setPlanData({
            title: importedTitle,
            description: imported.description,
            mode: imported.mode,
            build: imported.build,
            tabs: imported.tabs,
            sections: imported.sections,
        });
        setDroppedMods(importedDroppedMods);
        setResolvedAscName(importedAscendancyName);
        setActiveTabId(imported.tabs[0]?.id ?? 'act-1');
        window.scrollTo({ top: 0 });
    }

    /** Set the build; changing class invalidates every phase's tree (class-specific
     *  nodes), so drop all allocations when the class changes. */
    function setBuild(next: PlanBuild): void {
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

    /** Add the next suggested phase (prefilled per the fixed act order, or a fresh
     *  custom phase once every base phase is in use), inheriting the currently last
     *  tab's whole plan - paper-doll, gems, tree and every priority/note. */
    function addTab(): void {
        const tab = nextPhaseTab(tabs);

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
        form.transform(() => ({ ...data, gamePatch }));

        // On a successful save the server copy is now authoritative, so drop the
        // draft. For a new plan this clears the shared "new" draft before the
        // redirect carries the author to the slug-scoped editor.
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                clearDraft(draftKey);

                if (pageMode === 'create') {
                    track('plan-create');
                }
            },
        };

        if (pageMode === 'create') {
            form.post(planner.store.url(), options);

            return;
        }

        if (slug) {
            form.put(planner.update.url({ plan: slug }), options);
        }
    }

    const publicUrl = slug ? planner.show.url({ plan: slug }) : null;
    // The edit page URL carries no secret - it lands on the unlock form. The token is
    // shown separately so the author can save it and paste it there to edit later.
    const editUrl = slug ? planner.edit.url({ plan: slug }) : null;

    return (
        <form
            onSubmit={submit}
            className="relative mx-auto max-w-5xl px-4 pt-8 pb-28"
        >
            <Head
                title={
                    pageMode === 'create' ? 'New build plan' : `Edit - ${title}`
                }
            />

            <ReferencesProvider map={refMap} addReference={addReference}>
                <ModsProvider map={modMap} addMod={addMod}>
                    {/* Class/ascendancy centre art as a page backdrop, starting just
                    under the top nav. The GGPK art is a round medallion (character
                    centred, transparent corners), so we show the whole circle - every
                    class stays visible - and fade its rim into the page. */}
                    {portrait && (
                        <div
                            aria-hidden
                            className="pointer-events-none absolute inset-x-0 top-0 z-0 flex justify-center overflow-hidden"
                        >
                            <img
                                alt=""
                                src={portrait}
                                className={`w-[620px] max-w-none select-none ${build.className ? 'opacity-45' : 'opacity-20'}`}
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
                        {notice}
                        {showImport && (
                            <Modal onClose={closeImport} className="max-w-2xl">
                                <PobImportPanel
                                    initialCode={handedCode}
                                    replacesDraft={Boolean(build.className)}
                                    onImported={(
                                        importedTitle,
                                        imported,
                                        importedDropped,
                                        importedAscendancyName,
                                    ) => {
                                        loadImported(
                                            importedTitle,
                                            imported,
                                            importedDropped,
                                            importedAscendancyName,
                                        );
                                        closeImport();
                                    }}
                                    onClose={closeImport}
                                />
                            </Modal>
                        )}
                        {!build.className ? (
                            <>
                                {/* A fresh plan can start from a PoB import (opened as a
                                modal); an existing one is already past the class gate. */}
                                {pageMode === 'create' && (
                                    <div className="mb-8 flex justify-center">
                                        <Button
                                            variant="primary"
                                            onClick={() => setShowImport(true)}
                                        >
                                            Import from Path of Building
                                        </Button>
                                    </div>
                                )}
                                <BuildClassGallery
                                    openClass={galleryClass}
                                    onOpenClassChange={setGalleryClass}
                                    onPick={pickBuild}
                                />
                            </>
                        ) : (
                            <>
                                {/* What a PoB import couldn't map, per item - stays until dismissed. */}
                                <DroppedModsNotice
                                    dropped={droppedMods}
                                    onDismiss={() => setDroppedMods({})}
                                />
                                {/* Phase switcher pinned above the whole planner. */}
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

                                {/* Name + description region. */}
                                <div className="relative mb-4 overflow-hidden">
                                    <div className="relative">
                                        <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                                            <div className="flex-1 pt-4">
                                                <Eyebrow>
                                                    {versionedEyebrow(
                                                        'Build planner',
                                                        liveVersion,
                                                    )}
                                                </Eyebrow>
                                                {/* The locked class/ascendancy - change it via New build. */}
                                                <p className="pl-text-lg mt-1">
                                                    <span className="text-[var(--pl-text-strong)]">
                                                        {build.className}
                                                    </span>
                                                    {selectedAscName && (
                                                        <>
                                                            <span className="px-1.5 text-[var(--pl-faint)]">
                                                                ·
                                                            </span>
                                                            <span className="text-[var(--pl-muted)]">
                                                                {
                                                                    selectedAscName
                                                                }
                                                            </span>
                                                        </>
                                                    )}
                                                </p>
                                                <TextInput
                                                    ref={nameInputRef}
                                                    value={data.title}
                                                    onChange={(event) => {
                                                        const title =
                                                            event.target.value;
                                                        setPlanData(
                                                            (previous) => ({
                                                                ...previous,
                                                                title,
                                                            }),
                                                        );
                                                    }}
                                                    placeholder="Name your build…"
                                                    maxLength={120}
                                                    className="pl-text-2xl mt-8 pb-2"
                                                />
                                                {formErrors.title && (
                                                    <p className="pl-text-sm mt-1 text-[var(--pl-danger-lit)]">
                                                        {formErrors.title}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="flex items-center gap-2">
                                                <Button
                                                    variant="danger"
                                                    onClick={clearBuild}
                                                >
                                                    New build
                                                </Button>
                                                <Button
                                                    type="submit"
                                                    variant="primary"
                                                    disabled={form.processing}
                                                >
                                                    {form.processing
                                                        ? 'Saving…'
                                                        : pageMode === 'create'
                                                          ? 'Save & get link'
                                                          : 'Save changes'}
                                                </Button>
                                            </div>
                                        </div>

                                        <SaveProblems
                                            errors={form.errors}
                                            tabs={tabs}
                                        />

                                        {publicUrl && (
                                            <SharePanel
                                                publicUrl={publicUrl}
                                                editUrl={editUrl}
                                                editToken={editToken}
                                                slug={slug}
                                            />
                                        )}

                                        {/* The game data moved to a new era since the editor
                                        opened: the save is refused until a reload. */}
                                        {formErrors.gamePatch && (
                                            <p className="notice notice-bad mb-4 px-4 py-2.5 text-[17px] text-[var(--pl-danger-lit)]">
                                                {formErrors.gamePatch}
                                            </p>
                                        )}

                                        {formErrors.tabs && (
                                            <p className="notice notice-bad mb-4 px-4 py-2.5 text-[17px] text-[var(--pl-danger-lit)]">
                                                {formErrors.tabs}
                                            </p>
                                        )}

                                        {/* Build-level description - one per build, above the
                                        phase tabs. Required: every guide states what it is. */}
                                        <Panel
                                            title="Build description"
                                            collapsible
                                        >
                                            <MarkdownField
                                                value={data.description}
                                                onChange={(description) =>
                                                    setPlanData((previous) => ({
                                                        ...previous,
                                                        description,
                                                    }))
                                                }
                                                placeholder="What is this build about? Playstyle, goals, who it's for…"
                                                rows={4}
                                                maxLength={20000}
                                            />
                                            {formErrors.description && (
                                                <p className="pl-text-sm mt-2 text-[var(--pl-danger-lit)]">
                                                    {formErrors.description}
                                                </p>
                                            )}
                                        </Panel>
                                    </div>
                                </div>

                                <SocketedSupportsProvider
                                    groups={currentSection.gems.groups ?? []}
                                >
                                    <div className="flex flex-col gap-6">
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
                                                            onFullscreenChange={
                                                                setTreeFullscreen
                                                            }
                                                        />
                                                    ) : key === 'items' ? (
                                                        <PlannerEquipment
                                                            editable
                                                            charmSlots={
                                                                equipment.charmSlots
                                                            }
                                                            offHandRules={
                                                                equipment.offHandRules
                                                            }
                                                            thirdWeaponSet={
                                                                equipment.weaponSets ===
                                                                3
                                                            }
                                                            thirdRing={
                                                                equipment.thirdRing
                                                            }
                                                            slots={
                                                                currentSection
                                                                    .items
                                                                    .slots ?? {}
                                                            }
                                                            onChange={(slots) =>
                                                                setGroup(
                                                                    'items',
                                                                    {
                                                                        ...currentSection.items,
                                                                        slots,
                                                                    },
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
                                                            characterLevel={
                                                                currentSection
                                                                    .gems
                                                                    .characterLevel
                                                            }
                                                            onCharacterLevelChange={(
                                                                characterLevel,
                                                            ) =>
                                                                setGroup(
                                                                    'gems',
                                                                    {
                                                                        ...currentSection.gems,
                                                                        characterLevel,
                                                                    },
                                                                )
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
                            </>
                        )}

                        {!treeFullscreen && <ScrollToTop />}
                    </div>
                </ModsProvider>
            </ReferencesProvider>
        </form>
    );
}
