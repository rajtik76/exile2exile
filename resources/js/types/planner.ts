/**
 * Client-side mirror of the build-plan JSON shape owned by the server's
 * `App\Support\Planner\PlanSchema` (schema v2). Keep the two in step: a change to
 * the stored shape is a new schema version there and an update here.
 */

import type { ModMarks } from '@poe2-toolkit/item-core';
import type { TreeAllocation } from '@/types/tree';

export type PlanMode = 'phases' | 'single';
export type TabKind = 'base' | 'custom';
export type SectionKey = 'items' | 'gems' | 'tree';
export type GemKind = 'active' | 'support';
export type ReferenceType = 'gem' | 'rune' | 'unique' | 'base';

/** A gem reference sitting in a gem group (resolved live, never persisted). */
export interface ItemSlot {
    type: 'gem';
    id: string;
    /** The gem's own level, what corruption changes left out. Absent where the author gave none, as the rest. */
    level?: number;
    /** In percent. */
    quality?: number;
    corrupted?: boolean;
    /** The levels corruption added or took: 1 or -1. */
    levelFromCorruption?: number;
    /** The minion picked of the several the skill summons, as Path of Building has it; `calcs` of its Calcs tab. */
    minion?: {
        id?: string;
        skill?: number;
        calcsId?: string;
        calcsSkill?: number;
    };
    /** The part picked of each of its skills that has several, by GGG's id of the skill; `calcs` of Path of Building's Calcs tab. */
    parts?: Record<string, number>;
    calcsParts?: Record<string, number>;
}

export type ItemRarity = 'normal' | 'magic' | 'rare' | 'unique';

/** The GGPK reference an equipment item is built on: a base type or a named unique. */
export interface ItemRef {
    type: 'base' | 'unique';
    id: string;
}

/** A rune reference sitting in an item socket. */
export interface RuneRef {
    type: 'rune';
    id: string;
}

/**
 * An item's own defensive/quality properties, as the game tooltip shows them (0 = hidden).
 * Block is shields-only. Mirrors the server's PlanSchema ITEM_PROP_KEYS.
 */
export interface ItemProps {
    quality: number;
    armour: number;
    evasion: number;
    energyShield: number;
    block: number;
}

/**
 * One modifier on a planned item: a frozen snapshot taken at write time (mirrors the
 * server's `PlanItemSchema::canonicalMod` / `ModCatalogue::modSnapshot`), not a live
 * reference into the mod catalogue - a future GGPK patch renaming or dropping the affix
 * can never invalidate an already-stored plan. `text` is the only field guaranteed to be
 * present and is the sole source of truth for display; every other field is metadata kept
 * from the match (used only for live rarity/family/value-range checks while `modId` still
 * resolves against the current catalogue). `modId` is null for a plain-text line the
 * author typed (or pasted from PoB) that couldn't be matched to a known affix - it is
 * still stored and shown, just carries no tier/family/rolls to validate.
 */
export interface ItemMod extends ModMarks {
    /** Debug/reference only - never relied on to resolve; null when unmatched. */
    modId: string | null;
    /** The rendered line(s) (joined by "\n" for a multi-stat mod) - always present. */
    text: string;
    /** The GGG affix name, null when unmatched. */
    name: string | null;
    type: 'prefix' | 'suffix' | null;
    /** Mutual-exclusion group id, null when unmatched. */
    family: string | null;
    tier: number | null;
    /** One entry per rolled value, in text order; null when unmatched. */
    rolls: { stat: string; min: number; max: number }[] | null;
    values: number[];
    /** The game's mod an unmatched line is worded as (its value is past the mod's range, or of two added together); absent where it has none. */
    wordedAs?: string;
    /** The tags Path of Building's text gives an unmatched line, for the export; absent where it gives none. */
    tags?: string[];
}

/** A jewel in an item's jewel socket: a jewel base with its affixes, its rarity derived from them. */
export interface JewelPlan {
    base: { type: 'base'; id: string };
    rarity: ItemRarity;
    /** Its own name and its item level, absent where not given. */
    name?: string;
    itemLevel?: number;
    /** Absent for one that is not. */
    corrupted?: boolean;
    twiceCorrupted?: boolean;
    /** Whether Path of Building had its lines without tags; kept for the export until the item is edited. */
    untagged?: boolean;
    /** The quality a Catalyst gave it and the kind, a key of item-extractor's `qualityTypes`; both absent without one. */
    quality?: number;
    qualityType?: string;
    stats: ItemMod[];
}

