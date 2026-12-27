import { useState } from 'react';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import type { SlotDef } from '@/components/planner/equipment/displayItem';
import SlotEditor from '@/components/planner/equipment/SlotEditor';
import { useMods } from '@/components/planner/ModsContext';
import { useReferences } from '@/components/planner/ReferencesContext';
import {
    useQualityTypes,
    useStatDescriptions,
    useTooltipData,
} from '@/lib/tooltipData';
import { jewelLimitErrors, loadingErrors, treeJewel } from '@/lib/treeJewels';
import type { ItemPlan } from '@/types/planner';
import type { TreeJewel } from '@/types/tree';

/**
 * The item editor for a jewel socket of the passive tree. The jewel reaches the tree when
 * the editor closes, not with every edit: each change of the allocation rebuilds the whole
 * scene. A jewel known by its text alone (imported, or saved before this editor) starts
 * from an empty one and stays as it is until a new one is picked.
 */
export default function TreeJewelEditor({
    jewel,
    others,
    slot,
    onSave,
    onClose,
}: {
    jewel: TreeJewel | undefined;
    /** The jewels in the tree's other allocated sockets, which its limits count. */
    others: TreeJewel[];
    /** Which jewels the socket takes. */
    slot: SlotDef;
    /** The socket's new jewel, or null to empty it. */
    onSave: (jewel: TreeJewel | null) => void;
    onClose: () => void;
}) {
    const { map } = useReferences();
    const { map: mods } = useMods();
    const texts = {
        tooltips: useTooltipData(),
        descriptions: useStatDescriptions(),
        qualityTypes: useQualityTypes(),
    };
    // A jewel comes magic at least.
    const [opened] = useState<ItemPlan>(
        () => jewel?.item ?? { ...emptyItem(), rarity: 'magic' },
    );
    const [item, setItem] = useState(opened);

    return (
        <SlotEditor
            slot={slot}
            item={item}
            extraErrors={[
                ...loadingErrors(item, map, texts),
                ...jewelLimitErrors(item, map, others),
            ]}
            onChange={setItem}
            onClear={() => {
                onSave(null);
                onClose();
            }}
            // The socket keeps what it held, which may be a jewel known by its text alone.
            onAbandon={onClose}
            onClose={() => {
                const made =
                    item === opened ? null : treeJewel(item, map, mods, texts);

                if (made) {
                    onSave(made);
                }

                onClose();
            }}
        />
    );
}
