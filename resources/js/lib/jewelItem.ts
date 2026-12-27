import { xsrfToken } from '@/lib/csrf';
import type { ModMap } from '@/lib/modLines';
import type { ReferenceMap } from '@/lib/planReferences';
import { jewelItem } from '@/routes/tree';
import type { ItemPlan } from '@/types/planner';
import type { TreeJewel } from '@/types/tree';

/** A jewel read from its text, with what it names; no item where the game data does not know it. */
export interface ReadJewel {
    item: ItemPlan | null;
    references: ReferenceMap;
    mods: ModMap;
}

/** Ask the server for the item a jewel known by its text alone describes; null where it does not answer. */
export async function readJewelItem(
    jewel: TreeJewel,
): Promise<ReadJewel | null> {
    try {
        const response = await fetch(jewelItem.url(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify({ jewel }),
        });

        return response.ok ? ((await response.json()) as ReadJewel) : null;
    } catch {
        return null;
    }
}