/**
 * One of a unique item's own mods: its GGPK mod id (a line of the unique's definition) and
 * one raw value per roll, as poe2-toolkit's `ItemMod` holds them.
 */
export interface UniqueModValue extends ModMarks {
    id: string;
    values: number[];
}

/**
 * A planned equipment item, PoB-style: a rarity, the GGPK base/unique it's built on
 * (drives the icon), an optional display name and author-typed modifier lines. Only
 * the ref is a token - icon/category resolve live; name and stats are the author's.
 */
export interface ItemPlan {
    rarity: ItemRarity;
    base: ItemRef | null;
    /**
     * The base a unique pair of gloves turned into on a Martial Artist (Way of the Stonefist):
     * Fists of Stone or its Runeforged one, its mods the transformed ones. Absent for an item
     * as it dropped.
     */
    wornAs?: string;
    /** The base a unique is on where that is not its definition's: what runeforging made of it, or another of the same name. */
    runeforgedBase?: string;
    /** The one of the several skills its base grants one of (an Absent Amulet) it has, by gem; absent where not known. */
    grantedSkill?: string;
    /** The levels of the skills it grants, by gem; empty where its item level gives them, absent where not known. */
    grantedLevels?: Record<string, number> | [];
    /** The lines of its definition a unique does not have, by mod id or by the line's text. */
    absentLines?: string[];
    /** A base item's implicits as rolled, by mod id at their raw values; one not here shows its range. */
    implicits?: UniqueModValue[];
    /**
     * The item's own rolled name (e.g. "Rift Pelt" on a "Slipstrike Vest"), author-typed
     * or carried over from a PoB import. Empty falls back to the base/unique's own name
     * wherever the item is displayed - {@link MAX_ITEM_NAME_LENGTH} caps it.
     */
    name: string;
    /** Whether the item is Corrupted (author-toggled or carried over from a PoB import). */
    corrupted: boolean;
    /** Whether a corrupted item was corrupted a second time. */
    twiceCorrupted?: boolean;
    /** Whether Path of Building had its lines without tags; kept for the export until the item is edited. */
    untagged?: boolean;
    /** Whether the item is a mirrored copy. */
    mirrored?: boolean;
    /** Whether a unique is in its foil version. */
    foil?: boolean;
    /** The kind of its quality a Catalyst gave: a key of item-extractor's `qualityTypes`; null for plain quality. */
    qualityType?: string | null;
    /** What was put on it over its own mods, by mod id at raw values: a corruption's, an instilled notable (its skill id the value). */
    enchants?: UniqueModValue[];
    /** Whether the item is Sanctified: each of its mods may roll 78% to 122% of its range. */
    sanctified?: boolean;
    /**
     * The item's level (1..{@link MAX_ITEM_LEVEL}), author-typed or carried over from
     * a PoB import; null when unset (the line is hidden).
     */
    itemLevel: number | null;
    props: ItemProps;
    stats: ItemMod[];
    /** A unique item's own mods at their rolled values (see {@link UniqueModValue}); empty otherwise. */
    uniqueMods: UniqueModValue[];
    /**
     * A unique's options picked (poe2-toolkit's `UniquePicks`: a choice of its definition
     * to one of its options, e.g. Guiding Palm's Cold variant). Absent or empty means each
     * choice's first option.
     */
    picks?: Record<string, string> | [];
    sockets: (RuneRef | null)[];
    /**
     * The jewels in its jewel sockets (Tabula Rasa's six), each empty (null) or a jewel.
     * Absent where it has none.
     */
    jewels?: (JewelPlan | null)[];
    /**
     * The item's gearing priority (1..{@link MAX_PRIORITY}), or null when unset. A number
     * is unique within one phase's equipment, so the whole gearing order reads off the
     * paper-doll badges. Optional - an item without one carries no badge.
     */
    priority: number | null;
}

