/**
 * A planned item checked by the game's rules as poe2-toolkit's item-core puts an item
 * together (`assembleItem`): its base or unique, rarity, mods, sockets and jewels. The
 * editor shows what does not fit; the toolkit holds the rules.
 */

import { assembleItem, ItemPartsError } from '@poe2-toolkit/item-core';
import type {
    AssembleData,
    AssembleMod,
    ItemInstance,
    ItemParts,
    ItemProblem,
} from '@poe2-toolkit/item-core';
import { isDesecrated } from '@poe2-toolkit/mod-core';
import type { Bone, ModSource } from '@poe2-toolkit/mod-core';
import type { StatDescriptions } from '@poe2-toolkit/stat-descriptions';
import { augmentsFromLines } from '@poe2-toolkit/tooltip-core';
import type { ItemInstanceData } from '@poe2-toolkit/tooltip-core';
import { reportCaught } from '@/lib/errorReport';
import type { QualityTypes } from '@/lib/itemTooltip';
import type { ModInfo, ModMap } from '@/lib/modLines';
import { equipmentData, itemInstance } from '@/lib/paperdoll';
import type { ReferenceMap } from '@/lib/planReferences';
import type { ItemPlan } from '@/types/planner';

/** A catalogue mod as assembleItem reads it: where it rolls, its raw rolls. */
function assembleMod(mod: ModInfo): AssembleMod | null {
    if (mod.domain === undefined || mod.spawnWeights === undefined) {
        return null;
    }

    return {
        domain: mod.domain,
        domainId: mod.domainId ?? null,
        generationType: mod.type === 'prefix' ? 'Prefix' : 'Suffix',
        group: mod.group,
        level: mod.level,
        ...(mod.spawnLevel !== undefined ? { spawnLevel: mod.spawnLevel } : {}),
        tier: mod.tier,
        spawnWeights: mod.spawnWeights,
        families: mod.families,
        rolls: mod.rawRolls ?? mod.rolls,
        ...(mod.transformedFrom
            ? { transformedFrom: mod.transformedFrom.id }
            : {}),
    };
}

/** The ordinary mod one of Fists of Stone was on the gloves, which item-core counts it as. */
function ordinaryMod(
    mod: AssembleMod,
    from: NonNullable<ModInfo['transformedFrom']>,
): AssembleMod {
    return {
        ...mod,
        domain: from.domain,
        domainId: from.domainId,
        transformedFrom: undefined,
    };
}

/** An item as item-core holds it, as the parts it is put together from. */
export function itemParts(instance: ItemInstance): ItemParts {
    return {
        // A unique's base too: gloves on Fists of Stone are read by their transformed mods.
        base: instance.base,
        ...(instance.unique !== undefined
            ? { unique: instance.unique, picks: instance.picks }
            : { rarity: instance.rarity }),
        ...(instance.itemLevel !== undefined
            ? { itemLevel: instance.itemLevel }
            : {}),
        ...(instance.quality !== undefined
            ? { quality: instance.quality }
            : {}),
        ...(instance.corrupted ? { corrupted: true } : {}),
        ...(instance.twiceCorrupted ? { twiceCorrupted: true } : {}),
        ...(instance.sanctified ? { sanctified: true } : {}),
        ...(instance.exceptional ? { exceptional: true } : {}),
        ...(instance.mirrored ? { mirrored: true } : {}),
        ...(instance.foil ? { foil: true } : {}),
        ...(instance.qualityType ? { qualityType: instance.qualityType } : {}),
        ...(instance.enchants ? { enchants: instance.enchants } : {}),
        ...(instance.implicits ? { implicits: instance.implicits } : {}),
        ...(instance.explicits ? { explicits: instance.explicits } : {}),
        sockets: instance.sockets,
        ...(instance.jewels
            ? {
                  jewels: instance.jewels.map((jewel) =>
                      jewel ? itemParts(jewel) : null,
                  ),
              }
            : {}),
    };
}

/**
 * What does not fit in a planned item by the game's rules, or null where it cannot be
 * checked: no known base, a mod whose data does not say where it rolls (an older era's), a
 * desecrated mod before the bones that put it there are loaded, a Catalyst's quality before
 * its kinds are.
 */
export function itemProblems(
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
    descriptions: readonly StatDescriptions[] | null,
    bones: readonly Bone[] | null,
    qualityTypes: QualityTypes | null = null,
): readonly ItemProblem[] | null {
    const instance = itemInstance(item, map, mods, descriptions);

    if (!instance || (instance.qualityType && !qualityTypes)) {
        return null;
    }

    // The runes of data from before rune-extractor 1.6 lack their slots: item-core lets
    // such an augment in no socket, which is what such data can tell.
    const equipment = equipmentData([item], map, mods);
    const data = {
        ...equipment,
        mods: { ...equipment.mods },
        modSources: [] as ModSource[],
        ...(bones ? { bones } : {}),
        ...(qualityTypes ? { qualityTypes } : {}),
    } as unknown as AssembleData & {
        mods: Record<string, AssembleMod>;
        modSources: ModSource[];
    };
    const ids = [
        ...item.stats,
        ...(item.jewels ?? []).flatMap((jewel) => jewel?.stats ?? []),
    ].flatMap((stat) => (stat.modId ? [stat.modId] : []));

    for (const id of ids) {
        const mod = mods[id] ? assembleMod(mods[id]) : null;

        const from = mods[id]?.transformedFrom;
        const ordinary = mod && from ? ordinaryMod(mod, from) : mod;

        if (!mod || !ordinary || (!bones && isDesecrated(ordinary))) {
            return null;
        }

        data.mods[id] = { ...data.mods[id], ...mod };

        if (from) {
            data.mods[from.id] ??= ordinary;
        }

        data.modSources.push(
            ...(mods[id].sources ?? []).map((source) => ({
                mod: id,
                ...source,
            })),
        );
    }

    const problems: ItemProblem[] = [];

    try {
        // What a real item has from before a patch, or by a corruption, stands past its
        // roll; an affix the author picks does not.
        assembleItem(data, itemParts(instance), {
            onLegacyValue: (problem) => {
                if (!instance.unique && problem.part === 'explicit') {
                    problems.push(problem);
                }
            },
        });

        return problems;
    } catch (error) {
        if (error instanceof ItemPartsError) {
            // A real item from before a change of its unique lacks more than was replaced.
            return error.problems.filter(
                ({ problem }) =>
                    problem !== 'missing' || !item.absentLines?.length,
            );
        }

        throw error;
    }
}

