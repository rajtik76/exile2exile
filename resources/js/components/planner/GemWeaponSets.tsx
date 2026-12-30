import {
    isWeaponSetFixed,
    weaponSetsOf,
    withWeaponSetToggled,
} from '@/lib/weaponSets';
import { WEAPON_SET_NUMERALS } from '@/types/planner';
import type { GemGroup, WeaponSetNumber } from '@/types/planner';

/**
 * The weapon sets a picked skill is used with, one of them at least, as the game asks. A
 * weapon's own skill only shows its set.
 */
export default function GemWeaponSets({
    group,
    available,
    onChange,
}: {
    group: GemGroup;
    /** The sets the phase has. */
    available: readonly WeaponSetNumber[];
    onChange: (group: GemGroup) => void;
}) {
    const used = weaponSetsOf(group);
    const isFixed = isWeaponSetFixed(group);

    return (
        <fieldset disabled={isFixed} className="disabled:opacity-60">
            <legend className="font-display text-[14px] leading-tight text-mist">
                Used with weapon set
            </legend>
            <div className="flex items-center gap-4 pt-1.5">
                {available.map((set) => {
                    const isUsed = used.includes(set);
                    const isLast =
                        isUsed &&
                        withWeaponSetToggled(group, set, available) === group;

                    return (
                        <label
                            key={set}
                            className="flex items-center gap-1.5 font-display text-[19px] leading-none text-bone"
                        >
                            {WEAPON_SET_NUMERALS[set]}
                            <input
                                type="checkbox"
                                aria-label={`Weapon set ${WEAPON_SET_NUMERALS[set]}`}
                                checked={isUsed}
                                disabled={isLast}
                                onChange={() =>
                                    onChange(
                                        withWeaponSetToggled(
                                            group,
                                            set,
                                            available,
                                        ),
                                    )
                                }
                                className="size-[18px] accent-ember-400"
                            />
                        </label>
                    );
                })}
            </div>
        </fieldset>
    );
}
