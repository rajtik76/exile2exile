import { readStored, removeStored, writeStored } from '@/lib/browserStorage';
import { isRecord } from '@/lib/guards';
import { isBasedOn } from '@/lib/localDraft';
import {
    BASE_PHASES,
    MAX_CUSTOM_TABS,
    SECTION_KEYS,
    SINGLE_KEY,
} from '@/types/planner';
import type {
    PlanBuild,
    PlanData,
    PlanEntry,
    PlanGroup,
    PlanMode,
    PlanSection,
    PlanTab,
    SectionKey,
} from '@/types/planner';
import type { TreeAllocation } from '@/types/tree';

/** A short, collision-resistant id for a new entry or custom tab (client-only). */
function uid(prefix: string): string {
    const random =
        typeof crypto !== 'undefined' && 'randomUUID' in crypto
            ? crypto.randomUUID().slice(0, 8)
            : Math.random().toString(36).slice(2, 10);

    return `${prefix}-${random}`;
}

export function emptyEntry(sectionKey: SectionKey): PlanEntry {
    const entry: PlanEntry = { id: uid('e'), name: '', note: '', priority: 1 };

    if (sectionKey === 'gems') {
        entry.kind = 'active';
    }

    return entry;
}

export function emptyGroup(): PlanGroup {
    return { notes: '', entries: [] };
}

export function emptyAllocation(): TreeAllocation {
    return {
        allocated: [],
        attributeChoices: {},
        weaponSets: {},
        variantChoices: {},
        jewels: {},
        treeVersion: null,
    };
}

export function emptyBuild(): PlanBuild {
    return { className: null, ascendId: null };
}

export function emptySection(): PlanSection {
    return {
        items: { ...emptyGroup(), slots: {} },
        gems: { ...emptyGroup(), groups: [], characterLevel: null },
        tree: { ...emptyGroup(), allocation: emptyAllocation() },
    };
}

export function makeCustomTab(label: string): PlanTab {
    return { id: uid('c'), label, kind: 'custom' };
}

/**
 * The next phase "Add phase" reveals: the first base phase not yet present (in fixed
 * order), or a fresh custom phase once every base phase is shown. Null when the custom
 * cap is reached, so the button hides. Phases are optional and freely orderable, so
 * this only decides what a *new* tab is prefilled with - which base phase to suggest
 * next follows the fixed act order regardless of how the existing tabs are arranged.
 */
export function nextPhaseTab(tabs: PlanTab[]): PlanTab | null {
    const present = new Set(tabs.map((tab) => tab.id));
    const nextBase = BASE_PHASES.find((phase) => !present.has(phase.id));

    if (nextBase) {
        return { id: nextBase.id, label: nextBase.label, kind: 'base' };
    }

    const customCount = tabs.filter((tab) => tab.kind === 'custom').length;

    return customCount < MAX_CUSTOM_TABS ? makeCustomTab('New phase') : null;
}

/**
 * The phase the author adds under a name: the suggested one ({@link nextPhaseTab}) for its
 * own name, else a custom one, so that the base phase stays to be suggested. Past the custom
 * cap the suggested one takes the name.
 */
export function namedPhaseTab(tabs: PlanTab[], label: string): PlanTab | null {
    const suggested = nextPhaseTab(tabs);

    if (suggested === null || suggested.label === label) {
        return suggested;
    }

    const customCount = tabs.filter((tab) => tab.kind === 'custom').length;

    return customCount < MAX_CUSTOM_TABS
        ? makeCustomTab(label)
        : { ...suggested, label };
}

/**
 * Swap a phase with its left/right neighbour - phases are freely orderable, no fixed
 * sequence is enforced. Returns the same array reference when the id is unknown or
 * the move would run off either end, so callers can skip a state update.
 */
export function moveTab(
    tabs: PlanTab[],
    id: string,
    direction: 'left' | 'right',
): PlanTab[] {
    const index = tabs.findIndex((tab) => tab.id === id);
    const target = direction === 'left' ? index - 1 : index + 1;

    if (index === -1 || target < 0 || target >= tabs.length) {
        return tabs;
    }

    const reordered = [...tabs];
    [reordered[index], reordered[target]] = [
        reordered[target],
        reordered[index],
    ];

    return reordered;
}

/**
 * Drop a phase, keeping at least one. Returns the same array reference when the id
 * is unknown or it's the last remaining phase, so callers can skip a state update.
 */
export function removeTab(tabs: PlanTab[], id: string): PlanTab[] {
    if (tabs.length <= 1 || !tabs.some((tab) => tab.id === id)) {
        return tabs;
    }

    return tabs.filter((tab) => tab.id !== id);
}

