import { statIndexOf } from '@poe2-toolkit/ggpk/stat-descriptions';
import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import { rawModValues } from '@poe2-toolkit/mod-extractor/values';
import { itemProperties } from '@poe2-toolkit/tooltip-core';
import type {
    ItemDamage,
    ItemElement,
    ItemTooltipInput,
    ItemValue,
    TooltipGrantedItemSkill,
    TooltipItem,
    TooltipItemAugment,
    TooltipItemGrantedSkill,
    TooltipItemMod,
    TooltipMod,
    TooltipRarity,
} from '@poe2-toolkit/tooltip-core';
import type { ModInfo, ModMap } from '@/lib/modLines';
import type { PlanReference } from '@/lib/planReferences';
import type { ItemMod } from '@/types/planner';

/**
 * An item's tooltip as tooltip-core builds it, from what the planner knows of the item:
 * everything of `buildTooltip({ kind: 'item' })`'s input but the stat descriptions,
 * which load on their own. A planned mod's values are still the numbers its line shows
 * (`shownValues`, by mod id): {@link withRawValues} turns them into the raw values once
 * the descriptions are there.
 */
export type ItemTooltipSource = Omit<ItemTooltipInput, 'descriptions'> & {
    shownValues?: Readonly<Record<string, ShownValues>>;
};

/** A planned mod's values as its line shows them, and that line. */
interface ShownValues {
    values: number[];
    text: string;
}

/** A base nothing is known of: the tooltip shows the item's name alone. */
export const UNKNOWN_ITEM: TooltipItem = {
    rarity: 'normal',
    req: { str: 0, dex: 0, int: 0 },
    armour: null,
    weapon: null,
    spirit: 0,
    dropLevel: 0,
    flavourText: null,
};

/**
 * One mod line of an item: a mod tooltip-core rolls (with the values it rolled, on the
 * raw scale), a planned mod with the numbers its line shows (`shown`, turned raw by
 * {@link withRawValues}), or a line known only as text (a unique's Path of Building
 * line, an imported mod the catalogue does not match).
 */
export type ItemModSource =
    | { id: string; mod: TooltipMod; values?: number[] }
    | { id: string; mod: TooltipMod; shown: number[]; text: string }
    | { text: string };

/** The tooltip mod of a line known only as text: nothing to roll, it shows as written. */
function textMod(text: string): TooltipMod {
    return {
        name: null,
        generationType: 'Unique',
        level: 0,
        stats: text.split('\n'),
        rolls: [],
    };
}

/** A catalogue mod as tooltip-core reads one: its raw rolls and keyword-linked lines. */
export function tooltipMod(mod: ModInfo): TooltipMod {
    return {
        name: mod.name || null,
        generationType: mod.type === 'prefix' ? 'Prefix' : 'Suffix',
        level: mod.level,
        stats: mod.stats,
        statsMarkup: mod.statsMarkup,
        rolls: mod.rawRolls ?? mod.rolls,
    };
}

/**
 * A planned item's explicit mods: a catalogue mod at the values its line shows; its
 * stored text when the catalogue does not know the mod's raw scale, or does not know it.
 */
export function planModSources(
    stats: ItemMod[],
    mods: ModMap,
): ItemModSource[] {
    return stats.flatMap((stat): ItemModSource[] => {
        const mod = stat.modId ? mods[stat.modId] : undefined;

        if (mod && mod.rawRolls !== null && stat.values.length > 0) {
            return [
                {
                    id: mod.id,
                    mod: tooltipMod(mod),
                    shown: stat.values,
                    text: stat.text,
                },
            ];
        }

        if (stat.text) {
            return [{ text: stat.text }];
        }

        return mod ? [{ id: mod.id, mod: tooltipMod(mod) }] : [];
    });
}

/** A base's implicits: its implicits' mods, or the lines of an era that has no ids. */
export function baseImplicitSources(
    reference: PlanReference | undefined,
    row: string | null = null,
): ItemModSource[] {
    const ids = baseRow(reference, row)?.implicits ?? [];
    const mods = reference?.implicitMods ?? {};

    if (ids.length > 0 && ids.every((id) => mods[id] !== undefined)) {
        return ids.map((id) => ({ id, mod: mods[id] }));
    }

    return (reference?.implicits ?? []).map((text) => ({ text }));
}

