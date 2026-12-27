import { toDisplayItem } from '@/components/planner/equipment/displayItem';
import type { ModMap } from '@/lib/modLines';
import { itemReferences } from '@/lib/planItems';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import {
    enchantRows,
    uniqueData,
    uniqueInstance,
    uniqueRows,
} from '@/lib/uniqueItems';
import type { UniqueRow } from '@/lib/uniqueItems';
import { uniqueModTokens } from '@/lib/uniqueModLines';
import { TREE_JEWEL_SLOT } from '@/types/planner';
import type { ItemPlan } from '@/types/planner';
import type { TreeJewel } from '@/types/tree';

/** A row's line at its values, as an item shows it. */
function rowText({ line, shown }: UniqueRow): string {
    return uniqueModTokens(line)
        .map((token) =>
            token.kind === 'text'
                ? token.text
                : String(shown[token.rollIndex] ?? token.max),
        )
        .join('');
}

/** Whether everything the item names is in the map, which a page fills by requests. */
const isLoaded = (item: ItemPlan, map: ReferenceMap): boolean =>
    itemReferences(item).every(({ type, id }) => map[refKey(type, id)]);

/** Why an item cannot go in the tree yet: its data is still on the way. */
export function loadingErrors(item: ItemPlan, map: ReferenceMap): string[] {
    return isLoaded(item, map) ? [] : ["The jewel's data has not loaded yet."];
}

/** The base a jewel is on: a unique's the one its options pick (Grand Spectrum's three). */
function jewelBase(
    item: ItemPlan,
    reference: PlanReference | undefined,
): string | undefined {
    const data = item.base?.type === 'unique' ? uniqueData(reference) : null;

    return (
        (data && uniqueInstance(item, data)?.base) ??
        reference?.baseType ??
        reference?.name
    );
}

/**
 * An item made in the jewel editor as the tree holds it: what the tree shows (tree-core's
 * `JewelInfo`: the name, the base, the mod lines its radius is read from) and the item
 * itself, to edit it again. Null for an item on no base, or whose data has not loaded: it
 * would be stored without the lines and the radius that data gives.
 */
export function treeJewel(
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
): TreeJewel | null {
    if (!item.base || !isLoaded(item, map)) {
        return null;
    }

    const reference = map[refKey(item.base.type, item.base.id)];
    const display = toDisplayItem(TREE_JEWEL_SLOT, item, map, mods);
    const own =
        item.base.type === 'unique'
            ? uniqueRows(item, reference).map(rowText)
            : (reference?.implicits ?? []);

    return {
        name: item.name || (reference?.name ?? item.base.id),
        rarity: item.rarity.toUpperCase(),
        baseType: jewelBase(item, reference) ?? item.base.id,
        mods: [
            ...enchantRows(item, map).map(rowText),
            ...own,
            ...item.stats.map((stat) => stat.text),
        ].flatMap((line) => line.split('\n')),
        ...(display.icon ? { icon: display.icon } : {}),
        ...(reference?.definition?.radius
            ? { radius: reference.definition.radius }
            : {}),
        item,
    };
}

/** The base of the Historic jewels, which share one limit. Mirrors the server's JewelLimits. */
const HISTORIC_BASE = 'Timeless Jewel';

/** What a jewel of the tree counts as towards a limit; null for one that is no unique. */
function limitGroup(jewel: TreeJewel): string | null {
    if (jewel.rarity !== 'UNIQUE') {
        return null;
    }

    return jewel.baseType === HISTORIC_BASE
        ? 'Historic'
        : (jewel.item?.base?.id ?? jewel.name);
}

/** What keeps an item out of the tree beside `others`, the jewels in its other allocated sockets. */
export function jewelLimitErrors(
    item: ItemPlan,
    map: ReferenceMap,
    others: TreeJewel[],
): string[] {
    const limit =
        item.base?.type === 'unique'
            ? map[refKey('unique', item.base.id)]?.jewelLimit
            : null;

    if (!limit) {
        return [];
    }

    const count = others.filter(
        (jewel) => limitGroup(jewel) === limit.group,
    ).length;

    return count >= limit.count
        ? [
              `Limited to ${limit.count}: the tree already has ${count} ${limit.group} jewel${count === 1 ? '' : 's'}.`,
          ]
        : [];
}
