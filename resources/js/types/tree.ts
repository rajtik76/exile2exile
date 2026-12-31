import type {
    AttributeChoice,
    BuildAllocation,
    JewelInfo,
    WeaponSet,
} from '@poe2-toolkit/tree-core';
import type { ItemPlan } from '@/types/planner';

/**
 * A jewel in the tree: what the tree shows and, for one made in the jewel editor, the item
 * it was made as. An imported one, or one saved before the editor, has the text alone.
 * Mirrors the backend's App\Tree\TreeJewels.
 */
export type TreeJewel = JewelInfo & {
    /** The name of its base. */
    baseType?: string;
    item?: ItemPlan;
};

/**
 * The passive-tree selection every surface shares: the allocated node ids plus
 * the choices the renderer replays (per-node attribute picks, variant picks,
 * weapon-set assignments, socketed jewels) and the tree version they were made
 * against.
 * Mirrors the backend's App\Tree\TreeAllocation, the one stored shape a shared
 * tree, a build plan phase and the PoB decode endpoint all use.
 */
export interface TreeAllocation {
    allocated: number[];
    attributeChoices: Record<number, AttributeChoice>;
    weaponSets: Record<number, WeaponSet>;
    jewels: Record<number, TreeJewel>;
    treeVersion: string | null;
    /** Variant node id -> picked effect skill id, an attribute node's to the option a passive opens for it; absent for builds saved before 1.0. */
    variantChoices?: Record<number, number>;
}

/**
 * One passive tree as a whole: the class by *name* (an import's numeric id is
 * not stable across versions), the ascendancy id and the allocation. Mirrors
 * the backend's App\Tree\TreeSnapshot JSON form - what /t/{slug} pages receive
 * as their build prop, what ?from={slug} seeds the /tree editor with, what the
 * PoB decode endpoint returns and what the save endpoints persist.
 */
export interface TreeSnapshot extends TreeAllocation {
    className: string;
    ascendId: string | null;
    /** The passives quests granted, each the option picked where it offers some; absent in trees saved before them. */
    questRewards?: number[];
}

/** What the tree planner edits: the allocation and the passives quests granted beside it. */
export type PlannedTree = BuildAllocation & { questRewards?: number[] };
