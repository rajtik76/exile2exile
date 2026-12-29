import type { ItemLimits } from '@/lib/paperdoll';
import type { PlanReference } from '@/lib/planReferences';
import {
    instanceUniqueMods,
    uniqueData,
    uniqueInstance,
} from '@/lib/uniqueItems';
import { MAX_ITEM_NAME_LENGTH } from '@/types/planner';
import type { ItemMod, ItemPlan, ItemRarity } from '@/types/planner';

/**
 * The per-item rules the paper-doll must hold before its slot editor may close. A client
 * mirror of the server's PlanSchema::itemErrors + ModCatalogue::modErrors so the author
 * sees the problem immediately; the backend re-checks the whole request on submit, so this
 * is a UX gate, not the security boundary.
 *
 * Where item-core puts the item together (`assembleItem`, see itemAssembly.ts) its problems
 * stand for the mod rules below.
 *
 * Shape rules: quality, sockets and rarity stay within the item's limits (item-core's, its
 * slot's while its base is unknown: see {@link ItemLimits}), and a unique carries no
 * author modifiers. Affix rules (from each stat's own frozen snapshot -
 * see {@link ItemMod}): prefix/suffix counts by the item's limits (normal 0, magic 1+1, rare 3+3, a rare jewel 2+2), one
 * mod per mutual-exclusion family, and every value inside its tier's range. A stat with no
 * `modId` (unmatched plain text) carries none of that metadata, so it is skipped entirely -
 * exactly the leniency the server's `ModCatalogue::modErrors` gives it.
 *
 * @returns one message per broken rule, empty when the item is legal.
 */
export function itemErrors(
    item: ItemPlan,
    limits: ItemLimits,
    reference?: PlanReference,
    assembly: string[] | null = null,
): string[] {
    const errors: string[] = [];

    if (item.name.length > MAX_ITEM_NAME_LENGTH) {
        errors.push(
            `Item name cannot exceed ${MAX_ITEM_NAME_LENGTH} characters.`,
        );
    }

    errors.push(...limitErrors(item, limits));

    // An item item-core puts together has its mods, sockets and jewels checked by the
    // game's rules there (`assembleItem`); the checks below stand in where it cannot be.
    if (assembly !== null) {
        if (item.rarity !== 'unique' && item.uniqueMods.length > 0) {
            errors.push(
                'Only a unique item can carry rolled unique-modifier values.',
            );
        }

        return [...new Set([...errors, ...assembly])];
    }

    // A unique's modifiers are fixed by the unique itself, so the author adds none (a line
    // an import could not explain stays on it as text); its
    // defensive properties (checked above) are legitimate to record. It may only carry the
    // rolled *value* of each mod the unique already has (uniqueMods).
    if (item.rarity === 'unique') {
        if (item.stats.some((stat) => stat.modId !== null)) {
            errors.push(
                'A unique item carries its own modifiers and cannot add more.',
            );
        }

        return [...errors, ...uniqueModErrors(item, reference)];
    }

    if (item.uniqueMods.length > 0) {
        errors.push(
            'Only a unique item can carry rolled unique-modifier values.',
        );
    }

    return [...errors, ...modErrors(item.rarity, item.stats, limits)];
}

/** The messages of the item's quality, sockets and rarity past its limits. */
function limitErrors(item: ItemPlan, limits: ItemLimits): string[] {
    const errors: string[] = [];

    if (item.props.quality > limits.quality) {
        errors.push(
            limits.quality === 0
                ? 'This item cannot have quality.'
                : `Quality cannot exceed ${limits.quality}%.`,
        );
    }

    if (limits.rarities !== null && !limits.rarities.includes(item.rarity)) {
        errors.push(`This item cannot be ${item.rarity}.`);
    }

    if (item.sockets.length > limits.sockets) {
        errors.push(
            limits.sockets === 0
                ? 'This item cannot hold rune sockets.'
                : `This item holds at most ${limits.sockets} rune sockets.`,
        );
    }

    return errors;
}

