import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import { itemStats, uniqueLines } from '@poe2-toolkit/item-core';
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
    SCENE_SLOT,
} from '@/lib/paperdoll';
import { phaseEquipment } from '@/lib/phaseEquipment';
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
    /** The stats of implicits with a range the plan has no value for: in no sum. */
    unrolled: string[];
    /** The mods the plan names and the data no longer has as they are stored: in no sum. */
    unknown: string[];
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
    const allocated = allocation?.allocated ?? [];
    const granted = worn.flatMap((item) =>
        grantedPassives(read(item), itemData),
    );
    // A socket an instilled notable opens (Zarokh's Gift) is no allocated one, yet its jewel counts.
    const open = new Set([...allocated, ...granted]);
    const socketed = jewels.filter(([node]) => open.has(Number(node)));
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
                    granted: [
                        ...granted,
                        ...Object.values(instances).flatMap((jewel) =>
                            grantedPassives(jewel, itemData),
                        ),
                    ],
                },
            ),
            ...equipmentStats(
                { ...itemData, layout: data.layout },
                plannerEquipment(slots, references, mods, descriptions),
                {
                    ...phaseEquipment(data.tree, tree),
                    weaponSet,
                    tattooedRunes: bodyRunes.map((rune) => rune?.id ?? null),
                },
            ),
            // An item the paper doll has no slot for (an Assassin's coin).
            ...Object.entries(slots).flatMap(([slot, item]) =>
                slot in SCENE_SLOT
                    ? []
                    : itemStats(itemData, read(item)).map((stat) => ({
                          ...stat,
                          source: {
                              kind: 'item' as const,
                              slot,
                              source: stat.source,
                          },
                      })),
            ),
        ],
        unrolled: counted.flatMap((item) =>
            unrolledStats(read(item), itemData),
        ),
        unknown: counted.flatMap((item) => unknownMods(item, read(item))),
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
            ...counted.flatMap((item) =>
                textLines(read(item), itemData).filter(
                    (text) => !item.absentLines?.includes(text),
                ),
            ),
            // A jewel known by its text alone, or in a socket nothing the plan knows opens.
            ...jewels.flatMap(([node, jewel]) =>
                jewel.item && open.has(Number(node)) ? [] : jewel.mods,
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

/** What the implicits of the item's base would give, had the plan their values. */
function unrolledStats(
    { base, unique, implicits = [] }: ItemInstance,
    { items, mods, uniques }: Pick<ItemStatsData, 'items' | 'mods' | 'uniques'>,
): string[] {
    // A unique's come with its definition, at the top of their range.
    if (uniques?.some((definition) => definition.unique === unique)) {
        return [];
    }

    return (items[base]?.implicits ?? [])
        .filter((id) => !implicits.some((mod) => mod.id === id))
        .flatMap((id) => mods[id]?.rolls ?? [])
        .filter(({ min, max }) => min !== max)
        .map(({ stat }) => stat);
}

/** The lines of a unique that its definition has as text alone, without a mod. */
function textLines(
    { unique, picks }: ItemInstance,
    { uniques }: Pick<ItemStatsData, 'uniques'>,
): string[] {
    const definition = uniques?.find((each) => each.unique === unique);

    if (!definition) {
        return [];
    }

    const { implicits, explicits } = uniqueLines(definition, picks);

    return [...implicits, ...explicits].flatMap(({ id, text }) =>
        id === undefined && text ? [text] : [],
    );
}

/** The enchantments and the unique's mods the plan stores that the built item is without. */
function unknownMods(
    { enchants = [], uniqueMods }: ItemPlan,
    built: ItemInstance,
): string[] {
    const has = (mods: readonly { id: string }[] | undefined, id: string) =>
        mods?.some((mod) => mod.id === id) ?? false;

    return [
        ...enchants.filter(({ id }) => !has(built.enchants, id)),
        ...uniqueMods.filter(
            ({ id }) => !has(built.implicits, id) && !has(built.explicits, id),
        ),
    ].map(({ id }) => id);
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

/** A line that may change an attribute: it names one, or changes what other mods and passives give. */
const MAY_CHANGE_ATTRIBUTE =
    /\b(Strength|Dexterity|Intelligence|Attributes?|Passives?|Conquered|Allocates)\b|\bbonuses gained from\b|\bEffect of (Prefixes|Suffixes)\b/i;

/** What an attribute passive gives while no attribute is picked for it. */
const UNPICKED_ATTRIBUTE = 'display_passive_attribute_text';

/** Whether the stat has a part in the attributes, by the toolkit's own rules. */
function changesAttribute(stat: string): boolean {
    const { breakdown, notApplied } = characterAttributes(
        { str: 0, dex: 0, int: 0 },
        [{ stat, value: 1 }],
    );

    return (
        notApplied.length > 0 ||
        Object.values(breakdown).some(
            ({ flat, increased }) => flat.length + increased.length > 0,
        )
    );
}

/**
 * The character's attributes, or null where they are not certain: something changes them in
 * a way the toolkit does not count, something that may is not known, or a passive has no
 * attribute picked.
 */
export function certainAttributes(
    tree: TreeData,
    build: PlanBuild,
    { stats, unread, unrolled, unknown }: CharacterStats,
): CharacterAttributes | null {
    const base = tree.classes.find(
        ({ id }) => id === resolveClassId(tree, build.className),
    );

    if (
        !base ||
        unknown.length > 0 ||
        unrolled.some(changesAttribute) ||
        unread.some((line) => MAY_CHANGE_ATTRIBUTE.test(line)) ||
        stats.some(({ stat }) => stat === UNPICKED_ATTRIBUTE)
    ) {
        return null;
    }

    const { attributes, notApplied } = characterAttributes(
        { str: base.baseStr, dex: base.baseDex, int: base.baseInt },
        stats,
    );

    return notApplied.length > 0 ? null : attributes;
}
