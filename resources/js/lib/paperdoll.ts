import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import { qualityLimit, socketLimit } from '@poe2-toolkit/item-core';
import type {
    ItemInstance,
    ItemMod,
    ItemRarity,
} from '@poe2-toolkit/item-core';
import type {
    DollAugment,
    DollItem,
    DollLayout,
    DollMod,
    Equipment,
} from '@poe2-toolkit/paperdoll-core';
import type {
    TooltipAugment,
    TooltipItem,
    TooltipMod,
} from '@poe2-toolkit/tooltip-core';
import { plannedRawValues, tooltipMod } from '@/lib/itemTooltip';
import type { ModMap } from '@/lib/modLines';
import { refKey } from '@/lib/planReferences';
import type {
    PlanReference,
    ReferenceItemBase,
    ReferenceMap,
} from '@/lib/planReferences';
import type { ItemPlan } from '@/types/planner';

/**
 * Each planner slot key under the id of its paper doll slot (paperdoll-extractor's
 * `Inventories.Id`). The planner's `weapon2` is the off hand of the first set.
 */
export const SCENE_SLOT: Readonly<Record<string, string>> = {
    weapon1: 'Weapon1',
    weapon2: 'Offhand1',
    weapon1swap: 'Weapon2',
    weapon2swap: 'Offhand2',
    weapon1set3: 'Weapon3',
    weapon2set3: 'Offhand3',
    helmet: 'Helm1',
    body: 'BodyArmour1',
    gloves: 'Gloves1',
    boots: 'Boots1',
    belt: 'Belt1',
    amulet: 'Amulet1',
    ring1: 'Ring1',
    ring2: 'Ring2',
    ring3: 'Ring3',
    flask1: 'LifeFlask',
    flask2: 'ManaFlask',
    charm1: 'Charm1',
    charm2: 'Charm2',
    charm3: 'Charm3',
};

/** Each paper doll slot id under the planner's key of that slot. */
export const PLANNER_SLOT: Readonly<Record<string, string>> =
    Object.fromEntries(
        Object.entries(SCENE_SLOT).map(([key, id]) => [id, key]),
    );

/** A base as item-core, the paper doll and tooltip-core read it. */
export type DollBase = TooltipItem & ReferenceItemBase & DollItem;

/** A socketed augment as item-core, the paper doll and tooltip-core read it. */
export type DollRune = TooltipAugment & DollAugment & ReferenceAugment;

type ReferenceAugment = NonNullable<PlanReference['augment']>;

/**
 * The data the paper doll, item-core and tooltip-core read for one equipment, picked out
 * of what the planner already resolved: the bases and uniques of its references, the
 * augments of its runes, its implicits' and explicits' mods.
 */
export interface EquipmentData {
    items: Record<string, DollBase>;
    augments: Record<string, DollRune>;
    mods: Record<string, DollMod & TooltipMod>;
}

/** The base of a base or unique reference as the toolkit reads it, or null on data without its slot fields. */
export function dollBase(
    reference: PlanReference | undefined,
    icon: string | null,
): DollBase | null {
    const item = reference?.item;

    if (!item || item.inventoryType === undefined) {
        return null;
    }

    return {
        ...item,
        itemClass: item.itemClass ?? null,
        inventoryType: item.inventoryType ?? null,
        classFlags: item.classFlags ?? null,
        twoHanded: item.twoHanded ?? false,
        width: item.width ?? null,
        height: item.height ?? null,
        maxSockets: item.maxSockets ?? null,
        maxQuality: item.maxQuality ?? null,
        socketCap: item.socketCap ?? null,
        qualityCap: item.qualityCap ?? null,
        socketsAs: item.socketsAs ?? null,
        rarities: item.rarities ?? null,
        icon,
        implicits: item.implicits ?? [],
    };
}

/** The base and unique names an item is on, as item-core names them, or null for an item without a known base. */
export function instanceNames(
    item: ItemPlan,
    map: ReferenceMap,
): { base: string; unique?: string; reference: PlanReference } | null {
    const reference = item.base
        ? map[refKey(item.base.type, item.base.id)]
        : undefined;

    if (!reference || !item.base) {
        return null;
    }

    if (item.base.type === 'unique') {
        return reference.baseType
            ? { base: reference.baseType, unique: reference.name, reference }
            : null;
    }

    return { base: reference.name, reference };
}

/**
 * The toolkit's data of the items in `slots`: each base (a unique's base and the unique
 * under its own name with its own art), each rune in their sockets, their implicits'
 * mods and the catalogue mods they roll.
 */
