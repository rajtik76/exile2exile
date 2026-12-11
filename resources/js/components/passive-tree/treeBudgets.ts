import { effectiveStats, WEAPON_SETS } from '@poe2-toolkit/tree-core';
import type { TreeData, WeaponSet } from '@poe2-toolkit/tree-core';

/** Per-mode main-tree usage: basic points plus each weapon set's tagged nodes. */
export interface PointUsage {
    basic: number;
    sets: Record<WeaponSet, number>;
}

/** The caps the usage is gauged against (GGPK-derived, with fallbacks). */
export interface PointLimits {
    basic: number;
    weaponSet: number;
}

/** Roman numeral each weapon set is labelled with. */
export const WEAPON_SET_LABEL: Record<WeaponSet, string> = {
    1: 'I',
    2: 'II',
    3: 'III',
};

/** A number colour as the CSS hex string the chrome paints it with. */
export const hexColor = (color: number): string =>
    `#${color.toString(16).padStart(6, '0')}`;

/**
 * Per-mode main-tree usage, as PoB's `EstimatePlayerProgress` counts it: a node
 * tagged for a weapon set is paid once for every set, so only the most used set
 * costs basic points and the others are free up to their own cap. Nodes outside
 * the main budget (ascendancy, free-to-allocate) never count here; the caller
 * says which ids those are.
 */
export function pointUsage(
    allocated: Iterable<number>,
    sets: Record<number, WeaponSet>,
    isOutsideBudget: (id: number) => boolean,
): PointUsage {
    let basic = 0;
    const used: Record<WeaponSet, number> = { 1: 0, 2: 0, 3: 0 };

    for (const id of allocated) {
        if (isOutsideBudget(id)) {
            continue;
        }

        const set = sets[id];

        if (set === undefined) {
            basic++;
        } else {
            used[set]++;
        }
    }

    return { basic: basic + Math.max(...Object.values(used)), sets: used };
}

/** PoB's ModParser pattern for a node that adds to the passive point pool. */
const GRANTED_POINTS = /^grants (\d+) passive skill points?$/i;

/**
 * Passive points the allocated nodes add to the basic budget ("Grants 1 Passive
 * Skill Point" ascendancy nodes, a Pathfinder path's 4), read off each node's
 * effective stats - a variant node's pick - as PoB sums its `ExtraPoints`.
 */
export function grantedPassivePoints(
    data: TreeData,
    allocated: Iterable<number>,
    variantChoices: Record<number, number> | undefined,
): number {
    let granted = 0;

    for (const id of allocated) {
        const node = data.nodes[id];

        for (const line of node ? effectiveStats(node, variantChoices) : []) {
            granted += Number(GRANTED_POINTS.exec(line)?.[1] ?? 0);
        }
    }

    return granted;
}

/**
 * The first budget a step would overspend (so the toast names it), comparing
 * before/after counts - a build already over a cap stays editable, only growth
 * is stopped.
 */
export function exceededCap(
    before: PointUsage,
    after: PointUsage,
    limits: PointLimits,
): { label: string; limit: number } | null {
    if (before.basic <= limits.basic && after.basic > limits.basic) {
        return { label: 'Passive point', limit: limits.basic };
    }

    for (const set of WEAPON_SETS) {
        if (
            before.sets[set] <= limits.weaponSet &&
            after.sets[set] > limits.weaponSet
        ) {
            return {
                label: `Weapon set ${WEAPON_SET_LABEL[set]}`,
                limit: limits.weaponSet,
            };
        }
    }

    return null;
}
