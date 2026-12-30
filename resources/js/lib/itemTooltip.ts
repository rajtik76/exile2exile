import { statIndexOf } from '@poe2-toolkit/ggpk/stat-descriptions';
import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import type { CoreQualityType, ModMarks } from '@poe2-toolkit/item-core';
import { rawModValues } from '@poe2-toolkit/mod-extractor/values';
import { itemProperties, itemSkillLines } from '@poe2-toolkit/tooltip-core';
import type {
    ItemDamage,
    ItemElement,
    ItemTooltipInput,
    ItemValue,
    Line,
    TooltipData,
    TooltipItem,
    TooltipItemAugment,
    TooltipItemGrantedSkill,
    TooltipItemMod,
    TooltipMod,
    TooltipPassive,
    TooltipQualityType,
    TooltipRarity,
} from '@poe2-toolkit/tooltip-core';
import { reportCaught } from '@/lib/errorReport';
import type { ModInfo, ModMap } from '@/lib/modLines';
import { marksOf } from '@/lib/modMarks';
import { refKey } from '@/lib/planReferences';
import type {
    PlanReference,
    ReferenceMap,
    RefType,
    UniqueModRecord,
} from '@/lib/planReferences';
import type { ItemMod, ItemPlan, UniqueModValue } from '@/types/planner';

/**
 * An item's tooltip as tooltip-core builds it, from what the planner knows of the item:
 * everything of `buildTooltip({ kind: 'item' })`'s input but the stat descriptions,
 * which load on their own. A planned mod's values are still the numbers its line shows
 * (`shownValues`, by mod id): {@link withRawValues} turns them into the raw values once
 * the descriptions are there.
 */
export type ItemTooltipSource = Omit<
    ItemTooltipInput,
    'descriptions' | 'qualityType'
> & {
    shownValues?: Readonly<Record<string, ShownValues>>;
    /** The kind of its quality by its key, whose data loads on its own ({@link withQualityType}). */
    qualityKey?: string;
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
export type ItemModSource = (
    | { id: string; mod: TooltipMod; values?: number[] }
    | { id: string; mod: TooltipMod; shown: number[]; text: string }
    | { text: string }
) & { marks?: ModMarks };

/**
 * The tooltip mod of a line known only as text: nothing to roll, it shows as written. The
 * advanced view groups it by its type: a unique's own mods, or no group for one not known.
 */
function textMod(text: string, generationType: string): TooltipMod {
    return {
        name: null,
        generationType,
        level: 0,
        stats: text.split('\n'),
        rolls: [],
    };
}

/** What tells a desecrated mod no import marked (its domain), and one of the Genesis Tree (its spawn weights). */
function poolOf({
    domain,
    spawnWeights,
}: Pick<TooltipMod, 'domain' | 'spawnWeights'>): Pick<
    TooltipMod,
    'domain' | 'spawnWeights'
> {
    return {
        ...(domain ? { domain } : {}),
        ...(spawnWeights ? { spawnWeights } : {}),
    };
}

/** The type of a mod known only as text, by the item it is on. */
const textModType = (rarity: TooltipRarity | undefined): string =>
    rarity === 'unique' ? 'Unique' : '';

/** A catalogue mod as tooltip-core reads one: its raw rolls, its keyword-linked lines and its pool. */
export function tooltipMod(mod: ModInfo): TooltipMod {
    return {
        name: mod.name || null,
        generationType: mod.type === 'prefix' ? 'Prefix' : 'Suffix',
        level: mod.level,
        stats: mod.stats,
        statsMarkup: mod.statsMarkup,
        rolls: mod.rawRolls ?? mod.rolls,
        ...poolOf(mod),
        ...(mod.tagIds ? { tagIds: mod.tagIds } : {}),
        ...(mod.radiusPassives ? { radiusPassives: mod.radiusPassives } : {}),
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
        const own = marksOf(stat);
        const marked = Object.keys(own).length > 0 ? { marks: own } : {};

        if (mod && mod.rawRolls !== null && stat.values.length > 0) {
            return [
                {
                    id: mod.id,
                    mod: tooltipMod(mod),
                    shown: stat.values,
                    text: stat.text,
                    ...marked,
                },
            ];
        }

        if (stat.text) {
            return [{ text: stat.text, ...marked }];
        }

        return mod ? [{ id: mod.id, mod: tooltipMod(mod), ...marked }] : [];
    });
}

