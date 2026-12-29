import { useState } from 'react';
import LazyMount from '@/components/LazyMount';
import {
    JewelButton,
    jewelColor,
    JewelDetails,
} from '@/components/passive-tree/nodeTooltip';
import ReferenceTooltip from '@/components/planner/ReferenceTooltip';
import { useTreeJewels } from '@/components/planner/useTreeJewels';
import { useCoarsePointer } from '@/hooks/use-coarse-pointer';
import { socketReference } from '@/lib/treeNotables';
import { useShownAllocation } from '@/lib/useShownAllocation';
import { useTreeData } from '@/lib/useTreeData';
import type { PlanBuild } from '@/types/planner';
import type { TreeAllocation, TreeJewel } from '@/types/tree';

interface TreeJewelListProps {
    allocation: TreeAllocation;
    /** The build's class and ascendancy, whose node overrides name the sockets. */
    build?: PlanBuild;
    /** Takes the tree's jewels once the author edits one; read-only without it. */
    onChange?: (jewels: Record<number, TreeJewel>) => void;
}

/** The allocated sockets that hold a jewel; one in any other socket does nothing. */
export const filledSockets = ({
    allocated,
    jewels,
}: TreeAllocation): number[] => allocated.filter((node) => jewels[node]);

/**
 * The jewels in the allocated sockets of a passive tree, each by its icon and name with
 * the socket's tooltip and its place on the tree. Like the notables above it, it needs the
 * tree data, so it stays unmounted until it nears the viewport. A read-only tree
 * without jewels has no list.
 */
export default function TreeJewelList(props: TreeJewelListProps) {
    if (!props.onChange && filledSockets(props.allocation).length === 0) {
        return null;
    }

    return (
        <LazyMount
            fallback={
                <div className="h-12 w-24 animate-pulse rounded-[2px] bg-[var(--pl-panel-2)]" />
            }
        >
            <JewelIcons {...props} />
        </LazyMount>
    );
}

/** The list itself, mounted only once it nears the viewport. */
function JewelIcons({ allocation, build, onChange }: TreeJewelListProps) {
    const { allocated, jewels, variantChoices } = allocation;
    const { data } = useTreeData();
    const shown = useShownAllocation(data, build, allocated, variantChoices);
    const coarsePointer = useCoarsePointer();
    const { jewelEditing, jewelEditor } = useTreeJewels({
        data,
        allocated,
        jewels,
        onChange: (next) => onChange?.(next),
    });
    // Which jewels a socket takes is only known from the tree data.
    const editable = onChange !== undefined && data !== null;
    const sockets = filledSockets(allocation);

    return (
        <>
            {sockets.length === 0 ? (
                <p className="pl-text-sm text-[var(--pl-muted)]">
                    Put a jewel in an allocated jewel socket of the tree above
                    and it shows up here.
                </p>
            ) : (
                <ul className="grid gap-x-10 sm:max-lg:grid-cols-2">
                    {sockets.map((socket) => {
                        const jewel = jewels[socket];
                        const edit = () => jewelEditing.onEdit(socket);

                        return (
                            <li
                                key={socket}
                                className="border-b border-pewter-900 py-1.5"
                            >
                                <ReferenceTooltip
                                    reference={
                                        (data &&
                                            socketReference(
                                                data,
                                                socket,
                                                shown,
                                            )) ??
                                        undefined
                                    }
                                    details={(advanced) => (
                                        <>
                                            <JewelDetails
                                                jewel={jewel}
                                                advanced={advanced}
                                            />
                                            {/* A tap opens the tooltip, so editing is offered in it. */}
                                            {editable && coarsePointer && (
                                                <div className="mt-3 flex justify-center">
                                                    <JewelButton onClick={edit}>
                                                        Change jewel
                                                    </JewelButton>
                                                </div>
                                            )}
                                        </>
                                    )}
                                    disabled={jewelEditor !== null}
                                    tabStop={!editable}
                                    className="block"
                                >
                                    {editable ? (
                                        <button
                                            type="button"
                                            aria-label={`Change ${jewel.name || jewel.baseType}`}
                                            onClick={
                                                coarsePointer ? undefined : edit
                                            }
                                            className="block w-full cursor-pointer text-left outline-none hover:brightness-125 focus-visible:brightness-125"
                                        >
                                            <JewelRow jewel={jewel} />
                                        </button>
                                    ) : (
                                        <JewelRow jewel={jewel} />
                                    )}
                                </ReferenceTooltip>
                            </li>
                        );
                    })}
                </ul>
            )}
            {editable && jewelEditor}
        </>
    );
}

/** A jewel's art in a ring of its rarity's colour, and its name in the same one. */
function JewelRow({ jewel }: { jewel: TreeJewel }) {
    const [brokenIcon, setBrokenIcon] = useState<string | null>(null);
    const color = jewelColor(jewel);

    return (
        <span
            style={{ color }}
            className="flex items-center gap-3 font-display text-[18px] leading-tight"
        >
            <span
                style={{ borderColor: color }}
                className="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-full border-[3px] bg-[var(--pl-input-bg)]"
            >
                {jewel.icon && jewel.icon !== brokenIcon && (
                    <img
                        src={jewel.icon}
                        alt=""
                        className="size-[30px] object-contain"
                        onError={() => setBrokenIcon(jewel.icon ?? null)}
                    />
                )}
            </span>
            <span className="min-w-0 flex-1">
                {jewel.name || jewel.baseType}
            </span>
        </span>
    );
}
