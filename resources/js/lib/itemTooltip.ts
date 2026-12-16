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
import type { ModInfo, ModMap, ModRoll } from '@/lib/modLines';
import type { PlanReference } from '@/lib/planReferences';
import type { ItemMod } from '@/types/planner';

/**
 * An item's tooltip as tooltip-core builds it, from what the planner knows of the item:
 * everything of `buildTooltip({ kind: 'item' })`'s input but the stat descriptions,
 * which load on their own.
 */
export type ItemTooltipSource = Omit<ItemTooltipInput, 'descriptions'>;

/** The fields of a mod tooltip-core counts the advanced view's tier from (mod-extractor's). */
export type ModTier = Required<
    Pick<
        TooltipMod,
        | 'domain'
        | 'generationType'
        | 'group'
        | 'level'
        | 'tier'
        | 'spawnWeights'
    >
>;

/** Every affix's tier fields, by `Mods.Id`: `mod-tiers.json`. */
export type ModTiers = Readonly<Record<string, ModTier>>;

/**
 * An item's mods with every affix's tier fields beside them, as the advanced view's
 * tier needs the whole ladder of a mod and not only the item's own mods. An affix the
 * item does not carry is there for its ladder alone.
 */
export function withModTiers(
    mods: Readonly<Record<string, TooltipMod>>,
    tiers: ModTiers,
): Record<string, TooltipMod> {
    const merged: Record<string, TooltipMod> = {};

    for (const [id, tier] of Object.entries(tiers)) {
        merged[id] = { name: null, stats: [], rolls: [], ...tier };
    }

    for (const [id, mod] of Object.entries(mods)) {
        merged[id] = tiers[id] ? { ...mod, ...tiers[id] } : mod;
    }

    return merged;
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
 * raw scale), or a line known only as text (a unique's Path of Building line, an
 * imported mod the catalogue does not match).
 */
export type ItemModSource =
    { id: string; mod: TooltipMod; values?: number[] } | { text: string };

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
 * The scales a shown roll is its raw stat divided by: as is, tenths (metres), per
 * minute shown per second, permyriad or hundredths shown as percent, milliseconds
 * shown as seconds; each also negated (a "reduced" line of a negative stat).
 */
const RAW_FACTORS = [1, 10, 60, 100, 1000].flatMap((factor) => [
    factor,
    -factor,
]);

/** How many decimals a shown number has. */
function decimals(value: number): number {
    return String(value).split('.')[1]?.length ?? 0;
}

/**
 * The factor a roll's raw range is its shown range times, checked on both ends with
 * the rounding the shown range carries ("0.13" charges per second of 8 a minute), or
 * null when no factor gives one from the other.
 */
function rawFactor(shown: ModRoll, raw: ModRoll): number | null {
    const places = Math.max(decimals(shown.min), decimals(shown.max));
    const round = (value: number): number => Number(value.toFixed(places));

    return (
        RAW_FACTORS.find((factor) => {
            const ends = [raw.min / factor, raw.max / factor].map(round);

            return (
                Math.min(...ends) === shown.min &&
                Math.max(...ends) === shown.max
            );
        }) ?? null
    );
}

/**
 * The values an item stores for a mod (one per roll, on the shown scale of `rolls`) on
 * the raw scale tooltip-core reads, or null when a ranged roll's two scales do not line
 * up.
 */
export function rawModValues(mod: ModInfo, values: number[]): number[] | null {
    const raw = mod.rawRolls ?? mod.rolls;

    if (values.length !== mod.rolls.length || raw.length !== values.length) {
        return null;
    }

    const converted: number[] = [];

    for (const [index, value] of values.entries()) {
        const shown = mod.rolls[index];
        const target = raw[index];

        if (shown.min === target.min && shown.max === target.max) {
            converted.push(value);

            continue;
        }

        const factor = rawFactor(shown, target);

        if (factor !== null) {
            converted.push(Math.round(value * factor));
        } else if (target.min === target.max) {
            // Nothing to roll: the raw value is the only one.
            converted.push(target.min);
        } else {
            return null;
        }
    }

    return converted;
}

/**
 * A planned item's explicit mods: a catalogue mod at its rolled values, its whole range
 * when they do not convert, and its stored text when the catalogue does not know it.
 */
export function planModSources(
    stats: ItemMod[],
    mods: ModMap,
): ItemModSource[] {
    return stats.flatMap((stat): ItemModSource[] => {
        const mod = stat.modId ? mods[stat.modId] : undefined;

        if (!mod) {
            return stat.text ? [{ text: stat.text }] : [];
        }

        return [
            {
                id: mod.id,
                mod: tooltipMod(mod),
                values: rawModValues(mod, stat.values) ?? undefined,
            },
        ];
    });
}

/** A base's implicits: its implicits' mods, or the lines of an era that has no ids. */
export function baseImplicitSources(
    reference: PlanReference | undefined,
): ItemModSource[] {
    const ids = reference?.item?.implicits ?? [];
    const mods = reference?.implicitMods ?? {};

    if (ids.length > 0 && ids.every((id) => mods[id] !== undefined)) {
        return ids.map((id) => ({ id, mod: mods[id] }));
    }

    return (reference?.implicits ?? []).map((text) => ({ text }));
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
    implicits,
    explicits,
    augments,
    augmentSlots,
    grantedSkills,
    itemLevel,
}: ItemTooltipParts): ItemTooltipSource {
    const mods: Record<string, TooltipMod> = {};

    const named = (sources: ItemModSource[]): TooltipItemMod[] =>
        sources.map((source) => {
            if ('text' in source) {
                const key = `text:${source.text}`;
                mods[key] = textMod(source.text);

                return key;
            }

            mods[source.id] = source.mod;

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
        implicits: named(implicits),
        explicits: named(explicits),
        augments,
        augmentSlots,
        grantedSkills,
        itemLevel,
    };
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
export function weaponLines(source: ItemTooltipSource): WeaponLine[] {
    let properties: ReturnType<typeof itemProperties>;

    try {
        properties = itemProperties(source);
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
