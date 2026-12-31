/**
 * A planned unique as poe2-toolkit builds it: its definition (Path of Building's or the
 * hand-kept list's, by GGPK mod id) at its options picked, its mods at the raw values the
 * plan stores and the top of their range where it stores none (item-core's `newUnique`).
 * The editor shows and takes a mod's values as its line shows them; the plan keeps them
 * raw, as item-core does.
 */

import {
    itemDefinition,
    newUnique,
    uniqueLines,
} from '@poe2-toolkit/item-core';
import type {
    CoreAugment,
    CoreBase,
    ExplicitMod,
    ItemInstance,
    ItemMod,
    UniqueDefinition,
    UniqueModLine as DefinitionLine,
} from '@poe2-toolkit/item-core';
import { isVaalUnique } from '@poe2-toolkit/mod-extractor/rolls';
import type {
    ItemInstanceData,
    TooltipAugment,
    TooltipItem,
} from '@poe2-toolkit/tooltip-core';
import { reportCaught } from '@/lib/errorReport';
import { itemEnchants } from '@/lib/itemTooltip';
import { marksOf } from '@/lib/modMarks';
import { refKey } from '@/lib/planReferences';
import type {
    PlanReference,
    ReferenceMap,
    UniqueModLine,
    UniqueModRecord,
} from '@/lib/planReferences';
import type { ItemPlan } from '@/types/planner';

/** The data item-core and tooltip-core build one unique from. */
export type UniqueData = ItemInstanceData & {
    items: Record<string, TooltipItem & CoreBase>;
    augments: Record<string, TooltipAugment & CoreAugment>;
    uniques: UniqueDefinition[];
};

/** Matches a `(min-max)` range, decimal-capable. */
const RANGE = /\((-?\d+(?:\.\d+)?)-(-?\d+(?:\.\d+)?)\)/g;

/** What the id of every Vaal modifier has: what a page asks for them by, before it has the data. */
const VAAL_ID = 'UniqueMutated';

/** The ids of the modifiers a Vaal Cultivation Orb put on an item. */
export function vaalModIds(item: Pick<ItemPlan, 'uniqueMods'>): string[] {
    return item.uniqueMods.flatMap(({ id }) =>
        id.includes(VAAL_ID) ? [id] : [],
    );
}

/** An item's base or unique by the map, a unique's with the Vaal modifiers the item has among its mods. */
export function itemReference(
    item: ItemPlan,
    map: ReferenceMap,
): PlanReference | undefined {
    const reference = item.base
        ? map[refKey(item.base.type, item.base.id)]
        : undefined;
    const vaal = vaalModIds(item).flatMap((id) => {
        const mod = map[refKey('vaalMod', id)]?.vaalMod;

        return mod ? [[id, mod] as const] : [];
    });

    return reference && vaal.length > 0
        ? {
              ...reference,
              uniqueMods: {
                  ...reference.uniqueMods,
                  ...Object.fromEntries(vaal),
              },
          }
        : reference;
}

/**
 * A definition's explicits with the Vaal modifiers of the item among them, each after the
 * modifier the plan has before it. The plan of transformed gloves names the transformed one
 * of a line, which is not transformed yet here.
 */
function withVaalLines(
    explicits: readonly DefinitionLine[],
    itemMods: readonly ItemMod[],
    mods: Readonly<Record<string, UniqueModRecord>>,
): DefinitionLine[] {
    const lines = [...explicits];

    itemMods.forEach(({ id }, index) => {
        const mod = mods[id];

        if (
            !mod ||
            !isVaalUnique(mod) ||
            lines.some((line) => line.id === id)
        ) {
            return;
        }

        const previous = itemMods[index - 1]?.id;
        const ordinary = previous && mods[previous]?.transformedFrom;
        const after = lines.findLastIndex(
            (line) => line.id && [previous, ordinary].includes(line.id),
        );

        lines.splice(after + 1, 0, { id });
    });

    return lines;
}

/** The picks its definition offers: each kept where its choice has that option. */
export function validPicks(
    definition: UniqueDefinition,
    picks: ItemPlan['picks'],
): Record<string, string> {
    const stored: Record<string, string> = Array.isArray(picks)
        ? {}
        : (picks ?? {});
    const valid: Record<string, string> = {};

    for (const choice of definition.choices ?? []) {
        const pick = stored[choice.id];

        if (choice.options.some((option) => option.id === pick)) {
            valid[choice.id] = pick;
        }
    }

    return valid;
}

