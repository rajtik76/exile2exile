import type { ItemLimits } from '@/lib/paperdoll';
import type { PlanReference } from '@/lib/planReferences';
import { uniqueModValuesValid } from '@/lib/uniqueModLines';
import { activeUniqueLines } from '@/lib/uniqueVariants';
import { MAX_ITEM_NAME_LENGTH, MODS_PER_RARITY } from '@/types/planner';
import type {
    ItemMod,
    ItemPlan,
    ItemRarity,
    UniqueModStat,
} from '@/types/planner';

/**
 * The per-item rules the paper-doll must hold before its slot editor may close. A client
 * mirror of the server's PlanSchema::itemErrors + ModCatalogue::modErrors so the author
 * sees the problem immediately; the backend re-checks the whole request on submit, so this
 * is a UX gate, not the security boundary.
 *
 * Shape rules: quality, sockets and rarity stay within the item's limits (item-core's, see
 * {@link ItemLimits}; unchecked while its base is unknown), and a unique carries no author
 * modifiers. Affix rules (from each stat's own frozen snapshot -
 * see {@link ItemMod}): per-rarity prefix/suffix counts (normal 0, magic 1+1, rare 3+3), one
 * mod per mutual-exclusion family, and every value inside its tier's range. A stat with no
 * `modId` (unmatched plain text) carries none of that metadata, so it is skipped entirely -
 * exactly the leniency the server's `ModCatalogue::modErrors` gives it.
 *
 * @returns one message per broken rule, empty when the item is legal.
 */
export function itemErrors(
    item: ItemPlan,
    limits: ItemLimits | null,
    reference?: PlanReference,
): string[] {
    const errors: string[] = [];

    if (item.name.length > MAX_ITEM_NAME_LENGTH) {
        errors.push(
            `Item name cannot exceed ${MAX_ITEM_NAME_LENGTH} characters.`,
        );
    }

    if (limits !== null) {
        errors.push(...limitErrors(item, limits));
    }

    // A unique's modifiers are fixed by the unique itself, so the author adds none; its
    // defensive properties (checked above) are legitimate to record. It may only carry the
    // rolled *value* of each mod the unique already has (uniqueMods).
    if (item.rarity === 'unique') {
        if (item.stats.length > 0) {
            errors.push(
                'A unique item carries its own modifiers and cannot add more.',
            );
        }

        return [
            ...errors,
            ...uniqueModErrors(item.uniqueMods, item.variant, reference),
        ];
    }

    if (item.uniqueMods.length > 0) {
        errors.push(
            'Only a unique item can carry rolled unique-modifier values.',
        );
    }

    return [...errors, ...modErrors(item.rarity, item.stats)];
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
 * The rolled-value-range messages for a unique item's own mods, mirroring the server's
 * `PlanRequest::uniqueModErrors`. Skips validation entirely while the reference hasn't
 * resolved yet (unresolved ⇒ nothing to check against client-side; the server still
 * validates the whole request on submit), same leniency {@link modErrors} gives an
 * unmatched authored mod.
 */
function uniqueModErrors(
    uniqueMods: UniqueModStat[],
    variant: ItemPlan['variant'],
    reference: PlanReference | undefined,
): string[] {
    if (uniqueMods.length === 0 || !reference) {
        return [];
    }

    // Only the lines of the item's own variant pick are its mods - another variant's
    // line can share a key with different rolls.
    const lines = activeUniqueLines(
        [...(reference.implicitLines ?? []), ...(reference.modLines ?? [])],
        reference.variants,
        variant,
    );
    const byKey = new Map(lines.map((line) => [line.key, line]));
    const errors: string[] = [];

    for (const stat of uniqueMods) {
        const line = byKey.get(stat.key);

        if (!line) {
            errors.push(
                'A unique item modifier does not match one of its known mods.',
            );

            continue;
        }

        if (!uniqueModValuesValid(line, stat.values)) {
            errors.push(
                "A unique item modifier's value is outside its rolled range.",
            );
        }
    }

    return [...new Set(errors)];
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
function modErrors(rarity: ItemRarity, stats: ItemMod[]): string[] {
    if (stats.length === 0) {
        return [];
    }

    const errors: string[] = [];
    const counts = { prefix: 0, suffix: 0 };
    const families: string[] = [];
    const maxPerType = MODS_PER_RARITY[rarity];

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
        errors.push('A normal item cannot carry modifiers.');
    } else {
        for (const type of ['prefix', 'suffix'] as const) {
            if (counts[type] > maxPerType) {
                const noun = `${type} modifier${maxPerType === 1 ? '' : 's'}`;
                const label = rarity[0].toUpperCase() + rarity.slice(1);
                errors.push(
                    `${label} items carry at most ${maxPerType} ${noun}.`,
                );
            }
        }
    }

    if (new Set(families).size !== families.length) {
        errors.push('Two modifiers share a mutual-exclusion group.');
    }

    return [...new Set(errors)];
}
