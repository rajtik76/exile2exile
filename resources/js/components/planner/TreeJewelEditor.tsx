import { useEffect, useState } from 'react';
import { emptyItem } from '@/components/planner/equipment/displayItem';
import type { SlotDef } from '@/components/planner/equipment/displayItem';
import SlotEditor from '@/components/planner/equipment/SlotEditor';
import { useMods } from '@/components/planner/ModsContext';
import { useReferences } from '@/components/planner/ReferencesContext';
import { readJewelItem } from '@/lib/jewelItem';
import {
    useQualityTypes,
    useStatDescriptions,
    useTooltipData,
} from '@/lib/tooltipData';
import { jewelLimitErrors, loadingErrors, treeJewel } from '@/lib/treeJewels';
import type { ItemPlan } from '@/types/planner';
import type { TreeJewel } from '@/types/tree';

interface TreeJewelEditorProps {
    jewel: TreeJewel | undefined;
    /** The jewels in the tree's other allocated sockets, which its limits count. */
    others: TreeJewel[];
    /** Which jewels the socket takes. */
    slot: SlotDef;
    /** The socket's new jewel, or null to empty it. */
    onSave: (jewel: TreeJewel | null) => void;
    onClose: () => void;
}

/**
 * The item editor for a jewel socket of the passive tree. A jewel known by its text alone
 * (saved before this editor, or in a draft from then) is read into its item first; one the
 * server cannot read starts from an empty one and stays as it is until a new one is picked.
 */
export default function TreeJewelEditor(props: TreeJewelEditorProps) {
    const { jewel } = props;
    const { addReference } = useReferences();
    const { addMod } = useMods();
    const [item, setItem] = useState<ItemPlan | null>(jewel?.item ?? null);
    const [isReading, setIsReading] = useState(
        jewel !== undefined && !jewel.item,
    );

    useEffect(() => {
        if (!jewel || !isReading) {
            return;
        }

        let isOpen = true;

        void readJewelItem(jewel).then((read) => {
            if (!isOpen) {
                return;
            }

            Object.values(read?.references ?? {}).forEach(addReference);
            Object.values(read?.mods ?? {}).forEach(addMod);
            setItem(read?.item ?? null);
            setIsReading(false);
        });

        return () => {
            isOpen = false;
        };
        // Once, for the jewel it opened on.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // A jewel comes magic at least.
    return isReading ? null : (
        <JewelForm
            {...props}
            opened={item ?? { ...emptyItem(), rarity: 'magic' }}
        />
    );
}

/**
 * The form on the item the socket opened with. The jewel reaches the tree when it closes,
 * not with every edit: each change of the allocation rebuilds the whole scene.
 */
function JewelForm({
    others,
    slot,
    onSave,
    onClose,
    ...props
}: TreeJewelEditorProps & { opened: ItemPlan }) {
    const { map } = useReferences();
    const { map: mods } = useMods();
    const texts = {
        tooltips: useTooltipData(),
        descriptions: useStatDescriptions(),
        qualityTypes: useQualityTypes(),
    };
    const [opened] = useState(props.opened);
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
