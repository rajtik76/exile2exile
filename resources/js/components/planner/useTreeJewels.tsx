import type { TreeData, TreeNode } from '@poe2-toolkit/tree-core';
import { lazy, Suspense, useState } from 'react';
import type { ReactNode } from 'react';
import type { JewelEditing } from '@/components/passive-tree/PassiveTreeView';
import type { TreeJewel } from '@/types/tree';

// The item editor is large, and a tree page needs it only once a jewel is opened.
const TreeJewelEditor = lazy(
    () => import('@/components/planner/TreeJewelEditor'),
);

/** Whether a jewel socket is a Sinister one: the extract's flag, which tree-core does not type. */
const isSinisterSocket = (node: TreeNode | undefined): boolean =>
    (node as { sinister?: boolean } | undefined)?.sinister === true;

/**
 * Editing the jewels of a passive tree: what the canvas offers on a socket
 * (`jewelEditing`) and the editor to draw beside it, null while closed. The editor reads
 * the page's references and mods, so it goes inside their providers.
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
            socket !== null ? (
                <Suspense fallback={null}>
                    <TreeJewelEditor
                        key={socket}
                        jewel={jewels[socket]}
                        others={allocated.flatMap((node) =>
                            node !== socket && jewels[node]
                                ? [jewels[node]]
                                : [],
                        )}
                        basesOnly={isSinisterSocket(data?.nodes[socket])}
                        onSave={(jewel) => setJewel(socket, jewel)}
                        onClose={() => setSocket(null)}
                    />
                </Suspense>
            ) : null,
    };
}
