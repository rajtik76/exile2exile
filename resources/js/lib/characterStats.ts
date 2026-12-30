import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import { itemStats } from '@poe2-toolkit/item-core';
import type {
    ItemInstance,
    ItemStatsData,
    ItemStatSource,
} from '@poe2-toolkit/item-core';
import {
    characterAttributes,
    equipmentStats,
} from '@poe2-toolkit/paperdoll-core';
import type {
    EquipmentStat,
    PaperdollCoreData,
} from '@poe2-toolkit/paperdoll-core';
import { treeStats } from '@poe2-toolkit/tree-core';
import type { TreeData, TreeStat } from '@poe2-toolkit/tree-core';
import { resolveAscendancyName, resolveClassId } from '@/lib/classCatalog';
import { plannedRawValues, tooltipMod } from '@/lib/itemTooltip';
import type { QualityTypes } from '@/lib/itemTooltip';
import type { ModMap } from '@/lib/modLines';
import {
    dollAugments,
    equipmentData,
    itemInstance,
    plannerEquipment,
} from '@/lib/paperdoll';
import { phaseEquipment } from '@/lib/phaseEquipment';
import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import { countedItems } from '@/lib/skillLevels';
import type {
    CharacterAttributes,
    ItemMod,
    ItemPlan,
    PlanBuild,
    PlanSection,
    WeaponSetNumber,
} from '@/types/planner';

/**
 * What the character of a phase has, counted by poe2-toolkit from its passives, quest
 * rewards, jewels and equipment.
 */

/** What the stats are read from beside the plan itself. */
export interface CharacterStatsData {
    tree: TreeData;
    layout: PaperdollCoreData['layout'];
    descriptions: readonly StatDescriptions[];
    qualityTypes: QualityTypes;
    references: ReferenceMap;
    mods: ModMap;
}

/** A stat of the character, with what gives it. */
export type CharacterStat = EquipmentStat | TreeStat<ItemStatSource>;

export interface CharacterStats {
    stats: CharacterStat[];
    /** The lines the plan knows only as text, or whose values cannot be read: in no sum. */
    unread: string[];
}