/**
 * Which tab should become active once `removedId` is gone - the tab that took its
 * place in the list, or the new last tab if it was removed from the end. Only
 * meaningful when `removedId` was the active tab; the caller keeps the current one
 * otherwise.
 */
export function fallbackActiveTabId(
    tabsBeforeRemoval: PlanTab[],
    remaining: PlanTab[],
    removedId: string,
): string {
    const removedIndex = tabsBeforeRemoval.findIndex(
        (tab) => tab.id === removedId,
    );

    return remaining[Math.min(removedIndex, remaining.length - 1)].id;
}

/**
 * A deep copy of a phase's whole section set - items (paper-doll + priorities), gems
 * (groups + priorities), passive tree (allocation + notable priority) and every notes
 * field. Used when a new phase inherits the previous phase's plan. Plain JSON data, so
 * a structural clone is enough.
 */
export function clonePlanSection(section: PlanSection): PlanSection {
    return JSON.parse(JSON.stringify(section)) as PlanSection;
}

/** Recompute 1..n priorities to match list order after any reorder/add/remove. */
export function reindex(entries: PlanEntry[]): PlanEntry[] {
    return entries.map((entry, index) => ({ ...entry, priority: index + 1 }));
}

/**
 * The tab a guide's address opens (`?phase=act-2`, by tab id, which a rename leaves
 * alone), or the first one when it names none the plan has.
 */
export function tabIdFromUrl(url: string, tabs: PlanTab[]): string {
    const wanted = new URL(url, 'http://localhost').searchParams.get('phase');

    return tabs.find((tab) => tab.id === wanted)?.id ?? tabs[0]?.id ?? 'act-1';
}

/** The same address opening on the given tab. */
export function urlWithTab(url: string, tabId: string): string {
    const next = new URL(url, 'http://localhost');
    next.searchParams.set('phase', tabId);

    return `${next.pathname}${next.search}${next.hash}`;
}

/** Which section set a given tab/mode edits: the reserved key when tabs are off. */
export function activeSectionKey(
    mode: PlanData['mode'],
    activeTabId: string,
): string {
    return mode === 'single' ? SINGLE_KEY : activeTabId;
}

/** Read a tab's section set, falling back to an empty one so the UI never breaks. */
export function sectionFor(plan: PlanData, key: string): PlanSection {
    return plan.sections[key] ?? emptySection();
}

/** What the build editor edits and saves. */
export interface PlanContent {
    title: string;
    description: string;
    mode: PlanMode;
    build: PlanBuild;
    tabs: PlanTab[];
    sections: Record<string, PlanSection>;
    /** The Path of Building import the plan was made from, for the server to store its code. */
    importId?: string | null;
    /** The version of the draft the plan was restored from, where that is an older one: the server upgrades it. */
    schemaVersion?: number;
}

/** `PlanSchema::CURRENT_VERSION` of the server. */
export const PLAN_SCHEMA_VERSION = 9;

/** The version of a draft written before drafts said theirs. */
export const FIRST_DRAFT_VERSION = 7;

/**
 * An in-progress editor snapshot, autosaved to localStorage so unsaved edits
 * survive a hard refresh. It carries the whole content plus the open tab, but never
 * the secret edit token - that always comes fresh from the server.
 */
export interface PlanDraft extends PlanContent {
    activeTabId: string;
    /**
     * The build's ascendancy display name, when the stored `build.ascendId` cannot be
     * read as one. A PoB import stores GGG's internal id (e.g. `Mercenary2`), which only
     * the server-side tree can name - so the name it resolved travels with the draft.
     * Without it a restored import loses its label until the plan is saved.
     *
     * Optional: drafts written before this field existed must still load.
     */
    ascendancyName?: string | null;
    /**
     * The game era the draft was written on. A draft from another era is dropped
     * on load: its items, gems and tree belong to a different game's data.
     *
     * Optional: drafts written before this field existed count as {@link PRE_ERA_DRAFT_ERA}.
     */
    gameEra?: string | null;
    /**
     * The saved version the changes started from, null on a new build.
     *
     * Optional: drafts written before this field existed cannot tell.
     */
    basedOn?: string | null;
}

/** The era every draft written before drafts carried one was made on. */
const PRE_ERA_DRAFT_ERA = '0.5';

/** localStorage key for a plan's draft: per-slug when editing, a shared key for a
 *  brand-new plan (which has no slug yet). */
export function draftKeyFor(slug: string | null): string {
    return `planner-draft:${slug ?? 'new'}`;
}