/** A base's implicits: its implicits' mods at the values rolled, or the lines of an era that has no ids. */
export function baseImplicitSources(
    reference: PlanReference | undefined,
    row: string | null = null,
    rolled: readonly UniqueModValue[] = [],
): ItemModSource[] {
    const ids = baseRow(reference, row)?.implicits ?? [];
    const mods = reference?.implicitMods ?? {};

    if (ids.length > 0 && ids.every((id) => mods[id] !== undefined)) {
        const values = new Map(rolled.map((mod) => [mod.id, mod.values]));

        return ids.map((id) => {
            const rolls = values.get(id);

            return rolls?.length === mods[id].rolls.length
                ? { id, mod: mods[id], values: rolls }
                : { id, mod: mods[id] };
        });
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

/** The skills a base grants one of (an Absent Amulet's); none for a base that grants what it grants. */
export function skillChoices(
    reference: PlanReference | undefined,
    row?: string | null,
): { gem: string; name: string }[] {
    const inherent = (baseRow(reference, row)?.grantedSkills ?? []).flatMap(
        ({ gem, name, source }) =>
            gem && name && source !== 'implicit' ? [{ gem, name }] : [],
    );

    return inherent.length > 1 ? inherent : [];
}

/** A line known only as text, with the marks it has on the item. */
export type TextLine = { text: string } & ModMarks;

/** Lines known only as text. */
export function textSources(
    lines: readonly (string | TextLine)[],
): ItemModSource[] {
    return lines.map((line) => {
        if (typeof line === 'string') {
            return { text: line };
        }

        const marks = marksOf(line);

        return Object.keys(marks).length > 0
            ? { text: line.text, marks }
            : { text: line.text };
    });
}

/** A mod among an item's tooltip input, as against a line of text. */
type ModEntry = Exclude<TooltipItemMod, { text: string }>;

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

    const keyed = (source: ItemModSource): Exclude<ModEntry, string> => {
        if (!('id' in source)) {
            const key = `text:${source.text}`;
            mods[key] = textMod(source.text, textModType(rarity));

            return { id: key };
        }

        mods[source.id] = source.mod;

        if ('shown' in source) {
            shownValues[source.id] = {
                values: source.shown,
                text: source.text,
            };

            return { id: source.id };
        }

        return source.values
            ? { id: source.id, values: source.values }
            : { id: source.id };
    };
    const named = (sources: ItemModSource[]): TooltipItemMod[] =>
        sources.map((source) => {
            const entry = { ...keyed(source), ...source.marks };

            return Object.keys(entry).length === 1 ? entry.id : entry;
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

/** A made tooltip source with lines known only as text after its explicit mods. */
export function withTextLines(
    source: ItemTooltipSource,
    lines: readonly TextLine[],
): ItemTooltipSource {
    if (lines.length === 0) {
        return source;
    }

    const entries = lines.map((line): TooltipItemMod => {
        const id = `text:${line.text}`;
        const marks = marksOf(line);

        return Object.keys(marks).length > 0 ? { ...marks, id } : id;
    });

    return {
        ...source,
        mods: {
            ...source.mods,
            ...Object.fromEntries(
                lines.map(({ text }) => [
                    `text:${text}`,
                    textMod(text, textModType(source.rarity)),
                ]),
            ),
        },
        explicits: [...(source.explicits ?? []), ...entries],
    };
}

/** How the mods of an amulet's instilled passives start: the passive's skill id is their value. */
export const INSTILLED = 'GrantedPassive';

/** item-extractor's `qualityTypes` by their key: each with the Catalyst that gives it. */
export type QualityTypes = Readonly<
    Record<string, CoreQualityType & TooltipQualityType & { catalyst: string }>
>;

/** What was put on an item over its own mods, and how it was made, as its tooltip shows them. */
export function withItemExtras(
    source: ItemTooltipSource,
    item: ItemPlan,
    map: ReferenceMap,
): ItemTooltipSource {
    const { enchants, mods, passives } = itemEnchants(item, map);

    return {
        ...source,
        mods: { ...source.mods, ...mods },
        ...(enchants.length > 0
            ? { enchants, passives: { ...source.passives, ...passives } }
            : {}),
        ...(item.twiceCorrupted ? { twiceCorrupted: true } : {}),
        ...(item.mirrored ? { mirrored: true } : {}),
        ...(item.foil ? { foil: true } : {}),
        ...(item.qualityType ? { qualityKey: item.qualityType } : {}),
    };
}

/** What an item's enchantments are resolved by: each one's mod, and the passive an instilled one names. */
export function enchantRefs(item: ItemPlan): { type: RefType; id: string }[] {
    return (item.enchants ?? []).flatMap(({ id, values }) => [
        { type: 'enchant' as const, id },
        ...(id.startsWith(INSTILLED)
            ? [{ type: 'passive' as const, id: String(values[0]) }]
            : []),
    ]);
}

/** An item's enchantments the references know, their mods and the passives they instil. */
export function itemEnchants(
    item: ItemPlan,
    map: ReferenceMap,
): {
    enchants: UniqueModValue[];
    mods: Record<string, UniqueModRecord>;
    passives: Record<number, TooltipPassive>;
} {
    const enchants: UniqueModValue[] = [];
    const mods: Record<string, UniqueModRecord> = {};
    const passives: Record<number, TooltipPassive> = {};

    for (const enchant of item.enchants ?? []) {
        const mod = map[refKey('enchant', enchant.id)]?.enchant;

        if (!mod || mod.rolls.length !== enchant.values.length) {
            continue;
        }

        if (enchant.id.startsWith(INSTILLED)) {
            const [skill] = enchant.values;
            const passive = map[refKey('passive', String(skill))];

            if (!passive) {
                continue;
            }

            passives[skill] = { name: passive.name };
        }

        enchants.push(enchant);
        mods[enchant.id] = mod;
    }

    return { enchants, mods, passives };
}

/**
 * The character who wears an item whose defences go by their level, Fists of Stone; nothing
 * for any other item. The plan has no attributes, and such an item requires none.
 */
export function wearerOf(
    { item }: Pick<ItemTooltipInput, 'item'>,
    level: number | null,
): Pick<ItemTooltipInput, 'character'> {
    return item.unmodifiable && level !== null
        ? { character: { level, str: 0, dex: 0, int: 0 } }
        : {};
}

/** The tooltip-core input with the kind of its quality, plain quality until its data is there. */
export function withQualityType(
    { qualityKey, ...source }: ItemTooltipSource,
    types: QualityTypes | null,
): Omit<ItemTooltipSource, 'qualityKey'> &
    Pick<ItemTooltipInput, 'qualityType'> {
    const qualityType = qualityKey ? types?.[qualityKey] : undefined;

    if (!qualityType) {
        return source;
    }

    // A line known only as text, or a mod from data before the tags, has none: no kind
    // of quality raises it.
    const mods = Object.fromEntries(
        Object.entries(source.mods).map(([id, mod]) => [
            id,
            { ...mod, tagIds: mod.tagIds ?? [] },
        ]),
    );

    return { ...source, mods, qualityType };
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
    source: Omit<ItemTooltipSource, 'qualityKey'> &
        Pick<ItemTooltipInput, 'qualityType'>,
    descriptions: readonly StatDescriptions[] | null,
): Omit<ItemTooltipInput, 'descriptions'> {
    const { shownValues = {}, ...input } = source;

    if (descriptions === null || Object.keys(shownValues).length === 0) {
        return input;
    }

    const mods = { ...input.mods };
    const explicits = (input.explicits ?? []).map((entry): TooltipItemMod => {
        const known: ModEntry | null =
            typeof entry === 'string' || 'id' in entry ? entry : null;
        const id = typeof known === 'string' ? known : known?.id;
        const shown = id === undefined ? undefined : shownValues[id];

        if (id === undefined || !shown) {
            return entry;
        }

        const marks = typeof known === 'string' ? {} : marksOf(known ?? {});
        const values = plannedRawValues(mods[id], shown, descriptions);

        if (values) {
            return { ...marks, id, values };
        }

        if (!shown.text) {
            return entry;
        }

        // By the mod, not by the line: mods of two pools can read the same.
        const key = `text:${id}`;
        mods[key] = {
            ...textMod(shown.text, mods[id].generationType),
            ...poolOf(mods[id]),
        };

        return Object.keys(marks).length > 0 ? { ...marks, id: key } : key;
    });

    return { ...input, mods, explicits };
}

/**
 * An item's whole tooltip-core input: its source with the kind of its quality, its planned
 * mods at their raw values and the character of the level who wears it.
 */
export function itemInput(
    source: ItemTooltipSource,
    descriptions: readonly StatDescriptions[],
    qualityTypes: QualityTypes | null,
    characterLevel: number | null,
): ItemTooltipInput {
    return {
        ...withRawValues(withQualityType(source, qualityTypes), descriptions),
        descriptions,
        ...wearerOf(source, characterLevel),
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
/**
 * An item's "Grants Skill" lines as its tooltip draws them (tooltip-core's
 * `itemSkillLines`), for the editor to list beside its mods; none before the tooltip data
 * is loaded.
 */
export function skillLines(
    source: ItemTooltipSource,
    data: TooltipData | null,
): Line[] {
    return data ? itemSkillLines(source, data) : [];
}

export function weaponLines(
    source: ItemTooltipSource,
    descriptions: readonly StatDescriptions[] | null,
): WeaponLine[] {
    let properties: ReturnType<typeof itemProperties>;

    try {
        properties = itemProperties(
            withRawValues(withQualityType(source, null), descriptions),
        );
    } catch (error) {
        reportCaught('weapon lines of an item', error);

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
