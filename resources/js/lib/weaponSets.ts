import { useCallback, useState } from 'react';
import { firstWeaponSet } from '@/lib/skillLevels';
import { WEAPON_SET_SLOTS, WEAPON_SETS } from '@/types/planner';
import type { GemGroup, ItemPlan, WeaponSetNumber } from '@/types/planner';

/** The weapon sets of a phase and the one shown: one for the equipment and the skills, as in the game. */
export interface ShownWeaponSet {
    sets: readonly WeaponSetNumber[];
    active: WeaponSetNumber;
    select: (set: WeaponSetNumber) => void;
}

/** The sets a phase has: the third once the tree grants it, or while it still holds an item. */
export function availableWeaponSets(
    slots: Readonly<Record<string, ItemPlan>>,
    isThirdGranted: boolean,
): readonly WeaponSetNumber[] {
    return isThirdGranted ||
        WEAPON_SET_SLOTS[3].some(({ key }) => slots[key] !== undefined)
        ? WEAPON_SETS
        : [1, 2];
}

/** Until one is picked, the first set that holds a weapon is shown. */
export function useWeaponSet(
    slots: Readonly<Record<string, ItemPlan>>,
    isThirdGranted = false,
): ShownWeaponSet {
    const [selected, setSelected] = useState<WeaponSetNumber | null>(null);
    const sets = availableWeaponSets(slots, isThirdGranted);
    const select = useCallback((set: WeaponSetNumber) => setSelected(set), []);

    return {
        sets,
        active:
            selected !== null && sets.includes(selected)
                ? selected
                : firstWeaponSet(slots),
        select,
    };
}

/** The sets a skill is used with; a plan that does not say means all of them. */
export function weaponSetsOf({
    weaponSets,
}: Pick<GemGroup, 'weaponSets'>): readonly WeaponSetNumber[] {
    return weaponSets
        ? WEAPON_SETS.filter((set) => weaponSets.includes(set))
        : WEAPON_SETS;
}

/** The set a skill's row names: the shown one where the skill is used with it, else the first it is. */
export function namedWeaponSet(
    group: Pick<GemGroup, 'weaponSets'>,
    active: WeaponSetNumber,
): WeaponSetNumber {
    const sets = weaponSetsOf(group);

    return sets.includes(active) ? active : (sets[0] ?? active);
}

/** Whether the skill is a weapon's, whose set it has and which cannot be changed. */
export function isWeaponSetFixed({ source }: GemGroup): boolean {
    return (
        source !== undefined &&
        source.type !== 'tree' &&
        WEAPON_SETS.some((set) =>
            WEAPON_SET_SLOTS[set].some(({ key }) => key === source.slot),
        )
    );
}

/**
 * The group used with the set, or no longer: the same group where that would leave it none
 * of the sets the phase has.
 */
export function withWeaponSetToggled(
    group: GemGroup,
    set: WeaponSetNumber,
    available: readonly WeaponSetNumber[],
): GemGroup {
    const used = weaponSetsOf(group);
    const next = WEAPON_SETS.filter((one) =>
        one === set ? !used.includes(one) : used.includes(one),
    );

    if (!next.some((one) => available.includes(one))) {
        return group;
    }

    return {
        ...group,
        weaponSets: next.length === WEAPON_SETS.length ? undefined : next,
    };
}