/**
 * The data of a unique reference: the bases its options put it on, its own entry (its
 * flavour), the mods its definition names, the gems its skill lines name, the definition
 * itself without the lines the item lacks (`absentLines`) and with those of its Vaal modifiers,
 * and the augments in its sockets.
 * Null for a unique without a definition.
 */
export function uniqueData(
    reference: PlanReference | undefined,
    augments: Record<string, TooltipAugment & Partial<CoreAugment>> = {},
    {
        absentLines = [],
        uniqueMods = [],
    }: Partial<Pick<ItemPlan, 'absentLines' | 'uniqueMods'>> = {},
): UniqueData | null {
    const whole = reference?.definition;

    if (!reference || !whole) {
        return null;
    }

    const present = (line: DefinitionLine) =>
        !absentLines.includes(line.id ?? line.text ?? '');
    const mods = reference.uniqueMods ?? {};
    const hasVaal = uniqueMods.some(
        ({ id }) => mods[id] && isVaalUnique(mods[id]),
    );
    const definition =
        absentLines.length === 0 && !hasVaal
            ? whole
            : {
                  ...whole,
                  ...(whole.implicits
                      ? { implicits: whole.implicits.filter(present) }
                      : {}),
                  explicits: withVaalLines(
                      whole.explicits.filter(present),
                      uniqueMods,
                      mods,
                  ),
              };

    const items = { ...(reference.baseItems ?? {}) } as Record<
        string,
        TooltipItem & CoreBase
    >;
    const own = reference.uniqueItem ?? items[definition.base];

    if (!own) {
        return null;
    }

    items[definition.unique] = {
        ...own,
        name: reference.name,
        rarity: 'unique',
        flavourText: own.flavourText ?? reference.flavour?.split('\n') ?? null,
    } as TooltipItem & CoreBase;

    return {
        items,
        // An augment from data without its slots goes in no socket: item-core says so.
        augments: augments as Record<string, TooltipAugment & CoreAugment>,
        mods,
        gems: reference.gems ?? {},
        passives: reference.passives ?? {},
        uniques: [definition],
    };
}

/**
 * A definition line whose option picks a roll of its mod (a timeless jewel's conqueror, From
 * Nothing's keystone): how it reads with that option (`shown`, the server's PickedRollLines).
 */
export type PickedRollLine = DefinitionLine & { shown: string };

/** The line of a mod among a unique's own that its option words, if it is one. */
export function pickedLine(
    { implicits, explicits }: ReturnType<typeof uniqueLines>,
    id: string,
): PickedRollLine | undefined {
    return [...implicits, ...explicits].find(
        (line): line is PickedRollLine => line.id === id && 'shown' in line,
    );
}

/**
 * The definition of a unique on another base than its own (one runeforging turned it into, or
 * another of the same name): that base's implicits in place of its own base's.
 */
function onOtherBase(
    definition: UniqueDefinition,
    base: string,
    { items }: UniqueData,
): UniqueDefinition {
    const before = items[definition.base]?.implicits ?? [];

    return {
        ...definition,
        base,
        implicits: [
            ...(items[base].implicits ?? []).map((id) => ({ id })),
            ...(definition.implicits ?? []).filter(
                ({ id }) => id === undefined || !before.includes(id),
            ),
        ],
    };
}

/**
 * The definition an item of the unique is read by: its own, that of another base it is on, or
 * on Fists of Stone the one its gloves have there (item-core's `itemDefinition`).
 */
export function wornDefinition(
    { wornAs, runeforgedBase }: Pick<ItemPlan, 'wornAs' | 'runeforgedBase'>,
    data: UniqueData,
): UniqueDefinition {
    const [definition] = data.uniques;

    if (!wornAs && runeforgedBase && data.items[runeforgedBase]) {
        return onOtherBase(definition, runeforgedBase, data);
    }

    return (
        (wornAs &&
            itemDefinition(data, {
                unique: definition.unique,
                base: wornAs,
            })) ||
        definition
    );
}