/**
 * The base an item is read as: its reference's, or the row of its base's name it names
 * (item-extractor's `baseVariants`), which is a whole base of its own.
 */
export function baseRow(
    reference: PlanReference | undefined,
    row: string | null = null,
): PlanReference['item'] {
    const base = reference?.item;

    // The server gives each row as the whole base it is (ItemCatalog::tooltipItem).
    const variant = row
        ? (base?.baseVariants?.find((candidate) => candidate.id === row) as
              PlanReference['item'] | undefined)
        : undefined;

    return variant ?? base;
}

/** Lines known only as text. */
export function textSources(lines: string[]): ItemModSource[] {
    return lines.map((text) => ({ text }));
}

/** A Path of Building "Grants Skill" line: its level, a number or a range, and the skill. */
const GRANTS_SKILL = /^Grants Skill: (?:Level (\S+) )?(.+)$/;

/**
 * A unique's Path of Building lines with its "Grants Skill" lines taken out as the
 * skills tooltip-core draws in their own section: a skill its base grants by its gem
 * (its icon and level range from the base), a level only where the line has a single
 * one (a rolled value, not a range).
 */
export function grantedSkillSources(
    lines: string[],
    baseSkills: readonly TooltipGrantedItemSkill[] = [],
): { lines: string[]; skills: TooltipItemGrantedSkill[] } {
    const rest: string[] = [];
    const skills: TooltipItemGrantedSkill[] = [];

    for (const line of lines) {
        const match = GRANTS_SKILL.exec(line);

        if (!match) {
            rest.push(line);

            continue;
        }

        const [, level, name] = match;
        const gem = baseSkills.find((skill) => skill.name === name)?.gem;
        const fixedLevel =
            level !== undefined && /^\d+$/.test(level)
                ? Number(level)
                : undefined;

        skills.push({
            ...(gem ? { gem } : { name }),
            ...(fixedLevel !== undefined ? { level: fixedLevel } : {}),
        });
    }

    return { lines: rest, skills };
}

/** What an item's tooltip is made of, its mods as {@link ItemModSource}s. */
export interface ItemTooltipParts {
    name: string;
    item: TooltipItem;
    rarity: TooltipRarity;
    title?: string;
    flavourText?: readonly string[] | null;
    quality?: number;
    corrupted?: boolean;
    sanctified?: boolean;
    implicits: ItemModSource[];
    explicits: ItemModSource[];
    augments?: TooltipItemAugment[];
    augmentSlots?: string[];
    grantedSkills?: TooltipItemGrantedSkill[];
    itemLevel?: number;
}

/**
 * The tooltip-core input for an item. Every line's mod lands in `mods`, a text line's
 * under a key of its own; the implicits are always named, so a unique's own lines
 * stand in for its base's.
 */
export function itemTooltipSource({
    name,
    item,
    rarity,
    title,
    flavourText,
    quality,
    corrupted,
    sanctified,
    implicits,
    explicits,
    augments,
    augmentSlots,
    grantedSkills,
    itemLevel,
}: ItemTooltipParts): ItemTooltipSource {
    const mods: Record<string, TooltipMod> = {};
    const shownValues: Record<string, ShownValues> = {};

    const named = (sources: ItemModSource[]): TooltipItemMod[] =>
        sources.map((source) => {
            if (!('id' in source)) {
                const key = `text:${source.text}`;
                mods[key] = textMod(source.text);

                return key;
            }

            mods[source.id] = source.mod;

            if ('shown' in source) {
                shownValues[source.id] = {
                    values: source.shown,
                    text: source.text,
                };

                return source.id;
            }

            return source.values
                ? { id: source.id, values: source.values }
                : source.id;
        });

    return {
        name,
        item,
        mods,
        rarity,
        title,
        flavourText,
        quality: quality || undefined,
        corrupted,
        ...(sanctified ? { sanctified: true } : {}),
        implicits: named(implicits),
        explicits: named(explicits),
        augments,
        augmentSlots,
        grantedSkills,
        itemLevel,
        shownValues,
    };
}

