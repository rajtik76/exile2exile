import { uniqueLines } from '@poe2-toolkit/item-core';
import type { ModMarks } from '@poe2-toolkit/item-core';
import type { AffixLimits } from '@poe2-toolkit/mod-extractor/rolls';
import { itemRarity } from '@/lib/itemRarity';
import type { MagicCaps } from '@/lib/itemRarity';
import { marksOf } from '@/lib/modMarks';
import { jewelItem } from '@/lib/paperdoll';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import {
    instanceUniqueMods,
    uniqueData,
    uniqueInstance,
    vaalModIds,
    validPicks,
    wornDefinition,
} from '@/lib/uniqueItems';
import type { ItemMod, ItemPlan, ItemProps, JewelPlan } from '@/types/planner';

/**
 * Pure transforms and queries behind the slot editor: every edit of an
 * {@link ItemPlan} flows through these so the stored rarity always fits the
 * base and mods, and the affix rules (one mod per group, per-type caps, the
 * defence-field gating) live in one testable place. Each stat carries its own
 * frozen `type`/`family` (see {@link ItemMod}), so none of this needs a live
 * catalogue lookup any more.
 */

/**
 * The item with its invariants restored: mods grouped prefixes-first (stable
 * within each type), the stored rarity raised to what the base and mods need, by
 * what a magic item of its base takes (`magic`), Sanctified on a rare item only and Foil on
 * a unique only. Every editor mutation flows through this.
 */
export function normalizeItem(item: ItemPlan, magic?: MagicCaps): ItemPlan {
    const rank = (stat: ItemMod): number =>
        stat.type === 'prefix' ? 0 : stat.type === 'suffix' ? 1 : 2;
    // Array.sort is stable, so mods keep their order within each affix type.
    const stats = [...item.stats].sort((a, b) => rank(a) - rank(b));

    const rarity = itemRarity(item.base, stats, item.rarity, magic);

    return {
        ...item,
        stats,
        rarity,
        ...(item.sanctified && rarity !== 'rare' ? { sanctified: false } : {}),
        ...(item.foil && rarity !== 'unique' ? { foil: false } : {}),
    };
}

/**
 * The item with a new base/unique reference picked. A unique carries its own
 * modifiers, so any author mods are dropped on the pick. Any previously rolled
 * unique-mod values are dropped too - either they belonged to a different
 * unique or the item is no longer a unique at all, and so do its options picked. A defence value the new base doesn't have would otherwise
 * survive as a stale, now-hidden number (the editor gates its input out) with
 * no way to fix it - it is cleared the moment the base changes; unresolved
 * picks (no armour data yet) leave every value as-is.
 */
export function withBasePicked(
    item: ItemPlan,
    picked: PlanReference,
): ItemPlan {
    const isSwap =
        item.base !== null &&
        (item.base.type !== picked.type || item.base.id !== picked.id);

    return {
        ...item,
        base: { type: picked.type as 'base' | 'unique', id: picked.id },
        // The name was the old one's: an import gives a unique its own as one.
        name: isSwap ? '' : item.name,
        wornAs: undefined,
        runeforgedBase: isSwap ? undefined : item.runeforgedBase,
        // A new base starts on its first row, its implicits unrolled.
        baseVariant: null,
        grantedSkill: undefined,
        // Those of the item it was; the same base picked again keeps them.
        grantedLevels: item.base === null || isSwap ? [] : item.grantedLevels,
        absentLines: undefined,
        implicits: [],
        stats: picked.type === 'unique' ? [] : item.stats,
        uniqueMods: [],
        // A new pick starts on each choice's first option, its jewel sockets empty.
        picks: {},
        jewels: [],
        // What was put on the old one stays with it.
        enchants: [],
        qualityType: null,
        props: picked.armour
            ? {
                  ...item.props,
                  armour: picked.armour.armour === 0 ? 0 : item.props.armour,
                  evasion: picked.armour.evasion === 0 ? 0 : item.props.evasion,
                  energyShield:
                      picked.armour.energyShield === 0
                          ? 0
                          : item.props.energyShield,
                  block: picked.armour.block === 0 ? 0 : item.props.block,
              }
            : item.props,
    };
}

