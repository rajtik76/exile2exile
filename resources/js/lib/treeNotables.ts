import { ascendancyNodeOwner, shownNode } from '@poe2-toolkit/tree-core';
import type {
    BuildAllocation,
    TreeData,
    TreeNode,
} from '@poe2-toolkit/tree-core';
import type { RenderResources } from '@poe2-toolkit/tree-react';
import type { PlanReference, ReferenceSprite } from '@/lib/planReferences';
import { atlasSprite } from '@/lib/tree-atlases';

/**
 * A node that earns a spot in the priority list - a named notable or a keystone.
 * Plain passives, attributes and pathing nodes are skipped: only landmarks matter
 * to "take this first".
 */
function isPriorityNode(data: TreeData, skill: number): boolean {
    const node = data.nodes[skill];

    return !!node && (node.isNotable === true || node.isKeystone === true);
}

/**
 * Fold the current allocation into the stored priority order. The stored order is
 * authoritative - every id still allocated keeps its place - and any newly allocated
 * notable is appended in allocation order (tree-core keeps `allocated` in the order
 * nodes were taken, so this is "first clicked, first in the list"). De-allocated
 * notables drop out. Pure and idempotent, so it seeds legacy plans (empty priority)
 * straight from the allocation and never reorders on a no-op change.
 */
export function reconcileNotablePriority(
    priority: number[],
    allocated: number[],
    data: TreeData,
): number[] {
    const allocatedSet = new Set(allocated);
    const kept = priority.filter(
        (skill) => allocatedSet.has(skill) && isPriorityNode(data, skill),
    );
    const keptSet = new Set(kept);
    const appended = allocated.filter(
        (skill) => isPriorityNode(data, skill) && !keptSet.has(skill),
    );

    return [...kept, ...appended];
}

/** A landmark's icon from the atlas state of its kind, or of the other kind when that lacks it. */
function landmarkSprite(
    resources: RenderResources,
    node: TreeNode,
): ReferenceSprite | null {
    const states = node.isKeystone
        ? ['keystoneActive', 'notableActive']
        : ['notableActive', 'keystoneActive'];

    return (
        atlasSprite(resources, `${states[0]}:${node.icon}`) ??
        atlasSprite(resources, `${states[1]}:${node.icon}`)
    );
}

/**
 * Build the tooltip reference for an allocated notable/keystone straight from the
 * GGPK tree data, as the build's class and ascendancy show it (tree-core's
 * `shownNode`): the node tooltip-react draws, plus the name, stat lines and kind
 * the app's own fallback card shows. Feeds the shared {@link ReferenceTooltip}, so
 * a priority row hovers with the same tooltip (and tree location mini-map) as an
 * inline notable reference. The icon is cropped from the loaded tree atlases, null
 * until they are in. Null for a non-landmark id.
 */
export function notableReference(
    data: TreeData,
    skill: number,
    allocation?: BuildAllocation,
    resources: RenderResources | null = null,
): PlanReference | null {
    const node = shownNode(data, skill, allocation);
    const ascendancy = allocation?.ascendId;

    if (!node || !isPriorityNode(data, skill)) {
        return null;
    }

    // A replacing ascendancy (the Abyssal Lich) owns the notables it plays on.
    const owner =
        ascendancy &&
        node.ascendancyName === ascendancyNodeOwner(data, ascendancy)
            ? ascendancy
            : node.ascendancyName;
    const category = node.isKeystone
        ? 'Keystone'
        : owner
          ? `${owner} notable`
          : 'Notable';

    return {
        type: 'notable',
        id: node.name,
        name: node.name,
        category,
        tooltip: node.stats.length > 0 ? node.stats.join('\n') : null,
        color: null,
        sprite: resources && landmarkSprite(resources, node),
        skill,
        passive: { id: skill, tree: data, allocation },
    };
}

/**
 * The tooltip reference of a jewel socket: the node as the tree's own tooltip draws it,
 * with its place for the mini-map. Null for a node the tree data does not know.
 */
export function socketReference(
    data: TreeData,
    skill: number,
    allocation?: BuildAllocation,
): PlanReference | null {
    const node = shownNode(data, skill, allocation);

    return node
        ? {
              type: 'notable',
              id: node.name,
              name: node.name,
              skill,
              passive: { id: skill, tree: data, allocation },
              offTree: node.noRadius === true,
          }
        : null;
}