/**
 * The messages for a unique item's own mods, mirroring the server's
 * `PlanRequest::uniqueModErrors`: each one of its definition's mods at its options picked. A
 * value past its range is a real item's; the editor's own fields take none. Skips validation while the reference
 * has no definition (nothing to check against client-side; the server still validates the
 * whole request on submit), same leniency {@link modErrors} gives an unmatched mod.
 */
function uniqueModErrors(
    item: ItemPlan,
    reference: PlanReference | undefined,
): string[] {
    const data = uniqueData(reference, {}, item.absentLines);
    const instance = data ? uniqueInstance(item, data) : null;

    if (item.uniqueMods.length === 0 || !data || !instance) {
        return [];
    }

    const own = new Set(instanceUniqueMods(instance).map((mod) => mod.id));

    return item.uniqueMods.some((mod) => !own.has(mod.id))
        ? ['A unique item modifier is not one of its mods.']
        : [];
}

/**
 * Whether every rolled value sits inside its own frozen roll's range (one value per
 * roll). A fully-fixed mod (no ranged rolls at all) freezes `rolls` to null rather than
 * an empty list (see `PlanItemSchema::canonicalRolls`) - treated the same as [] here.
 */
function valuesInRange(rolls: ItemMod['rolls'], values: number[]): boolean {
    const list = rolls ?? [];

    if (values.length !== list.length) {
        return false;
    }

    return list.every((roll, index) => {
        const value = values[index];

        return value >= roll.min && value <= roll.max;
    });
}

/**
 * The affix-rule messages for a non-unique item, mirroring `ModCatalogue::modErrors` -
 * except each stat's own frozen `type`/`family`/`rolls` (see {@link ItemMod}) stand in
 * for a live catalogue lookup, so this needs no mod map. A stat with no `modId` is a
 * plain-text line the author's mod couldn't be matched to a known affix - it carries no
 * type/family/rolls to check, so it is skipped entirely rather than rejected.
 */
function modErrors(
    rarity: ItemRarity,
    stats: ItemMod[],
    limits: ItemLimits,
): string[] {
    if (stats.length === 0) {
        return [];
    }

    const errors: string[] = [];
    const counts = { prefix: 0, suffix: 0 };
    const families: string[] = [];
    const caps = rarity === 'rare' ? limits.affixes : limits.magicAffixes;

    for (const stat of stats) {
        // An unmatched mod can't be classified client-side; the server still stores it as-is.
        if (stat.modId === null || !stat.type) {
            continue;
        }

        counts[stat.type] += 1;

        if (stat.family) {
            families.push(stat.family);
        }

        if (!valuesInRange(stat.rolls, stat.values)) {
            errors.push("A modifier's value is outside its tier's range.");
        }
    }

    if (rarity === 'normal') {
        // An anointment or a corruption's implicit goes on any item, kept as text.
        if (counts.prefix + counts.suffix > 0) {
            errors.push('A normal item cannot carry modifiers.');
        }
    } else {
        for (const type of ['prefix', 'suffix'] as const) {
            const maxPerType =
                type === 'prefix' ? caps.prefixes : caps.suffixes;

            if (counts[type] > maxPerType) {
                const noun = `${type} modifier${maxPerType === 1 ? '' : 's'}`;
                const label = rarity[0].toUpperCase() + rarity.slice(1);
                errors.push(
                    `${label} items carry at most ${maxPerType} ${noun}.`,
                );
            }
        }
    }

    if (counts.prefix + counts.suffix > (caps.total ?? Infinity)) {
        errors.push(`This item carries at most ${caps.total} modifiers.`);
    }

    if (new Set(families).size !== families.length) {
        errors.push('Two modifiers share a mutual-exclusion group.');
    }

    return [...new Set(errors)];
}
