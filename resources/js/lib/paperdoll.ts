import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import {
    affixLimits,
    enchantLimits,
    jewelSocketLimit,
    qualityLimit,
    socketLimit,
    withJewelSockets,
} from '@poe2-toolkit/item-core';
import type {
    CoreAugment,
    EnchantLimits,
    ItemInstance,
    ExplicitMod,
    ItemRarity,
    SocketData,
    UniqueDefinition,
} from '@poe2-toolkit/item-core';
import { AFFIX_LIMITS } from '@poe2-toolkit/mod-extractor/rolls';
import type { AffixLimits } from '@poe2-toolkit/mod-extractor/rolls';
import type {
    DollItem,
    DollMod,
    Equipment,
} from '@poe2-toolkit/paperdoll-core';
import type { DollAugment, DollLayout } from '@poe2-toolkit/paperdoll-scene';
import type {
    TooltipAugment,
    TooltipItem,
    TooltipMod,
    TooltipPassive,
    TooltipSkillGem,
} from '@poe2-toolkit/tooltip-core';
import { itemEnchants, plannedRawValues, tooltipMod } from '@/lib/itemTooltip';
import type { ModMap } from '@/lib/modLines';
import { marksOf } from '@/lib/modMarks';
import { refKey } from '@/lib/planReferences';
import type {
    PlanReference,
    ReferenceItemBase,
    ReferenceMap,
} from '@/lib/planReferences';
import { itemReference, uniqueData, uniqueInstance } from '@/lib/uniqueItems';
import type { ItemPlan, JewelPlan, RuneRef } from '@/types/planner';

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
    charm4: 'Charm4',
    charm5: 'Charm5',
    charm6: 'Charm6',
    arm1: 'IncursionArmLeft',
    arm2: 'IncursionArmRight',
    leg1: 'IncursionLegLeft',
    leg2: 'IncursionLegRight',
};

/** Each paper doll slot id under the planner's key of that slot. */
export const PLANNER_SLOT: Readonly<Record<string, string>> =
    Object.fromEntries(
        Object.entries(SCENE_SLOT).map(([key, id]) => [id, key]),
    );

/** A base as item-core, the paper doll and tooltip-core read it. */
export type DollBase = TooltipItem & ReferenceItemBase & DollItem;

/** A socketed augment as item-core, the paper doll and tooltip-core read it. */
export type DollRune = TooltipAugment &
    ReferenceAugment &
    Pick<DollAugment, 'socketArtShown'>;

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
    /** The definitions of the uniques among the items. */
    uniques: UniqueDefinition[];
    /** The gems their definitions' skill lines name. */
    gems: Record<string, TooltipSkillGem>;
    /** The passives their mods name by skill id. */
    passives: Record<number, TooltipPassive>;
}

/** The base of a base or unique reference as the toolkit reads it, or null on data without its slot fields. */
export function dollBase(
    reference: PlanReference | undefined,
    icon: string | null,
): DollBase | null {
    return dollItem(reference?.item, icon);
}