/** A visual gem group: the first gem is the active skill, the rest its supports. */
export interface GemGroup {
    id: string;
    gems: ItemSlot[];
    /** The weapon sets the skill is used with; absent for all of them. */
    weaponSets?: number[];
    /** What grants the skill; absent for a gem, or where the plan does not know. */
    source?: SkillSource;
    /** Whether it is the one Path of Building shows the numbers of. */
    main?: boolean;
    /** Which of its active skills Path of Building shows the numbers of, from 1, and which in its Calcs tab; absent for the first. */
    mainSkill?: number;
    calcsMainSkill?: number;
}

/** The item in a slot, a passive of the tree, or the weapon of a slot whose attack the skill is. */
export type SkillSource =
    { type: 'item' | 'attack'; slot: string } | { type: 'tree'; node: number };

/** The build's class + ascendancy - one per plan, shared by every phase's tree. */
export interface PlanBuild {
    className: string | null;
    ascendId: string | null;
    /** The monsters picked as spectres and as tamed beasts, by GGG's id. */
    spectres?: string[];
    beastCompanions?: string[];
}

export interface PlanTab {
    id: string;
    label: string;
    kind: TabKind;
}

export interface PlanEntry {
    id: string;
    name: string;
    note: string;
    priority: number;
    /** Present only on gems: an active skill or its support. */
    kind?: GemKind;
}

export interface PlanGroup {
    notes: string;
    entries: PlanEntry[];
    /** Present only on the tree group: the phase's visual passive-tree allocation. */
    allocation?: TreeAllocation;
    /** Present only on the tree group: notable/keystone skill ids in the order the
     * author allocated them - the "take this first" priority, built from tree clicks. */
    notablePriority?: number[];
    /** Present only on the tree group: the passives quests granted, by skill id. */
    questRewards?: number[];
    /** Present only on the tree group: the attribute passives set to something the tree data has no option of, each with its name. */
    attributeOptions?: Record<string, string>;
    /** Present only on the items group: equipment slot -> planned item. */
    slots?: Record<string, ItemPlan>;
    /** Present only on the items group: the slots whose flask or charm Path of Building has off; absent where all are on. */
    offSlots?: string[];
    /** Present only on the items group: the weapon set in hand in Path of Building; absent for the first. */
    weaponSet?: number;
    /** Present only on the items group: the runes tattooed on the body (Runic Meridians) by socket, null for an empty one. */
    bodyRunes?: (RuneRef | null)[];
    /** Present only on the gems group: the visual gem groups (skill + supports). */
    groups?: GemGroup[];
    /** Present only on the gems group: the character's level in the phase, null when not given. */
    characterLevel?: number | null;
    /** Present only on the gems group: the character's attributes as of the import, gear and tree counted in; absent where not known, as after a change of either. */
    attributes?: CharacterAttributes;
}

export type CharacterAttributes = Record<'str' | 'dex' | 'int', number>;

export type PlanSection = Record<SectionKey, PlanGroup> & {
    /** What Path of Building's Config tab has: the planner shows none of it, an export gives it back. */
    config?: Record<string, unknown>;
};

export interface PlanData {
    description: string;
    mode: PlanMode;
    build: PlanBuild;
    tabs: PlanTab[];
    /** Keyed by tab id, plus the reserved SINGLE_KEY for tabs-off mode. */
    sections: Record<string, PlanSection>;
}

/** The reserved section key used when tabs are switched off. */
export const SINGLE_KEY = 'single';

/** Rarity → frame/name colour, matching the in-game item colours. */
export const RARITY_COLOR: Record<ItemRarity, string> = {
    normal: '#c8c8c8',
    magic: '#8f8fff',
    rare: '#e6e04c',
    unique: '#cf8a4a',
};

/** Base categories a slot may hold, so its picker offers only fitting items. */
const WEAPON_CATEGORIES = [
    'Mace',
    'Axe',
    'Sword',
    'Claw',
    'Dagger',
    'Flail',
    'Spear',
    'Bow',
    'Crossbow',
    'Staff',
    'Warstaff',
    'Sceptre',
    'Wand',
    'Talisman',
    'Trap',
];
const OFFHAND_CATEGORIES = ['Shield', 'Focii', 'Quiver'];

/**
 * The equipment paper-doll layout: each slot's placement on the planner's 10-column
 * grid (weapons flank the sides, armour down the centre), its base
 * categories, and its in-game inventory footprint in cells ([width, height]) - so the
 * item image is drawn at its real proportions (square helmet, tall weapon/chest).
 */