/**
 * The ways to fill a pasted item's sockets with the augments its rune lines say it holds
 * (tooltip-core's `augmentsFromLines`: the copied text names no augment, only what they
 * add), fewest augments first; several where the lines cannot tell them apart. `runes` are
 * the augments to look among. Null where it cannot be read: no known base, no stat
 * descriptions yet.
 */
export function socketFillings(
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
    descriptions: readonly StatDescriptions[] | null,
    runes: ReferenceMap,
    lines: readonly string[],
): (string | null)[][] | null {
    const instance = itemInstance(item, map, mods, descriptions);

    if (!instance || descriptions === null) {
        return null;
    }

    const augments = Object.fromEntries(
        Object.values(runes).flatMap((rune) =>
            rune.augment ? [[rune.id, rune.augment]] : [],
        ),
    );
    const data = {
        ...equipmentData([item], map, mods),
        augments,
        descriptions,
    } as unknown as ItemInstanceData;

    try {
        return augmentsFromLines(data, instance, lines);
    } catch (error) {
        reportCaught('runes of a pasted item', error);

        return null;
    }
}

/** Why a part does not fit, as the editor says it. */
const PROBLEMS: Record<string, string> = {
    unknown: 'is not in the game data',
    'unique-base': 'is not the base of this unique',
    'not-on-base': 'does not roll on this item',
    limit: 'is past what the item takes',
    values: 'has another count of values than its rolls',
    range: 'is outside its range',
    family: 'shares a group with another modifier',
    duplicate: 'is on the item twice',
    'item-level': 'needs a higher item level',
    'not-affix': 'is no prefix or suffix',
    'not-implicit': 'is not an implicit of this base',
    'not-in-definition': "is not one of this unique's modifiers",
    definition: 'has a definition that does not fit the game data',
    'no-socket': 'has no socket there',
    'socket-bound': 'cannot be replaced',
    slot: 'does not go in this item',
    unique: 'does not go in a unique',
    jewellery: 'does not go in jewellery',
    corrupted: 'does not go in a corrupted item',
    only: 'is not the kind this item takes',
    'not-jewel': 'is not a jewel',
    'not-rare': 'needs a rare item',
    'not-unique': 'needs a unique item',
    'not-corrupted': 'needs a corrupted item',
    missing: 'is missing from this unique',
    'not-enchant': 'is no enchantment',
    'not-fracturable': 'cannot be fractured',
    'not-fractured': 'is Bloodforged and has to be marked as fractured',
    'not-explicit': 'cannot be marked',
    'not-craftable': 'cannot be both crafted and desecrated',
};

/** The lines of the mods a problem can name: the catalogue's, a unique's own. */
type ModLines = Readonly<Record<string, { stats: readonly string[] }>>;

/** The part a problem is with, as the editor names it. */
function partName(problem: ItemProblem, mods: ModLines): string {
    const text = problem.id ? mods[problem.id]?.stats.join(' / ') : undefined;

    switch (problem.part) {
        case 'explicit':
        case 'implicit':
            // One that names a passive has no line of its own.
            return `Modifier "${text || problem.id}"`;
        case 'enchant':
            return `Enchantment "${text || problem.id}"`;
        case 'qualityType':
            return 'Catalyst';
        case 'socket':
            return `Rune "${problem.id}"`;
        case 'jewel':
            return `Jewel ${(problem.index ?? 0) + 1}`;
        case 'corrupted':
            return 'Corruption';
        case 'twiceCorrupted':
            return 'The second corruption';
        case 'sanctified':
            return 'Sanctification';
        case 'itemLevel':
            return 'Item level';
        case 'pick':
            return `Option "${problem.id}"`;
        default:
            return problem.part[0].toUpperCase() + problem.part.slice(1);
    }
}

/** A problem of the parts as the editor says it; a jewel's own problems after it. */
export function problemMessages(
    problems: readonly ItemProblem[],
    mods: ModLines,
): string[] {
    return problems.flatMap((problem) => {
        if (problem.problem === 'jewel') {
            return problemMessages(problem.problems ?? [], mods).map(
                (message) => `${partName(problem, mods)}: ${message}`,
            );
        }

        return [
            `${partName(problem, mods)} ${PROBLEMS[problem.problem] ?? problem.problem}.`,
        ];
    });
}
