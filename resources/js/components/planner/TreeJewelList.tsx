import { useState } from 'react';
import LazyMount from '@/components/LazyMount';
import {
    JewelButton,
    jewelColor,
    JewelDetails,
} from '@/components/passive-tree/nodeTooltip';
import ReferenceTooltip from '@/components/planner/ReferenceTooltip';
import { LABEL_CLASS } from '@/components/planner/ui/Text';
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
const filledSockets = ({ allocated, jewels }: TreeAllocation): number[] =>
    allocated.filter((node) => jewels[node]);

/**
 * The jewels in the allocated sockets of a passive tree, each as its icon with the
 * socket's tooltip and its place on the tree. Like the notables above it, it needs the
 * tree data, so it stays unmounted until it nears the viewport. A read-only tree
 * without jewels has no list.
 */
export default function TreeJewelList(props: TreeJewelListProps) {
    if (!props.onChange && filledSockets(props.allocation).length === 0) {
        return null;
    }

    return (
        <div className="mt-5">
            <p className={LABEL_CLASS}>Jewels</p>
            <LazyMount
                className="mt-2"
                fallback={
                    <div className="h-12 w-24 animate-pulse rounded-[2px] bg-[var(--pl-panel-2)]" />
                }
            >
                <JewelIcons {...props} />
            </LazyMount>
        </div>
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
                <ul className="flex flex-wrap gap-2">
                    {sockets.map((socket) => {
                        const jewel = jewels[socket];
                        const edit = () => jewelEditing.onEdit(socket);

                        return (
                            <li key={socket}>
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
                                    details={
                                        <>
                                            <JewelDetails jewel={jewel} />
                                            {/* A tap opens the tooltip, so editing is offered in it. */}
                                            {editable && coarsePointer && (
                                                <div className="mt-3 flex justify-center">
                                                    <JewelButton onClick={edit}>
                                                        Change jewel
                                                    </JewelButton>
                                                </div>
                                            )}
                                        </>
                                    }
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
                                            className="block cursor-pointer rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400"
                                        >
                                            <JewelIcon jewel={jewel} />
                                        </button>
                                    ) : (
                                        <JewelIcon jewel={jewel} />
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

/** A jewel's art in a ring of its rarity's colour; the start of its name where the art is missing. */
function JewelIcon({ jewel }: { jewel: TreeJewel }) {
    const [brokenIcon, setBrokenIcon] = useState<string | null>(null);
    const name = jewel.name || jewel.baseType;
    const color = jewelColor(jewel);

    return (
        <span
            style={{ borderColor: color }}
            className="flex size-12 items-center justify-center overflow-hidden rounded-full border-2 bg-[var(--pl-input-bg)]"
        >
            {jewel.icon && jewel.icon !== brokenIcon ? (
                <img
                    src={jewel.icon}
                    alt={name}
                    className="size-9 object-contain"
                    onError={() => setBrokenIcon(jewel.icon ?? null)}
                />
            ) : (
                <span
                    className="pl-text-2xs px-0.5 text-center leading-tight"
                    style={{ color }}
                >
                    {name.slice(0, 3)}
                </span>
            )}
        </span>
    );
}