export const EQUIPMENT_SLOTS: Array<{
    key: string;
    label: string;
    column: string;
    row: string;
    categories: string[];
    cells: [number, number];
    /** Flask/charm tiles render smaller; align nudges flask art. */
    align?: 'left' | 'right' | 'center';
    flask?: boolean;
    trinket?: boolean;
    /** Takes a base only, no unique: a jewel in a jewel socket. */
    basesOnly?: boolean;
    /** The bases it takes, where not every one of its categories. */
    baseIds?: string[];
    /** Takes no item pasted from the game: a jewel of the passive tree. */
    noPaste?: boolean;
}> = [
    {
        key: 'weapon1',
        label: 'Weapon',
        column: '2 / span 2',
        row: '1 / span 4',
        categories: WEAPON_CATEGORIES,
        cells: [2, 4],
        align: 'left',
    },
    {
        key: 'weapon2',
        label: 'Off-hand',
        column: '8 / span 2',
        row: '1 / span 4',
        categories: [...WEAPON_CATEGORIES, ...OFFHAND_CATEGORIES],
        cells: [2, 4],
        align: 'right',
    },
    {
        key: 'helmet',
        label: 'Helmet',
        column: '5 / span 2',
        row: '1 / span 2',
        categories: ['Helmet'],
        cells: [2, 2],
    },
    {
        key: 'amulet',
        label: 'Amulet',
        column: '7',
        row: '3',
        categories: ['Amulet'],
        cells: [1, 1],
        align: 'right',
    },
    {
        key: 'body',
        label: 'Body Armour',
        column: '5 / span 2',
        row: '3 / span 3',
        categories: ['Body Armour'],
        cells: [2, 3],
    },
    {
        key: 'ring1',
        label: 'Ring',
        column: '4',
        row: '4',
        categories: ['Ring'],
        cells: [1, 1],
        align: 'left',
    },
    {
        key: 'ring2',
        label: 'Ring',
        column: '7',
        row: '4',
        categories: ['Ring'],
        cells: [1, 1],
        align: 'right',
    },
    {
        key: 'gloves',
        label: 'Gloves',
        column: '3 / span 2',
        row: '5 / span 2',
        categories: ['Gloves'],
        cells: [2, 2],
        align: 'left',
    },
    {
        key: 'boots',
        label: 'Boots',
        column: '7 / span 2',
        row: '5 / span 2',
        categories: ['Boots'],
        cells: [2, 2],
        align: 'right',
    },
    {
        key: 'belt',
        label: 'Belt',
        column: '5 / span 2',
        row: '6',
        categories: ['Belt'],
        cells: [2, 1],
    },
    // Life flask under the gloves, mana flask under the boots, three charms centred
    // between them - the bottom row of the doll.
    {
        key: 'flask1',
        label: 'Life Flask',
        column: '3 / span 2',
        row: '7 / span 2',
        categories: ['Life Flask'],
        cells: [1, 2],
        align: 'left',
        flask: true,
    },
    {
        key: 'flask2',
        label: 'Mana Flask',
        column: '7 / span 2',
        row: '7 / span 2',
        categories: ['Mana Flask'],
        cells: [1, 2],
        align: 'right',
        flask: true,
    },
    {
        key: 'charm1',
        label: 'Charm',
        column: '4 / span 4',
        row: '7 / span 2',
        categories: ['Charm'],
        cells: [1, 1],
        align: 'left',
        trinket: true,
    },
    {
        key: 'charm2',
        label: 'Charm',
        column: '4 / span 4',
        row: '7 / span 2',
        categories: ['Charm'],
        cells: [1, 1],
        trinket: true,
    },
    {
        key: 'charm3',
        label: 'Charm',
        column: '4 / span 4',
        row: '7 / span 2',
        categories: ['Charm'],
        cells: [1, 1],
        align: 'right',
        trinket: true,
    },
];

/** One of the three weapon sets; the third needs the Master at Arms "Manifold Master" notable. */
export type WeaponSetNumber = 1 | 2 | 3;

export const WEAPON_SETS: readonly WeaponSetNumber[] = [1, 2, 3];

/** The sets as the game numbers them. */
export const WEAPON_SET_NUMERALS: Readonly<Record<WeaponSetNumber, string>> = {
    1: 'I',
    2: 'II',
    3: 'III',
};