/** The stats of a phase with a weapon set in hand; throws where the data lacks something it names. */
export function phaseStats(
    data: CharacterStatsData,
    build: PlanBuild,
    { tree, items }: Pick<PlanSection, 'tree' | 'items'>,
    weaponSet: WeaponSetNumber,
): CharacterStats {
    const { references, mods, descriptions } = data;
    const slots = items.slots ?? {};
    const bodyRunes = items.bodyRunes ?? [];
    const allocation = tree.allocation;
    const read = (item: ItemPlan): ItemInstance => {
        const made = itemInstance(item, references, mods, descriptions);

        if (!made) {
            throw new Error(`no base of "${item.name || item.base?.id}"`);
        }

        return made;
    };
    const jewels = Object.entries(allocation?.jewels ?? {});
    const worn = countedItems(slots, weaponSet);
    const known = equipmentData(
        [
            ...Object.values(slots),
            ...jewels.flatMap(([, { item }]) => (item ? [item] : [])),
        ],
        references,
        mods,
    );
    const itemData = {
        ...known,
        augments: dollAugments(known.augments, bodyRunes, references),
        qualityTypes: data.qualityTypes,
    } as unknown as ItemStatsData & Omit<PaperdollCoreData, 'layout'>;
    // A socket an instilled notable opens (Zarokh's Gift) is no allocated one, yet its jewel counts.
    const granted = worn.flatMap((item) =>
        grantedPassives(read(item), itemData),
    );
    const allocated = [
        ...new Set([...(allocation?.allocated ?? []), ...granted]),
    ];
    const socketed = jewels.filter(([node]) =>
        allocated.includes(Number(node)),
    );
    const instances = Object.fromEntries(
        socketed.flatMap(([node, { item }]) =>
            item ? [[node, read(item)]] : [],
        ),
    );
    const counted = [
        ...worn,
        ...socketed.flatMap(([, { item }]) => (item ? [item] : [])),
    ];

    return {
        stats: [
            ...treeStats(
                data.tree,
                {
                    classId:
                        resolveClassId(data.tree, build.className) ?? undefined,
                    ascendId:
                        resolveAscendancyName(
                            data.tree,
                            build.className,
                            build.ascendId,
                        ) ?? undefined,
                    // The plan keeps the rewards beside the allocation, tree-core reads them among it.
                    allocated: [...allocated, ...(tree.questRewards ?? [])],
                    attributeChoices: allocation?.attributeChoices,
                    variantChoices: allocation?.variantChoices,
                    weaponSets: allocation?.weaponSets,
                },
                {
                    weaponSet,
                    jewels: Object.fromEntries(
                        Object.entries(instances).map(([node, jewel]) => [
                            node,
                            itemStats(itemData, jewel),
                        ]),
                    ),
                    granted: Object.values(instances).flatMap((jewel) =>
                        grantedPassives(jewel, itemData),
                    ),
                },
            ),
            ...equipmentStats(
                { ...itemData, layout: data.layout },
                plannerEquipment(slots, references, mods, descriptions),
                {
                    ...phaseEquipment(data.tree, tree),
                    weaponSet,
                    tattooedRunes: bodyRunes.map((rune) =>
                        rune
                            ? (references[refKey('rune', rune.id)]?.name ??
                              rune.id)
                            : null,
                    ),
                },
            ),
        ],
        unread: [
            ...counted
                .flatMap((item) => [
                    ...item.stats,
                    ...(item.jewels ?? []).flatMap(
                        (jewel) => jewel?.stats ?? [],
                    ),
                ])
                .filter((stat) => !isRead(stat, mods, descriptions))
                .map(({ text }) => text),
            // A jewel known by its text alone, or in a socket nothing the plan knows opens.
            ...jewels.flatMap(([node, jewel]) =>
                jewel.item && allocated.includes(Number(node))
                    ? []
                    : jewel.mods,
            ),
        ],
    };
}

/** The passives an item gives the character: an amulet's instilled notable, a unique's. */
function grantedPassives(
    { implicits = [], explicits = [], enchants = [] }: ItemInstance,
    { mods }: Pick<ItemStatsData, 'mods'>,
): number[] {
    return [...implicits, ...explicits, ...enchants].flatMap(({ id, values }) =>
        (mods[id]?.rolls ?? []).flatMap((roll, index) =>
            roll.passive && values?.[index] ? [values[index]] : [],
        ),
    );
}

function isRead(
    stat: ItemMod,
    mods: ModMap,
    descriptions: readonly StatDescriptions[],
): boolean {
    const mod = stat.modId ? mods[stat.modId] : undefined;

    return (
        mod !== undefined &&
        mod.rawRolls !== null &&
        plannedRawValues(tooltipMod(mod), stat, descriptions) !== null
    );
}

/** A line that may change an attribute. */
const NAMES_ATTRIBUTE = /\b(Strength|Dexterity|Intelligence|Attributes?)\b/;

/**
 * The character's attributes, or null where they are not certain: something changes them in
 * a way the toolkit does not count, or a line that may is not known.
 */
export function certainAttributes(
    tree: TreeData,
    build: PlanBuild,
    { stats, unread }: CharacterStats,
): CharacterAttributes | null {
    const base = tree.classes.find(
        ({ id }) => id === resolveClassId(tree, build.className),
    );

    if (!base || unread.some((line) => NAMES_ATTRIBUTE.test(line))) {
        return null;
    }

    const { attributes, notApplied } = characterAttributes(
        { str: base.baseStr, dex: base.baseDex, int: base.baseInt },
        stats,
    );

    return notApplied.length > 0 ? null : attributes;
}