/** The item with one of its unique's mods at new values (replacing any prior). */
export function withUniqueModValues(
    item: ItemPlan,
    id: string,
    values: number[],
): ItemPlan {
    // In its place: a Vaal modifier goes after the one before it.
    return {
        ...item,
        uniqueMods: item.uniqueMods.some((mod) => mod.id === id)
            ? item.uniqueMods.map((mod) =>
                  mod.id === id ? { ...mod, values } : mod,
              )
            : [...item.uniqueMods, { id, values }],
    };
}

/** The item with one of its base's implicits at new values (replacing any prior). */
export function withImplicitValues(
    item: ItemPlan,
    id: string,
    values: number[],
): ItemPlan {
    const others = (item.implicits ?? []).filter((mod) => mod.id !== id);

    return { ...item, implicits: [...others, { id, values }] };
}

/**
 * The item with one of its modifiers replaced by another. Another tier of the same one keeps
 * the marks of the old: it is still the modifier the author marked.
 */
export function withModReplaced(
    item: ItemPlan,
    index: number,
    mod: ItemMod,
): ItemPlan {
    return {
        ...item,
        stats: item.stats.map((stat, position) => {
            if (position !== index) {
                return stat;
            }

            return stat.family !== null && stat.family === mod.family
                ? { ...marksOf(stat), ...mod }
                : mod;
        }),
    };
}

/** The item with a mark set on one of its modifiers, or taken off it. */
export function withModMark(
    item: ItemPlan,
    index: number,
    kind: keyof ModMarks,
    isSet: boolean,
): ItemPlan {
    return {
        ...item,
        stats: item.stats.map((stat, position) => {
            if (position !== index) {
                return stat;
            }

            const marked = { ...stat, [kind]: true };

            if (!isSet) {
                delete marked[kind];
            }

            return marked;
        }),
    };
}

/**
 * The unique with new options picked. A mod's values are kept only while its line still
 * comes with the new options: a mod of another option is no longer one of the item's.
 */
export function withPicks(
    item: ItemPlan,
    picks: Record<string, string>,
    reference: PlanReference | undefined,
): ItemPlan {
    const definition = reference?.definition;

    if (!definition) {
        return { ...item, picks };
    }

    return withOwnMods(
        { ...item, picks: validPicks(definition, picks) },
        reference,
        addedVaalIds(item, definition),
    );
}

/** The item's Vaal modifiers that are no option of the unique's own: they stay with any. */
function addedVaalIds(
    item: ItemPlan,
    definition: NonNullable<PlanReference['definition']>,
): string[] {
    return vaalModIds(item).filter(
        (id) => !definition.explicits.some((line) => line.id === id),
    );
}

/**
 * The unique on the base it turns into on a Martial Artist, or on its own (`undefined`). Its
 * Vaal modifiers turn with it, each staying after the modifier it follows.
 */
export function withWornAs(
    item: ItemPlan,
    wornAs: string | undefined,
    reference: PlanReference | undefined,
    map: ReferenceMap,
): ItemPlan {
    const worn = { ...item, wornAs };
    const vaal = reference?.definition
        ? addedVaalIds(item, reference.definition)
        : [];

    if (vaal.length === 0 || !item.wornAs === !wornAs) {
        return withOwnMods(worn, reference, vaal);
    }

    const data = uniqueData(reference, {}, { absentLines: item.absentLines });
    const instance = data && uniqueInstance({ ...worn, uniqueMods: [] }, data);
    const own = instance ? instanceUniqueMods(instance) : [];
    const mods = Object.entries(reference?.uniqueMods ?? {});

    return {
        ...worn,
        uniqueMods: item.uniqueMods.flatMap((mod) => {
            if (vaal.includes(mod.id)) {
                return [map[refKey('vaalMod', mod.id)]?.vaalTwin ?? mod];
            }

            const twin = wornAs
                ? mods.find(
                      ([, { transformedFrom }]) => transformedFrom === mod.id,
                  )?.[0]
                : reference?.uniqueMods?.[mod.id]?.transformedFrom;
            const turned = own.find(({ id }) => id === (twin ?? mod.id));

            if (!turned) {
                return [];
            }

            return twin
                ? [{ id: turned.id, values: [...turned.values] }]
                : [mod];
        }),
    };
}

