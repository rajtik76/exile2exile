import type { EnchantLimits } from '@poe2-toolkit/item-core';
import { canCorrupt } from '@poe2-toolkit/mod-extractor/rolls';
import type { RollItem } from '@poe2-toolkit/mod-extractor/rolls';
import { INSTILLED } from '@/lib/itemTooltip';
import type { PlanReference } from '@/lib/planReferences';
import type { CorruptionMod, InstilledPassive } from '@/lib/tooltipData';
import type { UniqueModValue } from '@/types/planner';

/** The mods an item's instilled passives are stored under, in the order they are taken: the game has four. */
const INSTILLED_MODS: readonly PlanReference[] = ['', '2', '3', '4'].map(
    (place) => ({
        type: 'enchant',
        id: `${INSTILLED}${place}`,
        name: '',
        enchant: {
            name: null,
            generationType: 'Unique',
            level: 1,
            stats: [],
            rolls: [
                {
                    stat: `mod_granted_passive_hash${place && `_${place}`}`,
                    min: 0,
                    max: 0,
                },
            ],
        },
    }),
);

/** An enchantment the editor offers: its text, what it stores and what that resolves to. */
export interface EnchantOption {
    key: string;
    text: string;
    /** What an instilled passive grants. */
    detail: string | null;
    enchant: UniqueModValue;
    references: PlanReference[];
}

/**
 * The enchantments an item can still be given, by the toolkit's rules: passives while it
 * takes another instilled one, and the corruptions that go on it (mod-extractor's
 * `canCorrupt`, then `fits`, the whole item with it), each at the bottom of its range.
 */
export function enchantOptions({
    item,
    limits,
    taken,
    corruptions,
    passives,
    fits,
}: {
    item: RollItem;
    limits: EnchantLimits;
    /** The enchantments it has. */
    taken: readonly UniqueModValue[];
    corruptions: Readonly<Record<string, CorruptionMod>>;
    passives: readonly InstilledPassive[];
    /** Whether the item with the enchantment on is one the game can have. */
    fits: (option: EnchantOption) => boolean;
}): EnchantOption[] {
    const ids = new Set(taken.map(({ id }) => id));
    const instilled = taken.filter(({ id }) => id.startsWith(INSTILLED));
    const instilledMod = INSTILLED_MODS.find(({ id }) => !ids.has(id));
    const skills = new Set(instilled.map(({ values }) => values[0]));
    const options: EnchantOption[] = [];

    if (instilledMod && instilled.length < limits.instilled) {
        for (const { skill, name, stats } of passives) {
            if (!skills.has(skill)) {
                options.push({
                    key: `passive:${skill}`,
                    text: `Allocates ${name}`,
                    detail: stats.join(', '),
                    enchant: { id: instilledMod.id, values: [skill] },
                    references: [
                        instilledMod,
                        { type: 'passive', id: String(skill), name },
                    ],
                });
            }
        }
    }

    if (taken.length - instilled.length < limits.corruptions) {
        for (const [id, mod] of Object.entries(corruptions)) {
            const text = mod.stats.join(', ');
            const option: EnchantOption = {
                key: id,
                text,
                detail: null,
                enchant: { id, values: mod.rolls.map((roll) => roll.min) },
                references: [{ type: 'enchant', id, name: text, enchant: mod }],
            };

            if (!ids.has(id) && canCorrupt(item, id, mod) && fits(option)) {
                options.push(option);
            }
        }
    }

    return options;
}