export function equipmentData(
    items: readonly ItemPlan[],
    map: ReferenceMap,
    mods: ModMap,
): EquipmentData {
    const data: EquipmentData = { items: {}, augments: {}, mods: {} };

    for (const item of items) {
        const names = instanceNames(item, map);

        if (names) {
            const { reference } = names;
            const icon = reference.icon ?? null;

            if (names.unique) {
                const base = dollBase(reference, null);

                if (base) {
                    data.items[names.base] ??= base;
                    data.items[names.unique] = { ...base, icon };
                }
            } else {
                const base = dollBase(reference, icon);

                if (base) {
                    data.items[names.base] = base;
                }
            }

            for (const [id, mod] of Object.entries(
                reference.implicitMods ?? {},
            )) {
                data.mods[id] = mod;
            }
        }

        for (const socket of item.sockets) {
            const rune = socket ? map[refKey('rune', socket.id)] : undefined;

            if (rune?.augment) {
                data.augments[rune.name] = {
                    ...rune.augment,
                    socketArtShown: rune.augment.socketArtShown ?? null,
                };
            }
        }

        for (const stat of item.stats) {
            const mod = stat.modId ? mods[stat.modId] : undefined;

            if (mod) {
                data.mods[mod.id] = tooltipMod(mod);
            }
        }
    }

    return data;
}

/**
 * The planner's item as item-core holds it: its base (a unique by its base), rarity,
 * quality, corruption, the runes in its sockets by name and its catalogue mods at their
 * raw values, read back through the stat descriptions (none before they load). Null for
 * an item without a known base.
 */
export function itemInstance(
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
    descriptions: readonly StatDescriptions[] | null = null,
): ItemInstance | null {
    const names = instanceNames(item, map);

    if (!names) {
        return null;
    }

    const explicits: ItemMod[] = [];

    for (const stat of item.stats) {
        const mod = stat.modId ? mods[stat.modId] : undefined;
        // A mod whose raw scale the catalogue does not know reads as no values.
        const values =
            mod && mod.rawRolls !== null
                ? plannedRawValues(tooltipMod(mod), stat, descriptions)
                : null;

        if (mod && values) {
            explicits.push({ id: mod.id, values });
        }
    }

    return {
        base: names.base,
        ...(names.unique ? { unique: names.unique } : {}),
        rarity: item.rarity,
        ...(item.props.quality > 0 ? { quality: item.props.quality } : {}),
        ...(item.corrupted ? { corrupted: true } : {}),
        ...(explicits.length > 0 ? { explicits } : {}),
        sockets: item.sockets.map((socket) =>
            socket ? (map[refKey('rune', socket.id)]?.name ?? socket.id) : null,
        ),
    };
}

/** The planner's slots as the paper doll's equipment, each item under its slot's id; an item without a known base is left out. */
export function plannerEquipment(
    slots: Readonly<Record<string, ItemPlan>>,
    map: ReferenceMap,
    mods: ModMap,
    descriptions: readonly StatDescriptions[] | null = null,
): Equipment {
    const equipment: Record<string, ItemInstance> = {};

    for (const [key, item] of Object.entries(slots)) {
        const id = SCENE_SLOT[key];
        const instance = id
            ? itemInstance(item, map, mods, descriptions)
            : null;

        if (id && instance) {
            equipment[id] = instance;
        }
    }

    return equipment;
}

export type { DollLayout };

/** What an item may hold: its most sockets and quality, and the rarities its base takes (null where the data does not say). */
export interface ItemLimits {
    sockets: number;
    quality: number;
    rarities: readonly ItemRarity[] | null;
}

/**
 * An item's limits by item-core (`socketLimit`, `qualityLimit`): its base's, what its mods
 * add and corruption gives. The planner keeps no Exceptional flag, so a base that takes
 * one counts as one. A unique's own sockets are no mod the data has (its lines are Path
 * of Building's), so a unique may have as many as its base's cells. Null for an item
 * without a known base, or on data without the bases' limits.
 */
export function itemLimits(
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
    descriptions: readonly StatDescriptions[] | null = null,
): ItemLimits | null {
    const instance = itemInstance(item, map, mods, descriptions);

    if (!instance) {
        return null;
    }

    const data = equipmentData([item], map, mods);
    const base = data.items[instance.base];

    if (!base) {
        return null;
    }

    const cells = (base.width ?? 0) * (base.height ?? 0);
    const sockets = socketLimit(data, { ...instance, exceptional: true });

    return {
        sockets:
            instance.unique !== undefined && base.socketCap !== 0
                ? Math.max(sockets, cells)
                : sockets,
        quality: qualityLimit(data, instance),
        rarities: base.rarities,
    };
}
