import { jewelSocketProblem } from '@poe2-toolkit/tree-core';
import type { TreeData } from '@poe2-toolkit/tree-core';
import { lazy, Suspense, useState } from 'react';
import type { ReactNode } from 'react';
import { PartBoundary } from '@/components/ErrorBoundary';
import type { JewelEditing } from '@/components/passive-tree/PassiveTreeView';
import type { SlotDef } from '@/components/planner/equipment/displayItem';
import Button from '@/components/ui/button';
import { BASIC_JEWEL_SLOT, JEWEL_SLOT, TREE_JEWEL_SLOT } from '@/types/planner';
import type { TreeJewel } from '@/types/tree';

// The item editor is large, and a tree page needs it only once a jewel is opened.
const TreeJewelEditor = lazy(
    () => import('@/components/planner/TreeJewelEditor'),
);

/** The editor's slot of a socket, by the jewels tree-core's `jewelSocketProblem` lets in it. */
function socketSlot(data: TreeData, socket: number): SlotDef {
    const takes = (rarity: string, base: string): boolean =>
        jewelSocketProblem(data, socket, { rarity, base }) === null;

    if (!takes('MAGIC', 'Metadata/Items/Jewels/JewelRadiusStr')) {
        return BASIC_JEWEL_SLOT;
    }

    return takes('UNIQUE', 'Metadata/Items/Jewels/JewelStr')
        ? TREE_JEWEL_SLOT
        : JEWEL_SLOT;
}

/**
 * Editing the jewels of a passive tree: what the canvas offers on a socket
 * (`jewelEditing`) and the editor to draw beside it, null while closed or while the tree
 * data, which says what a socket takes, is missing. The editor reads the page's references
 * and mods, so it goes inside their providers.
 */
export function useTreeJewels({
    data,
    allocated,
    jewels,
    onChange,
}: {
    data: TreeData | null;
    allocated: number[];
    jewels: Record<number, TreeJewel>;
    onChange: (jewels: Record<number, TreeJewel>) => void;
}): { jewelEditing: JewelEditing; jewelEditor: ReactNode } {
    const [socket, setSocket] = useState<number | null>(null);

    const setJewel = (node: number, jewel: TreeJewel | null): void => {
        const next = { ...jewels };

        if (jewel) {
            next[node] = jewel;
        } else {
            delete next[node];
        }

        onChange(next);
    };

    return {
        jewelEditing: {
            onEdit: setSocket,
            onRemove: (node) => setJewel(node, null),
        },
        jewelEditor:
            socket !== null && data !== null ? (
                <PartBoundary
                    part="jewel editor"
                    resetKey={socket}
                    className="fixed inset-x-4 bottom-4 z-[200] mx-auto max-w-2xl"
                    action={
                        <Button size="sm" onClick={() => setSocket(null)}>
                            Close
                        </Button>
                    }
                >
                    <Suspense fallback={null}>
                        <TreeJewelEditor
                            key={socket}
                            jewel={jewels[socket]}
                            others={allocated.flatMap((node) =>
                                node !== socket && jewels[node]
                                    ? [jewels[node]]
                                    : [],
                            )}
                            slot={socketSlot(data, socket)}
                            onSave={(jewel) => setJewel(socket, jewel)}
                            onClose={() => setSocket(null)}
                        />
                    </Suspense>
                </PartBoundary>
            ) : null,
    };
}
