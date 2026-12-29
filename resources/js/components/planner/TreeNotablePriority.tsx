import { GripVertical } from 'lucide-react';
import { useMemo, useState } from 'react';
import { SpriteIcon } from '@/components/build/tooltip';
import LazyMount from '@/components/LazyMount';
import ReferenceTooltip from '@/components/planner/ReferenceTooltip';
import MoreButton from '@/components/planner/ui/MoreButton';
import { moveById } from '@/lib/reorder';
import { notableReference, reconcileNotablePriority } from '@/lib/treeNotables';
import { useDragReorder } from '@/lib/useDragReorder';
import { useShownAllocation } from '@/lib/useShownAllocation';
import { useTreeData } from '@/lib/useTreeData';
import { cn } from '@/lib/utils';
import type { PlanBuild } from '@/types/planner';

/** Notable art is teal, keystone art gold - matching the tree's own landmark tints. */
const NOTABLE_BORDER = '#7fd4c9';
const KEYSTONE_BORDER = '#e7a23a';

/** How many show before the rest is asked for. */
const SHOWN = 5;

interface TreeNotablePriorityProps {
    priority: number[];
    allocated: number[];
    /** Variant picks of the allocation, so a variant notable reads as its pick. */
    variantChoices?: Record<number, number>;
    editable: boolean;
    /** Persist a reordered priority (editable only). */
    onChange?: (priority: number[]) => void;
    /** The build's class and ascendancy, whose node overrides name the notables. */
    build?: PlanBuild;
}

/**
 * The passive-tree priority list, built from the tree itself: every notable/keystone the
 * author has allocated, shown by its round GGPK icon and name in take order. Priority is set by
 * dragging the rows (the author sculpts it by clicking the tree in any phase, windowed or
 * fullscreen, then orders here). Each row hovers with the same reference tooltip +
 * tree-location mini-map as an inline notable reference.
 *
 * It reads node names, kinds and icons out of the tree extract, so - like the tree canvas it sits
 * under, and for the same reason - it stays unmounted until it nears the viewport. Both
 * live inside the tree panel, far below the fold, and mounting either one starts a ~400 kB
 * download the reader may never need.
 */
export default function TreeNotablePriority(props: TreeNotablePriorityProps) {
    return (
        <LazyMount
            fallback={
                <div className="h-12 w-24 animate-pulse rounded-[2px] bg-[var(--pl-panel-2)]" />
            }
        >
            <NotablePriorityList {...props} />
        </LazyMount>
    );
}

/** The list itself, mounted only once it nears the viewport. */
function NotablePriorityList({
    priority,
    allocated,
    variantChoices,
    editable,
    onChange,
    build,
}: TreeNotablePriorityProps) {
    const [showsAll, setShowsAll] = useState(false);
    const { data, resources } = useTreeData({ resources: 'icons' });

    // Notables read as the build's class and ascendancy show them on the tree.
    const allocation = useShownAllocation(
        data,
        build,
        allocated,
        variantChoices,
    );

    // Always display the allocation reconciled against the stored order, so newly
    // allocated notables show at once and de-allocated ones drop - even for a legacy
    // plan whose stored priority is empty.
    const ordered = useMemo(
        () => (data ? reconcileNotablePriority(priority, allocated, data) : []),
        [priority, allocated, data],
    );

    const references = useMemo(
        () =>
            new Map(
                data
                    ? ordered.map((skill) => [
                          skill,
                          notableReference(data, skill, allocation, resources),
                      ])
                    : [],
            ),
        [ordered, data, allocation, resources],
    );

    const shown = showsAll ? ordered : ordered.slice(0, SHOWN);

    const drag = useDragReorder((fromKey, toKey) =>
        onChange?.(moveById(ordered, String, fromKey, toKey)),
    );

    if (!data || ordered.length === 0) {
        return (
            <p className="pl-text-sm text-[var(--pl-muted)]">
                {editable
                    ? 'Allocate notables and keystones in the tree above - they build your priority order here.'
                    : 'No notables prioritised.'}
            </p>
        );
    }

    return (
        <>
            <ol className="grid gap-x-10 sm:max-lg:grid-cols-2">
                {shown.map((skill, index) => {
                    const reference = references.get(skill) ?? undefined;
                    const name = reference?.name ?? `Node ${skill}`;
                    const isKeystone = data.nodes[skill]?.isKeystone === true;
                    const border = isKeystone
                        ? KEYSTONE_BORDER
                        : NOTABLE_BORDER;
                    const key = String(skill);

                    return (
                        <li
                            key={key}
                            {...(editable ? drag.source(key) : {})}
                            {...(editable ? drag.target(key) : {})}
                            className={cn(
                                'group/row border-b border-pewter-900 transition-colors duration-[120ms]',
                                editable &&
                                    'cursor-grab bg-linear-to-r from-transparent hover:to-[#33200f99] active:cursor-grabbing',
                                drag.isDragging(key) && 'opacity-40',
                                drag.isOver(key) &&
                                    'border-ember-400 to-[#33200f99]',
                            )}
                        >
                            <ReferenceTooltip
                                reference={reference}
                                disabled={drag.dragKey !== null}
                                className="flex items-center gap-3 py-1.5"
                            >
                                <span className="w-5 shrink-0 font-display text-[18px] text-ember-400 tabular-nums">
                                    {index + 1}
                                </span>
                                <span
                                    style={{ borderColor: border }}
                                    className="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-full border-[3px] bg-[var(--pl-input-bg)]"
                                >
                                    {reference?.sprite && (
                                        <SpriteIcon
                                            sprite={reference.sprite}
                                            size="2.25rem"
                                            className="shrink-0"
                                        />
                                    )}
                                </span>
                                <span className="min-w-0 flex-1 font-display text-[18px] leading-tight text-[#fbe6cb]">
                                    {name}
                                </span>
                                {editable && (
                                    <GripVertical
                                        aria-hidden
                                        className="size-4 shrink-0 text-mist opacity-0 transition-opacity group-hover/row:opacity-100"
                                    />
                                )}
                            </ReferenceTooltip>
                        </li>
                    );
                })}
            </ol>
            {ordered.length > SHOWN && (
                <MoreButton
                    isOpen={showsAll}
                    onToggle={() => setShowsAll((all) => !all)}
                >
                    {showsAll ? 'Show fewer' : `Show all ${ordered.length}`}
                </MoreButton>
            )}
        </>
    );
}
