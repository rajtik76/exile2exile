import { attempt } from '@/lib/brokenParts';
import { enchantRefs } from '@/lib/itemTooltip';
import { collectTokens, refKey } from '@/lib/planReferences';
import type { ReferenceMap, RefType } from '@/lib/planReferences';
import { vaalModIds } from '@/lib/uniqueItems';
import { SECTION_KEYS } from '@/types/planner';
import type { ItemPlan, PlanSection } from '@/types/planner';
import type { TreeJewel } from '@/types/tree';

/** The items of the jewels made in a passive tree. */
export function treeItems(
    jewels: Record<number, TreeJewel> | undefined,
): ItemPlan[] {
    return Object.values(jewels ?? {}).flatMap((jewel) =>
        jewel.item ? [jewel.item] : [],
    );
}

/** Every item a phase holds: its equipment's, then its passive tree's jewels. */
export function phaseItems(section: PlanSection): ItemPlan[] {
    return [
        ...Object.values(section.items?.slots ?? {}),
        ...treeItems(section.tree?.allocation?.jewels),
    ];
}

/** What an item names: its base, runes, jewels, enchantments and Vaal modifiers. */
export function itemReferences(
    item: ItemPlan,
): { type: RefType; id: string }[] {
    return [
        ...(item.base ? [item.base] : []),
        ...item.sockets.filter((socket) => socket !== null),
        ...(item.jewels ?? []).flatMap((jewel) => (jewel ? [jewel.base] : [])),
        ...enchantRefs(item),
        ...vaalModIds(item).map((id) => ({ type: 'vaalMod' as const, id })),
    ];
}

/** Whether everything the item names is in the map, which a page fills by requests. */
export function areReferencesLoaded(
    item: ItemPlan,
    map: ReferenceMap,
): boolean {
    return itemReferences(item).every(({ type, id }) => map[refKey(type, id)]);
}

/** The ids of an item's catalogue mods, its jewels' too. */
export function itemModIds(item: ItemPlan): string[] {
    return [
        ...item.stats,
        ...(item.jewels ?? []).flatMap((jewel) => jewel?.stats ?? []),
    ].flatMap((stat) => (stat.modId ? [stat.modId] : []));
}

/** What the items name and the mods they roll, without those of an item that cannot be read. */
export function namedByItems(items: readonly ItemPlan[]): {
    references: { type: RefType; id: string }[];
    modIds: string[];
} {
    return {
        references: items.flatMap((item) =>
            attempt(() => itemReferences(item), []),
        ),
        modIds: items.flatMap((item) => attempt(() => itemModIds(item), [])),
    };
}

/** What one phase shows by id: its items, gems and notes, beside the build's description. */
export function namedByPhase(
    description: string,
    section: PlanSection,
): {
    references: { type: RefType; id: string }[];
    modIds: string[];
} {
    const { references, modIds } = namedByItems(phaseItems(section));

    return {
        references: [
            ...collectTokens([
                description,
                ...SECTION_KEYS.map((key) => section[key]?.notes ?? ''),
            ]),
            ...references,
            ...(section.gems?.groups ?? []).flatMap((group) => group.gems),
            ...(section.items?.bodyRunes ?? []).flatMap((rune) => rune ?? []),
        ],
        modIds,
    };
}