/** The bases the unique turns into on a Martial Artist, each by id with its name; none for one that is no gloves. */
export function transformedBases(
    reference: PlanReference | undefined,
): { id: string; name: string }[] {
    return Object.entries(reference?.baseItems ?? {}).flatMap(
        ([id, { name, unmodifiable }]) => (unmodifiable ? [{ id, name }] : []),
    );
}

/**
 * The planned unique as item-core holds it: its definition at its options picked, each
 * mod at the values the plan stores for it (the top of its range where it stores none,
 * or values of another count of rolls), its quality, corruption and the augments in its
 * sockets, those past its definition's (a corruption's, an augment's) too. Null where its definition does not build (a mod or a base the data lacks).
 */
export function uniqueInstance(
    item: ItemPlan,
    data: UniqueData,
    sockets: (string | null)[] = [],
): ItemInstance | null {
    const definition = wornDefinition(item, data);
    let instance: ItemInstance;

    try {
        instance = newUnique(
            { ...data, uniques: [definition] },
            definition.unique,
            validPicks(definition, item.picks),
        );
    } catch (error) {
        reportCaught(`unique ${definition.unique}`, error);

        return null;
    }

    const stored = new Map(item.uniqueMods.map((mod) => [mod.id, mod]));
    const lines = uniqueLines(definition, instance.picks);
    const rolled = (mods: readonly ItemMod[] | undefined): ExplicitMod[] =>
        (mods ?? []).map((mod) => {
            const own = stored.get(mod.id);

            if (own?.values.length !== mod.values.length) {
                return mod;
            }

            const picked = pickedLine(lines, mod.id)?.rolls;

            return {
                id: mod.id,
                ...marksOf(own),
                values: own.values.map((value, index) =>
                    picked?.[index] && picked[index][0] === picked[index][1]
                        ? picked[index][0]
                        : value,
                ),
            };
        });

    return {
        ...instance,
        ...(instance.implicits
            ? { implicits: rolled(instance.implicits) }
            : {}),
        explicits: rolled(instance.explicits),
        ...(item.props.quality > 0 ? { quality: item.props.quality } : {}),
        ...(item.corrupted ? { corrupted: true } : {}),
        ...(item.twiceCorrupted ? { twiceCorrupted: true } : {}),
        ...(item.sanctified ? { sanctified: true } : {}),
        ...(item.itemLevel !== null ? { itemLevel: item.itemLevel } : {}),
        sockets: Array.from(
            { length: Math.max(instance.sockets.length, sockets.length) },
            (_, index) => sockets[index] ?? null,
        ),
    };
}

/** An instance's mods, its implicits' and explicits', as the plan stores them. */
export function instanceUniqueMods(instance: ItemInstance): ItemMod[] {
    return [...(instance.implicits ?? []), ...(instance.explicits ?? [])].map(
        (mod) => ({ id: mod.id, values: [...mod.values] }),
    );
}

/** A roll of a mod, its raw range and the range its line shows. */
interface ShownRoll {
    min: number;
    max: number;
    shownMin: number;
    shownMax: number;
}

/** A shown number rounded as a line shows it: whole, or to two decimals. */
function rounded(value: number): number {
    return Math.round(value * 100) / 100;
}

/** A raw value as its line shows it, along the roll's shown range. */
function toShown(roll: ShownRoll, raw: number): number {
    if (roll.max === roll.min) {
        return roll.shownMax;
    }

    return rounded(
        roll.shownMin +
            ((raw - roll.min) * (roll.shownMax - roll.shownMin)) /
                (roll.max - roll.min),
    );
}

/** A shown number's raw value, along the roll's shown range, whole where its range is. */
function toRaw(roll: ShownRoll, shown: number): number {
    if (roll.shownMax === roll.shownMin) {
        return roll.max;
    }

    const raw =
        roll.min +
        ((shown - roll.shownMin) * (roll.max - roll.min)) /
            (roll.shownMax - roll.shownMin);

    return Number.isInteger(roll.min) && Number.isInteger(roll.max)
        ? Math.round(raw)
        : raw;
}