/** The stat descriptions' indexes, made once per loaded set. */
const statIndexes = new WeakMap<
    readonly StatDescriptions[],
    ReturnType<typeof statIndexOf>[]
>();

/**
 * A planned mod's raw values, read back from the numbers its line shows through the stat
 * descriptions (mod-extractor's `rawModValues`, "reduced" told from "increased" by the
 * line's words), or null without descriptions or where no value of its range shows so.
 */
export function plannedRawValues(
    mod: TooltipMod,
    shown: { values: number[]; text: string },
    descriptions: readonly StatDescriptions[] | null,
): number[] | null {
    if (descriptions === null || shown.values.length === 0) {
        return null;
    }

    let index = statIndexes.get(descriptions);

    if (!index) {
        index = descriptions.map((set) => statIndexOf(set));
        statIndexes.set(descriptions, index);
    }

    const values = rawModValues(
        index,
        mod,
        shown.values,
        shown.text.split('\n'),
    );

    return values.every((value): value is number => value !== null)
        ? values
        : null;
}

/**
 * The tooltip-core input of an item: its planned mods at their raw values
 * ({@link plannedRawValues}). A mod whose numbers no value of its range shows reads as
 * its stored line. Without descriptions, each planned mod shows its whole range.
 */
export function withRawValues(
    source: ItemTooltipSource,
    descriptions: readonly StatDescriptions[] | null,
): Omit<ItemTooltipInput, 'descriptions'> {
    const { shownValues = {}, ...input } = source;

    if (descriptions === null || Object.keys(shownValues).length === 0) {
        return input;
    }

    const mods = { ...input.mods };
    const explicits = (input.explicits ?? []).map((entry): TooltipItemMod => {
        const shown = typeof entry === 'string' ? shownValues[entry] : null;

        if (!shown || typeof entry !== 'string') {
            return entry;
        }

        const values = plannedRawValues(mods[entry], shown, descriptions);

        if (values) {
            return { id: entry, values };
        }

        if (!shown.text) {
            return entry;
        }

        const key = `text:${shown.text}`;
        mods[key] = textMod(shown.text);

        return key;
    });

    return { ...input, mods, explicits };
}

/** One row of the editor's read-only weapon panel; `modified` marks a value mods changed. */
export interface WeaponLine {
    label: string;
    value: string;
    modified: boolean;
}

const ELEMENT_LABELS: Record<ItemElement, string> = {
    fire: 'Fire Damage',
    cold: 'Cold Damage',
    lightning: 'Lightning Damage',
};

/**
 * An item's weapon rows (damage, critical hit chance, attack speed, reload time) and its
 * Spirit, as tooltip-core's `itemProperties` computes them; empty for anything without
 * either, or an item tooltip-core cannot read.
 */
export function weaponLines(
    source: ItemTooltipSource,
    descriptions: readonly StatDescriptions[] | null,
): WeaponLine[] {
    let properties: ReturnType<typeof itemProperties>;

    try {
        properties = itemProperties(withRawValues(source, descriptions));
    } catch {
        return [];
    }

    const damage = (label: string, value: ItemDamage): WeaponLine => ({
        label,
        value: `${value.min}-${value.max}`,
        modified: value.modified,
    });
    const lines: WeaponLine[] = [];

    if (properties.physical) {
        lines.push(damage('Physical Damage', properties.physical));
    }

    for (const element of properties.elemental) {
        lines.push(damage(ELEMENT_LABELS[element.element], element));
    }

    if (properties.chaos) {
        lines.push(damage('Chaos Damage', properties.chaos));
    }

    const rows: [string, ItemValue | null, (value: number) => string][] = [
        [
            'Critical Hit Chance',
            properties.critChance,
            (value) => `${value.toFixed(2)}%`,
        ],
        [
            'Attacks per Second',
            properties.attacksPerSecond,
            (value) => value.toFixed(2),
        ],
        [
            'Reload Time',
            properties.reloadTime,
            (value) => `${value.toFixed(2)} sec`,
        ],
        ['Spirit', properties.spirit, String],
    ];

    for (const [label, property, format] of rows) {
        if (property) {
            lines.push({
                label,
                value: format(property.value),
                modified: property.modified,
            });
        }
    }

    return lines;
}