/** The unique with the values of the mods it has alone: not those it had at other options, or on another base. */
function withOwnMods(
    item: ItemPlan,
    reference: PlanReference | undefined,
    others: readonly string[] = [],
): ItemPlan {
    if (!reference?.definition) {
        return item;
    }

    const data = uniqueData(reference);
    const definition = data ? wornDefinition(item, data) : reference.definition;
    const lines = uniqueLines(definition, validPicks(definition, item.picks));
    const kept = new Set([
        ...others,
        ...[...lines.implicits, ...lines.explicits].flatMap((line) =>
            line.id ? [line.id] : [],
        ),
    ]);

    return {
        ...item,
        uniqueMods: item.uniqueMods.filter((mod) => kept.has(mod.id)),
    };
}

/** A jewel as the slot editor edits it: an item on the jewel's base with its affixes. */
export const jewelAsItem = jewelItem;

/** The jewel an edited item stands for, or null for one on no base (an empty socket) or a unique's. */
export function itemAsJewel(item: ItemPlan): JewelPlan | null {
    if (item.base?.type !== 'base') {
        return null;
    }

    return {
        base: { type: 'base', id: item.base.id },
        rarity: item.rarity,
        ...(item.name && { name: item.name }),
        ...(item.itemLevel && { itemLevel: item.itemLevel }),
        ...(item.corrupted && { corrupted: true }),
        ...(item.twiceCorrupted && { twiceCorrupted: true }),
        ...(item.qualityType &&
            item.props.quality > 0 && {
                quality: item.props.quality,
                qualityType: item.qualityType,
            }),
        stats: item.stats,
    };
}

/** The item with a jewel in, or taken out of, its jewel socket at `index`; trailing empty sockets dropped. */
export function withJewel(
    item: ItemPlan,
    index: number,
    jewel: JewelPlan | null,
): ItemPlan {
    const jewels = [...(item.jewels ?? [])];

    while (jewels.length <= index) {
        jewels.push(null);
    }

    jewels[index] = jewel;

    while (jewels.length > 0 && jewels[jewels.length - 1] === null) {
        jewels.pop();
    }

    return { ...item, jewels };
}

/** A property value clamped to its legal range: quality caps at `maxQuality`, the item's limit; every property floors at 0. */
export function clampedProp(
    key: keyof ItemProps,
    value: number,
    maxQuality: number,
): number {
    return key === 'quality'
        ? Math.min(maxQuality, Math.max(0, value))
        : Math.max(0, value);
}

/**
 * Mutual-exclusion families already on the item - two mods sharing one can't both be
 * on it, so the picker hides any family already present (skipping `exceptIndex`, the
 * row being changed). An unmatched stat carries no family, so it never excludes
 * anything.
 */
export function familiesInUse(
    stats: ItemMod[],
    exceptIndex?: number,
): string[] {
    return stats
        .filter((_, position) => position !== exceptIndex)
        .map((stat) => stat.family)
        .filter((family): family is string => !!family);
}

/** Prefix/suffix counts across the item's mods (an unmatched stat doesn't count). */
export function countModTypes(
    stats: ItemMod[],
    exceptIndex?: number,
): { prefix: number; suffix: number } {
    const counts = { prefix: 0, suffix: 0 };

    stats.forEach((stat, position) => {
        if (position === exceptIndex) {
            return;
        }

        if (stat.type) {
            counts[stat.type] += 1;
        }
    });

    return counts;
}

/**
 * Generation types already at their cap (e.g. 3 prefixes, a Dusk Amulet's 4), both once
 * the item's `total` is reached (a corrupted jewel's 5) - the
 * picker hides them so an over-cap mod can't be added. `exceptIndex` is the row being
 * changed, whose own type is freed for the swap.
 */
export function fullTypesInUse(
    stats: ItemMod[],
    caps: AffixLimits,
    exceptIndex?: number,
): Array<'prefix' | 'suffix'> {
    const counts = countModTypes(stats, exceptIndex);
    const isFull = counts.prefix + counts.suffix >= (caps.total ?? Infinity);

    return (['prefix', 'suffix'] as const).filter(
        (kind) =>
            isFull ||
            counts[kind] >= (kind === 'prefix' ? caps.prefixes : caps.suffixes),
    );
}

/**
 * The item's property fields the editor offers: its quality, which the tooltip
 * (tooltip-core) applies to the base's defences and damage. The defences themselves
 * it computes from the base, the mods and the runes, as the game does, so the editor
 * offers none.
 */
export const PROP_FIELDS: Array<{ key: keyof ItemProps; label: string }> = [
    { key: 'quality', label: 'Quality' },
];