/** The mod's rolls, each with the range its definition line gives in place of its own. */
function shownRolls(
    record: UniqueModRecord,
    lineRolls?: readonly (readonly [number, number])[],
): ShownRoll[] {
    return record.rolls.map((roll, index) => {
        const ends = [roll.displayMin ?? roll.min, roll.displayMax ?? roll.max];

        // The data gives the shown ends low to high: a "(10-20)% less" of -20 to -10 shows
        // its lowest roll as 20.
        if (roll.max <= 0 && ends[0] >= 0) {
            ends.reverse();
        }

        const own: ShownRoll = {
            min: roll.min,
            max: roll.max,
            shownMin: ends[0],
            shownMax: ends[1],
        };
        const range = lineRolls?.[index];

        if (!range) {
            return own;
        }

        const [min, max] = range;

        return {
            min,
            max,
            shownMin: toShown(own, min),
            shownMax: toShown(own, max),
        };
    });
}

/** A "Grants Skill" line: its level, a number or a range, and the skill. */
export const GRANTS_SKILL = /^Grants Skill: (?:Level (\S+) )?(.+)$/;

/**
 * The line the editor writes a mod by, and which of its rolls each range in it stands
 * for: the mod's text, its ranges those of its line where the definition gives its own.
 * Its ranges stand for the rolls that roll, in order; a mod whose text has another count
 * of ranges shows as text, with nothing to take.
 */
export function uniqueModLine(
    record: UniqueModRecord,
    lineRolls?: readonly (readonly [number, number])[],
): { line: UniqueModLine; rolls: number[] } {
    const rolls = shownRolls(record, lineRolls);
    const ranged = (record.rollOrder ?? rolls.map((_, index) => index)).filter(
        (index) => rolls[index].min !== rolls[index].max,
    );
    const text = record.stats.join('\n');
    const ranges = text.match(RANGE) ?? [];

    if (ranges.length !== ranged.length) {
        return { line: { template: text, rolls: [] }, rolls: [] };
    }

    let slot = 0;
    const template = text.replace(RANGE, () => {
        const roll = rolls[ranged[slot++]];

        return `(${Math.min(roll.shownMin, roll.shownMax)}-${Math.max(roll.shownMin, roll.shownMax)})`;
    });

    return {
        line: {
            template,
            rolls: ranged.map((index) => ({
                min: Math.min(rolls[index].shownMin, rolls[index].shownMax),
                max: Math.max(rolls[index].shownMin, rolls[index].shownMax),
            })),
        },
        rolls: ranged,
    };
}

/** A mod's raw values as its line's ranges show them, one per range. */
export function shownValues(
    record: UniqueModRecord,
    values: readonly number[],
    lineRolls?: readonly (readonly [number, number])[],
): number[] {
    const rolls = shownRolls(record, lineRolls);

    return uniqueModLine(record, lineRolls).rolls.map((index) =>
        toShown(rolls[index], values[index] ?? rolls[index].max),
    );
}

/** A mod's raw values with the numbers its line's ranges show put back, one per range. */
export function rawValues(
    record: UniqueModRecord,
    values: readonly number[],
    shown: readonly number[],
    lineRolls?: readonly (readonly [number, number])[],
): number[] {
    const rolls = shownRolls(record, lineRolls);
    const next = rolls.map((roll, index) => values[index] ?? roll.max);

    uniqueModLine(record, lineRolls).rolls.forEach((index, slot) => {
        if (shown[slot] !== undefined) {
            next[index] = toRaw(rolls[index], shown[slot]);
        }
    });

    return next;
}

const NUMBER = /[+-]?\d+(?:\.\d+)?/g;

/**
 * A mod's line as the editor writes it, a fixed one at its planned values: a real item's may
 * differ from what the mod has now ("+36%" where it is fixed at +40%).
 */
function plannedLine(
    record: UniqueModRecord,
    values: readonly number[],
    lineRolls?: readonly (readonly [number, number])[],
): UniqueModLine {
    const { line } = uniqueModLine(record, lineRolls);
    const rolls = shownRolls(record, lineRolls);

    if (
        line.rolls.length > 0 ||
        rolls.every((roll, index) => roll.max === (values[index] ?? roll.max))
    ) {
        return line;
    }

    const numbers = line.template.match(NUMBER) ?? [];

    // Each number must stand for a roll, or there is no telling which one to write.
    if (numbers.length !== rolls.length) {
        return line;
    }

    let slot = 0;

    return {
        ...line,
        template: line.template.replace(NUMBER, (written) => {
            const roll = rolls[slot];
            const value = values[slot++] ?? roll.max;
            const shown = rounded(
                roll.max === 0 ? value : (value * Number(written)) / roll.max,
            );

            return written.startsWith('+') && shown > 0
                ? `+${shown}`
                : String(shown);
        }),
    };
}

