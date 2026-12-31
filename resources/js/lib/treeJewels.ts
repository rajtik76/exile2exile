import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import { jewelInfo } from '@poe2-toolkit/tooltip-core';
import type { ItemInstanceData, TooltipData } from '@poe2-toolkit/tooltip-core';
import { itemIcon } from '@/components/planner/equipment/displayItem';
import type { QualityTypes } from '@/lib/itemTooltip';
import type { ModMap } from '@/lib/modLines';
import { equipmentData, itemInstance } from '@/lib/paperdoll';
import { areReferencesLoaded } from '@/lib/planItems';
import { refKey } from '@/lib/planReferences';
import type { ReferenceMap } from '@/lib/planReferences';
import type { ItemPlan } from '@/types/planner';
import type { TreeJewel } from '@/types/tree';

/** The files a jewel's lines are written from, null until loaded. */
export interface JewelTexts {
    tooltips: TooltipData | null;
    descriptions: readonly StatDescriptions[] | null;
    qualityTypes: QualityTypes | null;
}

/** Whether everything the item names and the texts of its lines are there. */
const isLoaded = (
    item: ItemPlan,
    map: ReferenceMap,
    { tooltips, descriptions, qualityTypes }: JewelTexts,
): boolean =>
    tooltips !== null &&
    descriptions !== null &&
    (!item.qualityType || qualityTypes !== null) &&
    areReferencesLoaded(item, map);

/** Why an item cannot go in the tree yet: its data is still on the way. */
export function loadingErrors(
    item: ItemPlan,
    map: ReferenceMap,
    texts: JewelTexts,
): string[] {
    return isLoaded(item, map, texts)
        ? []
        : ["The jewel's data has not loaded yet."];
}

/**
 * An item made in the jewel editor as the tree holds it: tooltip-core's `jewelInfo` (the
 * name, the base, the lines and the size of its circle) with the lines known only as text,
 * its art and the item itself, to edit it again. Null for an item on no base, or whose data
 * has not loaded: it would be stored without the lines and the radius that data gives.
 */
export function treeJewel(
    item: ItemPlan,
    map: ReferenceMap,
    mods: ModMap,
    texts: JewelTexts,
): TreeJewel | null {
    const { tooltips, descriptions, qualityTypes } = texts;
    const instance = itemInstance(item, map, mods, descriptions);

    if (!instance || !item.base || !tooltips || !isLoaded(item, map, texts)) {
        return null;
    }

    const data = equipmentData([item], map, mods);
    const info = jewelInfo(
        {
            ...data,
            descriptions,
            qualityTypes: qualityTypes ?? {},
        } as unknown as ItemInstanceData,
        tooltips,
        instance,
    );

    if (!info) {
        return null;
    }

    const { baseName, ...shown } = info;
    const icon = itemIcon(item, map[refKey(item.base.type, item.base.id)]);
    const texted = item.stats.filter(({ modId }) => !modId || !mods[modId]);

    return {
        ...shown,
        // A rare jewel's own name; the toolkit's item has none.
        name: item.name || shown.name,
        baseType: baseName ?? shown.base,
        mods: [
            ...shown.mods,
            ...texted.flatMap(({ text }) => text.split('\n')),
        ],
        ...(icon ? { icon } : {}),
        item,
    };
}

/** The base of the Historic jewels, which share one limit. Mirrors the server's JewelLimits. */
const HISTORIC_BASE = 'Metadata/Items/Jewels/JewelTimeless';

/** What a jewel of the tree counts as towards a limit; null for one that is no unique. */
function limitGroup(jewel: TreeJewel): string | null {
    if (jewel.rarity !== 'UNIQUE') {
        return null;
    }

    return jewel.base === HISTORIC_BASE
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
              `Limited to ${limit.count}: the tree already has ${count} ${map[refKey('unique', limit.group)]?.name ?? limit.group} jewel${count === 1 ? '' : 's'}.`,
          ]
        : [];
}