type EquipmentSlot = (typeof EQUIPMENT_SLOTS)[number];

/** An item's jewel socket's editor slot: a jewel base, no unique (it takes none). */
export const JEWEL_SLOT: EquipmentSlot = {
    key: 'jewel',
    label: 'Jewel',
    column: '',
    row: '',
    categories: ['Jewel'],
    cells: [1, 1],
    basesOnly: true,
};

/** The editor slot of a jewel socket in the passive tree, which takes a unique jewel too. */
export const TREE_JEWEL_SLOT: EquipmentSlot = {
    ...JEWEL_SLOT,
    basesOnly: false,
    noPaste: true,
};

/** The slot of a passive that holds a jewel (Crystalline Phylactery): the game's "non-Unique Basic Jewel". */
export const BASIC_JEWEL_SLOT: EquipmentSlot = {
    ...JEWEL_SLOT,
    baseIds: [
        'Metadata/Items/Jewels/JewelStr',
        'Metadata/Items/Jewels/JewelDex',
        'Metadata/Items/Jewels/JewelInt',
        'Metadata/Items/Jewels/JewelDiamond',
    ],
};

/** A weapon pair on the doll's `weapon1`/`weapon2` cells under another set's keys and labels. */
function weaponPair(
    weaponKey: string,
    offhandKey: string,
    suffix: string,
): [EquipmentSlot, EquipmentSlot] {
    return [
        {
            ...EQUIPMENT_SLOTS.find((slot) => slot.key === 'weapon1')!,
            key: weaponKey,
            label: `Weapon (${suffix})`,
        },
        {
            ...EQUIPMENT_SLOTS.find((slot) => slot.key === 'weapon2')!,
            key: offhandKey,
            label: `Off-hand (${suffix})`,
        },
    ];
}

/**
 * Each weapon set's weapon and off-hand slot. Set I is the doll's own `weapon1`/
 * `weapon2`; the swap set and the third set reuse the same grid cells and base
 * categories, since only one set is ever shown on the doll at a time (the author
 * toggles between them). Their keys mirror PoB's "Weapon 1 Swap" and "Weapon 1 Set 3".
 */
export const WEAPON_SET_SLOTS: Record<
    WeaponSetNumber,
    [EquipmentSlot, EquipmentSlot]
> = {
    1: [
        EQUIPMENT_SLOTS.find((slot) => slot.key === 'weapon1')!,
        EQUIPMENT_SLOTS.find((slot) => slot.key === 'weapon2')!,
    ],
    2: weaponPair('weapon1swap', 'weapon2swap', 'Swap'),
    3: weaponPair('weapon1set3', 'weapon2set3', 'Set III'),
};

/**
 * The weapon slots outside {@link EQUIPMENT_SLOTS} (swap set and third set). Kept
 * out of it because that array drives the doll's fixed layout, and every weapon
 * pair would otherwise claim the same grid cells.
 */
export const ALTERNATE_WEAPON_SLOTS: EquipmentSlot[] = [
    ...WEAPON_SET_SLOTS[2],
    ...WEAPON_SET_SLOTS[3],
];

/**
 * The third ring slot a tree node grants ("+1 Ring Slot", the Ritualist's Unfurled
 * Finger), opposite the amulet. Kept out of {@link EQUIPMENT_SLOTS} because the doll
 * shows it only for a build that has it. Its key mirrors PoB's "Ring 3".
 */
export const THIRD_RING_SLOT: EquipmentSlot = {
    key: 'ring3',
    label: 'Ring',
    column: '4',
    row: '3',
    categories: ['Ring'],
    cells: [1, 1],
    align: 'left',
};

/** A slot of one kind of item outside the doll's fixed layout. */
function slotOf(key: string, label: string, category: string): EquipmentSlot {
    return {
        key,
        label,
        column: '',
        row: '',
        categories: [category],
        cells: [1, 1],
    };
}

