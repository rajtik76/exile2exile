import { useMemo } from 'react';
import type { ReactNode } from 'react';
import { ItemCard } from '@/components/build/ItemDisplay';
import { toDisplayItem } from '@/components/planner/equipment/displayItem';
import { useMods } from '@/components/planner/ModsContext';
import { useReferences } from '@/components/planner/ReferencesContext';
import { reportCaught } from '@/lib/errorReport';
import { areReferencesLoaded } from '@/lib/planItems';
import { JEWEL_SLOT } from '@/types/planner';
import type { ItemPlan } from '@/types/planner';

/**
 * The game's tooltip of a jewel in the tree, with the marks of its modifiers. `fallback`
 * stands in while the card's data loads and where the card cannot be built.
 */
export default function JewelCard({
    item,
    advanced,
    fallback,
}: {
    item: ItemPlan;
    /** The game's advanced view (Alt held). */
    advanced: boolean;
    fallback: ReactNode;
}) {
    const { map } = useReferences();
    const { map: mods } = useMods();
    const shown = useMemo(() => {
        try {
            return areReferencesLoaded(item, map)
                ? toDisplayItem(JEWEL_SLOT, item, map, mods)
                : null;
        } catch (error) {
            reportCaught('tooltip of a jewel in the tree', error);

            return null;
        }
    }, [item, map, mods]);

    return shown ? (
        <ItemCard item={shown} advanced={advanced} fallback={fallback} />
    ) : (
        fallback
    );
}
