import {
    allocationOutcome,
    ascendancyOutcome,
    ascendancyStartNode,
    weaponSetRemovalSet,
} from '@poe2-toolkit/tree-core';
import type {
    AllocationOutcome,
    AllocMode,
    TreeData,
    TreeGraph,
    WeaponSetAllocation,
} from '@poe2-toolkit/tree-core';
import type { AllocationPreview } from '@poe2-toolkit/tree-react';

/** Edge key matching the renderer's preview set: `min-max` of the two node ids. */
export function edgeKey(a: number, b: number): string {
    return a < b ? `${a}-${b}` : `${b}-${a}`;
}

/** Neighbours of a node across every graph a preview spans. */
function neighboursIn(graphs: TreeGraph[]): (id: number) => number[] {
    return (id) => graphs.flatMap((graph) => [...(graph.get(id) ?? [])]);
}

/**
 * A removal preview: the removed nodes and only the rails *between two removed
 * nodes* - exactly 1:1 with what disappears. The renderer also rings each removed
 * node, so a lone tip (no internal edge) still shows.
 */
function removalPreview(
    removed: Set<number>,
    neighbours: (id: number) => number[],
): AllocationPreview | null {
    if (removed.size === 0) {
        return null;
    }

    const edges = new Set<string>();

    for (const id of removed) {
        for (const neighbour of neighbours(id)) {
            if (removed.has(neighbour)) {
                edges.add(edgeKey(id, neighbour));
            }
        }
    }

    return { kind: 'remove', nodes: removed, edges };
}

/**
 * The preview of a click's outcome: the gold path it adds (anchored to the node
 * it grows from), plus whatever the same click drops or turns basic. A click that
 * adds nothing but still prunes (a stale import) previews as a removal.
 */
function outcomePreview(
    outcome: AllocationOutcome,
    neighbours: (id: number) => number[],
    isAnchor: (id: number) => boolean,
    mode: AllocMode,
): AllocationPreview | null {
    const path = outcome.add;

    if (path.length === 0) {
        return removalPreview(new Set(outcome.remove), neighbours);
    }

    const anchor = neighbours(path[0]).find(isAnchor);
    const chain = anchor !== undefined ? [anchor, ...path] : path;
    const edges = new Set<string>();

    for (let i = 0; i < chain.length - 1; i++) {
        edges.add(edgeKey(chain[i], chain[i + 1]));
    }

    return {
        kind: 'add',
        nodes: new Set(path),
        edges,
        // Tint the planned path in the paint mode's colour (basic stays gold).
        ...(mode === 0 ? {} : { weaponSet: mode }),
        ...(outcome.remove.length > 0
            ? { removes: new Set(outcome.remove) }
            : {}),
        ...(outcome.promote.length > 0
            ? { promotes: new Set(outcome.promote) }
            : {}),
    };
}

/**
 * The hover preview for a click on the main-tree `target`: what it would
 * allocate, or what it would remove. `null` when the click changes nothing.
 *
 * Both sides come from tree-core's own click rules (`allocationOutcome`,
 * `weaponSetRemovalSet`), so the preview never differs from the click. `graph`
 * should be built with the current allocation, so unlocked conditional nodes
 * are walkable for the rails drawn.
 */
export function previewFor(
    data: TreeData,
    graph: TreeGraph,
    start: number,
    current: WeaponSetAllocation,
    target: number,
    mode: AllocMode,
): AllocationPreview | null {
    const allocatedSet = new Set(current.allocated);
    const neighbours = neighboursIn([graph]);

    if (allocatedSet.has(target)) {
        return removalPreview(
            weaponSetRemovalSet(
                graph,
                start,
                allocatedSet,
                current.weaponSets,
                target,
                data,
                current.variantChoices,
            ),
            neighbours,
        );
    }

    const outcome = allocationOutcome(
        data,
        start,
        current,
        target,
        mode,
        graph,
    );

    return outcome
        ? outcomePreview(
              outcome,
              neighbours,
              (id) => id === start || allocatedSet.has(id),
              mode,
          )
        : null;
}

/**
 * The hover preview for a click on a node of the active ascendancy, from
 * tree-core's `ascendancyOutcome`: a removal also shows the main-tree nodes it
 * takes along (the Oracle's unlocked cluster, a Pathfinder path).
 */
export function ascendancyPreviewFor(
    data: TreeData,
    ascendancy: string,
    current: WeaponSetAllocation,
    target: number,
    mainStart: number,
    graph: TreeGraph,
    ascGraph: TreeGraph,
): AllocationPreview | null {
    const outcome = ascendancyOutcome(
        data,
        ascendancy,
        current,
        target,
        mainStart,
        graph,
    );

    if (!outcome) {
        return null;
    }

    const neighbours = neighboursIn([ascGraph, graph]);
    const allocatedSet = new Set(current.allocated);
    const ascStart = ascendancyStartNode(data, ascendancy);

    return outcomePreview(
        outcome,
        neighbours,
        (id) => id === ascStart || allocatedSet.has(id),
        0,
    );
}