/** The slots the doll shows only once they hold an item or something opens them. */
const OCCASIONAL_SLOTS: EquipmentSlot[] = [
    slotOf('charm4', 'Charm 4', 'Charm'),
    slotOf('charm5', 'Charm 5', 'Charm'),
    slotOf('charm6', 'Charm 6', 'Charm'),
    slotOf('arm1', 'Transcendent arm 1', 'Transcendent Arm'),
    slotOf('arm2', 'Transcendent arm 2', 'Transcendent Arm'),
    slotOf('leg1', 'Transcendent leg 1', 'Transcendent Leg'),
    slotOf('leg2', 'Transcendent leg 2', 'Transcendent Leg'),
];

/** The slots of a plan the game's panel does not have: an import keeps their items, and an export gives them back. */
export const UNDRAWN_SLOTS: EquipmentSlot[] = [
    slotOf('coin1', 'Coin 1', 'Coin'),
    slotOf('coin2', 'Coin 2', 'Coin'),
];

/** Every slot an item can sit in: the doll's own, those it shows only at times and those it does not draw. */
export const ALL_EQUIPMENT_SLOTS: EquipmentSlot[] = [
    ...EQUIPMENT_SLOTS,
    ...ALTERNATE_WEAPON_SLOTS,
    THIRD_RING_SLOT,
    ...OCCASIONAL_SLOTS,
    ...UNDRAWN_SLOTS,
];

/** Total equipment slots, and thus the count of distinct gearing-priority numbers. */
export const MAX_PRIORITY = ALL_EQUIPMENT_SLOTS.length;

/** Longest author-typed item name (e.g. a rare's rolled name, "Rift Pelt"). */
export const MAX_ITEM_NAME_LENGTH = 60;

/**
 * Item-level bounds. The game's item level tracks the monster level of the zone an
 * item dropped in and gates which affix tiers can roll; 100 is the level cap.
 * Mirrors PlanSchema.
 */
export const MAX_ITEM_LEVEL = 100;

/** The character level cap, mirrored on the server in PlanSchema. */
export const MAX_CHARACTER_LEVEL = 100;

/** The three defence types; triple-hybrid bases carry all of them at once. */
export const ITEM_DEFENCE_KEYS = ['armour', 'evasion', 'energyShield'] as const;

/** Most custom phases an author can add after the fixed base tabs. */
export const MAX_CUSTOM_TABS = 10;

/** What a PoB import had no place for: lines by slot, per phase (null without phases). */
export interface ImportReport {
    dropped: { phase: string | null; slots: Record<string, string[]> }[];
    /** Loadouts and sets of the export that became no phase, each with the reason. */
    leftOut: string[];
}

/**
 * The fixed phase sequence, mirroring PlanSchema::BASE_TABS. A new build starts with
 * only the first ("Act I"); "Add phase" reveals the next base phase in order, then
 * custom phases beyond "Early Endgame".
 */
export const BASE_PHASES: Array<{ id: string; label: string }> = [
    { id: 'act-1', label: 'Act I' },
    { id: 'act-2', label: 'Act II' },
    { id: 'act-3', label: 'Act III' },
    { id: 'act-4', label: 'Act IV' },
    { id: 'interlude', label: 'Interlude' },
    { id: 'early-endgame', label: 'Early Endgame' },
];

/**
 * Most gem groups a phase holds: its skill gems plus the skills its items, tree and
 * weapons grant, each a group of its own. Mirrors PlanSchema.
 */
export const MAX_GEM_GROUPS = 20;

/** A group holds one active skill plus its 5 support gems. Mirrors PlanSchema. */
export const MAX_GEMS_PER_GROUP = 6;

export const SECTION_KEYS: SectionKey[] = ['items', 'gems', 'tree'];

/** Human labels + helper copy for each content group, shared by editor and viewer. */
export const SECTION_META: Record<
    SectionKey,
    {
        label: string;
        /** What the section draws, in a sentence: "The equipment could not be drawn". */
        drawing: string;
        hint: string;
        priorityLabel: string;
    }
> = {
    items: {
        label: 'Items & Runes',
        drawing: 'equipment',
        hint: 'Gear and runes to aim for. Order is priority - top item first.',
        priorityLabel: 'get',
    },
    gems: {
        label: 'Gems',
        drawing: 'skills window',
        hint: 'Skill and support gems. Order is the levelling priority.',
        priorityLabel: 'level',
    },
    tree: {
        label: 'Passive tree',
        drawing: 'passive tree',
        hint: 'Notables and keystones. Order is which to take first.',
        priorityLabel: 'take',
    },
};
