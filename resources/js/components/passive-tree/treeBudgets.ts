import { pointUsage, WEAPON_SETS } from '@poe2-toolkit/tree-core';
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
 * Budget usage from tree-core's PoB count (`CountAllocNodes`): a node tagged for a
 * weapon set is paid once for every set, so only the most used set costs basic
 * points and the others are free up to their own cap (PoB's
 * `EstimatePlayerProgress`).
 */
export function budgetUsage(
    data: TreeData,
    allocated: readonly number[],
    weaponSets: Record<number, WeaponSet>,
): PointUsage {
    const { main, weaponSets: sets } = pointUsage(data, {
        allocated,
        weaponSets,
    });
    const counts = Object.values(sets);

    return {
        basic:
            main -
            counts.reduce((sum, used) => sum + used, 0) +
            Math.max(...counts),
        sets,
    };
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