/** Kept apart from the "new" draft, so converting a guide never overwrites a plan in progress. */
export function conversionDraftKeyFor(slug: string): string {
    return `planner-draft:convert:${slug}`;
}

function isPlanEntryShape(value: unknown): boolean {
    return (
        isRecord(value) &&
        typeof value.id === 'string' &&
        typeof value.name === 'string' &&
        typeof value.note === 'string' &&
        typeof value.priority === 'number'
    );
}

function isPlanGroupShape(value: unknown): boolean {
    return (
        isRecord(value) &&
        typeof value.notes === 'string' &&
        Array.isArray(value.entries) &&
        value.entries.every(isPlanEntryShape)
    );
}

function isPlanSectionShape(value: unknown): boolean {
    return (
        isRecord(value) &&
        SECTION_KEYS.every((key) => isPlanGroupShape(value[key]))
    );
}

/**
 * Structural check for a draft read back from localStorage. The store is
 * user-editable and drafts can predate a schema change, so a value that lost
 * its shape is dropped rather than crashing the editor deep in a render.
 * Groups are checked down to their entries; the optional per-group extras
 * (allocation, slots, gem groups) already fall back field-by-field in the UI.
 */
function isPlanDraft(value: unknown): value is PlanDraft {
    return (
        isRecord(value) &&
        typeof value.title === 'string' &&
        typeof value.description === 'string' &&
        (value.mode === 'phases' || value.mode === 'single') &&
        isRecord(value.build) &&
        Array.isArray(value.tabs) &&
        value.tabs.every(
            (tab: unknown) =>
                isRecord(tab) &&
                typeof tab.id === 'string' &&
                typeof tab.label === 'string' &&
                (tab.kind === 'base' || tab.kind === 'custom'),
        ) &&
        isRecord(value.sections) &&
        Object.values(value.sections).every(isPlanSectionShape) &&
        typeof value.activeTabId === 'string' &&
        // Absent in drafts written before the field existed, so only its presence is
        // constrained - a missing one restores as "no resolved name".
        (value.ascendancyName === undefined ||
            value.ascendancyName === null ||
            typeof value.ascendancyName === 'string') &&
        (value.gameEra === undefined ||
            value.gameEra === null ||
            typeof value.gameEra === 'string') &&
        (value.importId === undefined ||
            value.importId === null ||
            typeof value.importId === 'string') &&
        (value.schemaVersion === undefined ||
            typeof value.schemaVersion === 'number') &&
        isBasedOn(value.basedOn)
    );
}

/**
 * Read a draft back, or null when there is none, it lost its shape, or it was
 * written on a different game era than the one the editor now runs on.
 */
export function loadDraft(
    key: string,
    gameEra: string | null,
): PlanDraft | null {
    const parsed = readStored(key);

    if (!isPlanDraft(parsed)) {
        return null;
    }

    return (parsed.gameEra ?? PRE_ERA_DRAFT_ERA) === gameEra ? parsed : null;
}

export function saveDraft(key: string, draft: PlanDraft): void {
    writeStored(key, draft);
}

export function clearDraft(key: string): void {
    removeStored(key);
}

/**
 * What the attribute passives set to something the tree data has no option of grant after a
 * change of the tree: one given an attribute or an option, or taken out, no longer has it.
 */
export function attributeOptionsAfter(
    options: PlanGroup['attributeOptions'],
    { allocated, attributeChoices, variantChoices = {} }: TreeAllocation,
): PlanGroup['attributeOptions'] {
    const kept = Object.entries(options ?? {}).filter(
        ([id]) =>
            allocated.includes(Number(id)) &&
            !(Number(id) in attributeChoices) &&
            !(Number(id) in variantChoices),
    );

    return kept.length > 0 ? Object.fromEntries(kept) : undefined;
}

type PhaseTree = Pick<PlanSection['tree'], 'allocation' | 'questRewards'>;

/**
 * Whether two phases' trees hold the same nodes, variant picks and quest rewards - what
 * decides the gear a phase can use, whatever order they were taken in.
 */
export function samePhaseTree(a: PhaseTree, b: PhaseTree): boolean {
    const sorted = (ids: number[] = []) =>
        JSON.stringify([...ids].sort((x, y) => x - y));
    const picks = ({ allocation }: PhaseTree) =>
        JSON.stringify(
            Object.entries(allocation?.variantChoices ?? {}).sort(
                ([x], [y]) => Number(x) - Number(y),
            ),
        );

    return (
        sorted(a.allocation?.allocated) === sorted(b.allocation?.allocated) &&
        picks(a) === picks(b) &&
        sorted(a.questRewards) === sorted(b.questRewards)
    );
}

export { SECTION_KEYS, SINGLE_KEY };
