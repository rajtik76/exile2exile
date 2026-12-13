import { WEAPON_SETS } from '@poe2-toolkit/tree-core';
import type { PointUsage, WeaponSet } from '@poe2-toolkit/tree-core';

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
            before.weaponSets[set] <= limits.weaponSet &&
            after.weaponSets[set] > limits.weaponSet
        ) {
            return {
                label: `Weapon set ${WEAPON_SET_LABEL[set]}`,
                limit: limits.weaponSet,
            };
        }
    }

    return null;
}