/** One of a planned unique's lines in the editor: a mod with its values as its line shows them, or a text line. */
export interface UniqueRow {
    key: string;
    /** The mod's id; null for a text line. */
    id: string | null;
    line: UniqueModLine;
    /** One value per range of `line`, as it shows them. */
    shown: number[];
    /** The mod's raw values with the shown ones put back. */
    raw: (shown: readonly number[]) => number[];
}

/**
 * A planned unique's lines at its options picked, as the editor shows them: each mod (its
 * implicits', then its explicits') at its planned values, then its text lines. Its skill
 * lines are the tooltip's (see `skillLines`): a mod with no line of its own beside the
 * skill it grants (a Herald's) has no row. None for a unique without a definition.
 */
export function uniqueRows(
    item: ItemPlan,
    reference: PlanReference | undefined,
): UniqueRow[] {
    const data = uniqueData(reference, {}, item);
    const instance = data ? uniqueInstance(item, data) : null;

    if (!data || !instance) {
        return [];
    }

    const definition = wornDefinition(item, data);
    const lines = uniqueLines(definition, validPicks(definition, item.picks));
    const all = [...lines.implicits, ...lines.explicits];
    const modRows = instanceUniqueMods(instance).flatMap(
        (mod, index, mods): UniqueRow[] => {
            const own = data.mods[mod.id] as UniqueModRecord | undefined;
            const picked = pickedLine(lines, mod.id);
            const record =
                own && picked
                    ? { ...own, stats: picked.shown.split('\n') }
                    : own;

            if (!record || record.stats.length === 0) {
                return [];
            }

            const lineRolls = all.find((line) => line.id === mod.id)?.rolls;

            return [
                {
                    // Two choices may pick the same mod.
                    key:
                        mods.findIndex(({ id }) => id === mod.id) === index
                            ? mod.id
                            : `${mod.id}:${index}`,
                    id: mod.id,
                    line: plannedLine(record, mod.values, lineRolls),
                    shown: shownValues(record, mod.values, lineRolls),
                    raw: (shown) =>
                        rawValues(record, mod.values, shown, lineRolls),
                },
            ];
        },
    );
    const textRows = all.flatMap((line): UniqueRow[] => {
        const text = line.text;

        return text === undefined || GRANTS_SKILL.test(text)
            ? []
            : [
                  {
                      key: `text:${text}`,
                      id: null,
                      line: { template: text, rolls: [] },
                      shown: [],
                      raw: () => [],
                  },
              ];
    });

    return [...modRows, ...textRows];
}

/** A base's implicits in the editor, each at its values; with none shown where the item has none. */
export function implicitRows(
    item: ItemPlan,
    reference: PlanReference | undefined,
): (UniqueRow & { id: string })[] {
    const ids = reference?.item?.implicits ?? [];

    return ids.flatMap((id) => {
        const mod = reference?.implicitMods?.[id];

        if (!mod || mod.stats.length === 0) {
            return [];
        }

        const stored = item.implicits?.find((rolled) => rolled.id === id);
        const values = stored?.values ?? mod.rolls.map((roll) => roll.max);

        return [
            {
                key: `implicit:${id}`,
                id,
                line: plannedLine(mod, values),
                shown: stored ? shownValues(mod, values) : [],
                raw: (shown: readonly number[]) =>
                    rawValues(mod, values, shown),
            },
        ];
    });
}

/** An item's enchantments in the editor, each at its values; an instilled notable by its name. */
export function enchantRows(item: ItemPlan, map: ReferenceMap): UniqueRow[] {
    const { enchants, mods, passives } = itemEnchants(item, map);

    return enchants.map(({ id, values }): UniqueRow => {
        const passive = passives[values[0]];

        return {
            key: `enchant:${id}`,
            id,
            line:
                mods[id].stats.length === 0 && passive
                    ? { template: `Allocates ${passive.name}`, rolls: [] }
                    : plannedLine(mods[id], values),
            shown: shownValues(mods[id], values),
            raw: (shown) => rawValues(mods[id], values, shown),
        };
    });
}