/** An item-extractor entry as the toolkit reads it, or null on data without its slot fields. */
function dollItem(
    item: PlanReference['item'] | undefined,
    icon: string | null,
): DollBase | null {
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

/** The ids of the base and the unique an item is on, as item-core names them, or null for an item without a known base. */
export function instanceNames(
    item: ItemPlan,
    map: ReferenceMap,
): { base: string; unique?: string; reference: PlanReference } | null {
    const reference = itemReference(item, map);

    if (!reference || !item.base) {
        return null;
    }

    // A unique Path of Building has no base for stands as its own base: the server gives
    // its entry the slot and size of a base of its kind.
    if (item.base.type === 'unique') {
        return {
            base: reference.baseId ?? reference.id,
            unique: reference.id,
            reference,
        };
    }

    return { base: reference.id, reference };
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
    const all = items.flatMap((item) => [
        item,
        ...(item.jewels ?? []).flatMap((jewel) =>
            jewel ? [jewelItem(jewel)] : [],
        ),
    ]);
    const data: EquipmentData = {
        items: {},
        augments: {},
        mods: {},
        uniques: [],
        gems: {},
        passives: {},
    };

    for (const item of all) {
        const names = instanceNames(item, map);

        if (names) {
            const { reference } = names;
            const icon = reference.icon ?? null;

            if (names.unique && reference.definition) {
                // A unique from its definition: the bases its options put it on, its own
                // entry with its art, the mods it names.
                for (const [name, entry] of Object.entries(
                    reference.baseItems ?? {},
                )) {
                    const base = dollItem(entry, null);

                    if (base) {
                        data.items[name] ??= base;
                    }
                }

                const own = dollItem(
                    reference.uniqueItem ?? reference.item,
                    icon,
                );

                if (own) {
                    data.items[names.unique] = {
                        ...own,
                        name: reference.name,
                        rarity: 'unique',
                    };
                }

                Object.assign(data.mods, reference.uniqueMods ?? {});
                Object.assign(data.gems, reference.gems ?? {});
                Object.assign(data.passives, reference.passives ?? {});
                data.uniques.push(reference.definition);
            } else if (names.unique) {
                const base = dollBase(reference, null);

                if (base) {
                    data.items[names.base] ??= base;
                    data.items[names.unique] = {
                        ...base,
                        name: reference.name,
                        icon,
                    };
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

        const enchants = itemEnchants(item, map);

        Object.assign(data.mods, enchants.mods);
        Object.assign(data.passives, enchants.passives);

        for (const socket of item.sockets) {
            addAugment(data.augments, socket, map);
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

function addAugment(
    augments: EquipmentData['augments'],
    socket: RuneRef | null,
    map: ReferenceMap,
): void {
    const rune = socket ? map[refKey('rune', socket.id)] : undefined;

    if (rune?.augment) {
        augments[rune.id] = {
            ...rune.augment,
            socketArtShown: rune.augment.socketArtShown ?? null,
        };
    }
}

/** The runes by id as the paper doll reads them, with those on the body; of data without a rune's slots it opens none. */
export function dollAugments(
    augments: EquipmentData['augments'],
    bodyRunes: readonly (RuneRef | null)[],
    map: ReferenceMap,
): Record<string, DollAugment> {
    const all = { ...augments };

    for (const rune of bodyRunes) {
        addAugment(all, rune, map);
    }

    return Object.fromEntries(
        Object.entries(all).map(([name, augment]) => [
            name,
            {
                ...augment,
                slotClasses: augment.slotClasses ?? {},
                slotFlags: augment.slotFlags ?? {},
            },
        ]),
    );
}

/**
 * The planner's item as item-core holds it: its base (a unique by its base), rarity,
 * quality, corruption, the runes in its sockets by id and its catalogue mods at their
 * raw values, read back through the stat descriptions. Null for an item without a known
 * base.
 */
export function itemInstance(
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
    descriptions: readonly StatDescriptions[] | null = null,
): ItemInstance | null {
    const instance = ownInstance(item, map, mods, descriptions);
    const { enchants } = itemEnchants(item, map);

    return (
        instance && {
            ...instance,
            ...(item.qualityType && instance.quality
                ? { qualityType: item.qualityType }
                : {}),
            ...(item.mirrored ? { mirrored: true } : {}),
            ...(item.foil && instance.unique ? { foil: true } : {}),
            ...(enchants.length > 0 ? { enchants } : {}),
        }
    );
}

/** The item with its own mods alone. */
function ownInstance(
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
    descriptions: readonly StatDescriptions[] | null,
): ItemInstance | null {
    const names = instanceNames(item, map);

    if (!names) {
        return null;
    }

    // A unique from its definition, as item-core builds it at its options picked.
    if (names.unique && names.reference.definition) {
        const sockets = item.sockets.map((socket) =>
            socket ? socket.id : null,
        );
        const data = uniqueData(
            names.reference,
            equipmentData([item], map, mods).augments,
            item,
        );
        const instance = data ? uniqueInstance(item, data, sockets) : null;

        return instance
            ? withPlannedJewels(
                  asExceptional(instance, equipmentData([item], map, mods)),
                  item,
                  map,
                  mods,
                  descriptions,
              )
            : null;
    }

    const explicits: ExplicitMod[] = [];

    for (const stat of item.stats) {
        const mod = stat.modId ? mods[stat.modId] : undefined;

        if (!mod) {
            continue;
        }

        // A mod whose values do not read back (before the descriptions load, a raw scale
        // the catalogue does not know) counts at the top of its range, as item-core counts
        // an implicit without values: a limit it raises is never read too low.
        const rolls = tooltipMod(mod);
        const values =
            mod.rawRolls !== null
                ? plannedRawValues(rolls, stat, descriptions)
                : null;

        explicits.push({
            id: mod.id,
            values: values ?? rolls.rolls.map((roll) => roll.max),
            ...marksOf(stat),
        });
    }

    const data = equipmentData([item], map, mods);
    const planned: ItemInstance = {
        base: names.base,
        ...(names.unique ? { unique: names.unique } : {}),
        rarity: item.rarity,
        ...(item.props.quality > 0 ? { quality: item.props.quality } : {}),
        ...(item.corrupted ? { corrupted: true } : {}),
        ...(item.twiceCorrupted ? { twiceCorrupted: true } : {}),
        ...(item.sanctified ? { sanctified: true } : {}),
        ...(item.implicits?.length ? { implicits: item.implicits } : {}),
        ...(explicits.length > 0 ? { explicits } : {}),
        sockets: item.sockets.map((socket) => (socket ? socket.id : null)),
    };
    const instance = asExceptional(planned, data);
    // Its jewel sockets as item-core counts them: a Bejewelled base's one, those an augment makes.
    const jewels = jewelSocketLimit(socketData(data), instance);

    return jewels > 0
        ? withPlannedJewels(
              withJewelSockets(instance, jewels),
              item,
              map,
              mods,
              descriptions,
          )
        : instance;
}

/**
 * The instance as an Exceptional item where only that gives it as many sockets as it has:
 * neither the planner nor Path of Building keeps the flag.
 */
function asExceptional(
    instance: ItemInstance,
    data: EquipmentData,
): ItemInstance {
    const limits = socketData(data);
    const exceptional = { ...instance, exceptional: true };
    const limit = socketLimit(limits, instance);

    return instance.sockets.length > limit &&
        socketLimit(limits, exceptional) > limit
        ? exceptional
        : instance;
}

/** Whether a rune's data carries what item-core reads of it (rune-extractor 1.6 on). */
export function isCoreAugment(
    augment: NonNullable<PlanReference['augment']>,
): augment is NonNullable<PlanReference['augment']> & CoreAugment {
    return augment.slotClasses !== undefined && augment.slotFlags !== undefined;
}

/** The equipment data as item-core counts sockets by: the augments of data that carries their slots. */
function socketData(data: EquipmentData): EquipmentData & SocketData {
    return {
        ...data,
        augments: Object.fromEntries(
            Object.entries(data.augments).filter(([, augment]) =>
                isCoreAugment(augment),
            ),
        ) as Record<string, DollRune & CoreAugment>,
    };
}

/** The most enchantments of each kind the item may have (item-core's `enchantLimits`); null for one without a known base. */
export function itemEnchantLimits(
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
): EnchantLimits | null {
    const instance = itemInstance(item, map, mods);

    return (
        instance &&
        enchantLimits(socketData(equipmentData([item], map, mods)), instance)
    );
}

/** A jewel as an item: the jewel's base with its affixes and corruption, nothing else. */
export function jewelItem(jewel: JewelPlan | null): ItemPlan {
    return {
        rarity: jewel?.rarity ?? 'normal',
        base: jewel?.base ?? null,
        name: jewel?.name ?? '',
        corrupted: jewel?.corrupted ?? false,
        ...(jewel?.twiceCorrupted ? { twiceCorrupted: true } : {}),
        itemLevel: jewel?.itemLevel ?? null,
        props: {
            quality: jewel?.quality ?? 0,
            armour: 0,
            evasion: 0,
            energyShield: 0,
            block: 0,
        },
        qualityType: jewel?.qualityType ?? null,
        stats: jewel?.stats ?? [],
        uniqueMods: [],
        sockets: [],
        priority: null,
    };
}

/**
 * The instance with the planned jewels in its jewel sockets, as many sockets as it has: a
 * planned jewel the data does not know leaves its socket empty.
 */
function withPlannedJewels(
    instance: ItemInstance,
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
    descriptions: readonly StatDescriptions[] | null,
): ItemInstance {
    if (!instance.jewels) {
        return instance;
    }

    return {
        ...instance,
        jewels: instance.jewels.map((_, index) => {
            const jewel = item.jewels?.[index] ?? null;

            return jewel
                ? itemInstance(jewelItem(jewel), map, mods, descriptions)
                : null;
        }),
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

/**
 * What an item may hold: its most sockets, jewel sockets and quality, the rarities its base
 * takes (null where the data does not say), and the most prefixes and suffixes it takes at
 * the highest of them and as a magic item.
 */
export interface ItemLimits {
    sockets: number;
    jewels: number;
    quality: number;
    rarities: readonly ItemRarity[] | null;
    affixes: AffixLimits;
    magicAffixes: AffixLimits;
}

/** Most rune sockets any item carries: a unique's own (Atziri's Splendour has six). Mirrors PlanItemSchema. */
export const MAX_ITEM_SOCKETS = 6;

/** The loosest quality an item whose base is unknown may have. Mirrors PlanItemSchema. */
export const MAX_ITEM_QUALITY = 100;

/** Planner slots whose items take no rune socket: jewellery, belts, flasks and charms. */
const SOCKETLESS_SLOTS = new Set([
    'amulet',
    'ring1',
    'ring2',
    'ring3',
    'belt',
    'flask1',
    'flask2',
    'charm1',
    'charm2',
    'charm3',
    'charm4',
    'charm5',
    'charm6',
    'arm1',
    'arm2',
    'leg1',
    'leg2',
    'coin1',
    'coin2',
    'jewel',
]);

/** Planner slots whose items have no rare tier: flasks and charms. */
const NO_RARE_SLOTS = new Set([
    'flask1',
    'flask2',
    'charm1',
    'charm2',
    'charm3',
    'charm4',
    'charm5',
    'charm6',
]);

/**
 * The limits of an item in `slotKey` whose base is not known (none picked, a unique not
 * synced yet, data from before item-extractor 1.5): its slot's, loose. Mirrors
 * PlanItemSchema::slotLimits.
 */
export function slotLimits(slotKey: string): ItemLimits {
    return {
        sockets: SOCKETLESS_SLOTS.has(slotKey) ? 0 : MAX_ITEM_SOCKETS,
        jewels: 0,
        quality: MAX_ITEM_QUALITY,
        rarities: NO_RARE_SLOTS.has(slotKey)
            ? ['normal', 'magic', 'unique']
            : null,
        affixes: AFFIX_LIMITS[NO_RARE_SLOTS.has(slotKey) ? 'magic' : 'rare'],
        magicAffixes: AFFIX_LIMITS.magic,
    };
}

/**
 * An item's limits by item-core (`socketLimit`, `jewelSocketLimit`, `qualityLimit`,
 * `affixLimits`): its base's, what its mods add and corruption gives. The planner keeps no Exceptional flag, so a base that takes
 * one counts as one. A unique's own sockets are no mod the data has (its lines are Path
 * of Building's), so a unique may have as many as its base's cells, at most
 * {@link MAX_ITEM_SOCKETS}. An item whose base is not known takes its slot's
 * ({@link slotLimits}).
 */
export function itemLimits(
    slotKey: string,
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
    descriptions: readonly StatDescriptions[] | null = null,
): ItemLimits {
    const instance = itemInstance(item, map, mods, descriptions);
    const data = socketData(equipmentData([item], map, mods));
    const base = instance ? data.items[instance.base] : undefined;

    if (!instance || !base) {
        return slotLimits(slotKey);
    }

    const cells = (base.width ?? 0) * (base.height ?? 0);
    const sockets = socketLimit(data, { ...instance, exceptional: true });
    // A unique without a definition has no sockets the data knows of: as many as its
    // base's cells, at most the most any unique has.
    const guessed =
        instance.unique !== undefined &&
        data.uniques.length === 0 &&
        base.socketCap !== 0;

    return {
        sockets: guessed
            ? Math.min(Math.max(sockets, cells), MAX_ITEM_SOCKETS)
            : sockets,
        jewels: jewelSocketLimit(data, instance),
        quality: qualityLimit(data, instance),
        // A base no rarity is listed for (a Transcendent limb) is only ever normal.
        rarities: base.rarities?.length === 0 ? ['normal'] : base.rarities,
        affixes: affixLimits(
            data,
            instance,
            base.rarities && !base.rarities.includes('rare') ? 'magic' : 'rare',
        ),
        magicAffixes: affixLimits(data, instance, 'magic'),
    };
}
