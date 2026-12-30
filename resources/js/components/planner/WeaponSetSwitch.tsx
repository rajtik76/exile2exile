import type { ShownWeaponSet } from '@/lib/weaponSets';
import { WEAPON_SET_NUMERALS } from '@/types/planner';

/** The switch of the weapon set shown, the equipment's too, over the skills window. */
export default function WeaponSetSwitch({
    weaponSet: { sets, active, select },
}: {
    weaponSet: ShownWeaponSet;
}) {
    return (
        <div
            role="group"
            aria-label="Weapon set"
            className="flex items-center gap-[0.6em] text-[20px] leading-none whitespace-nowrap text-[#a8916b]"
            // The window's own face.
            style={{
                fontFamily: "'Fontin SmallCaps', 'Fontin', Georgia, serif",
            }}
        >
            <span aria-hidden>Weapon set</span>
            {sets.map((set) => (
                <button
                    key={set}
                    type="button"
                    aria-label={`Weapon set ${WEAPON_SET_NUMERALS[set]}`}
                    aria-pressed={set === active}
                    onClick={() => select(set)}
                    className="min-w-[1.9em] border-b-2 border-transparent px-[0.4em] py-[0.35em] text-[1.15em] transition-colors hover:text-bone focus-visible:outline-2 focus-visible:outline-ember-400 aria-pressed:border-ember-400 aria-pressed:text-[#fbe6cb]"
                >
                    {WEAPON_SET_NUMERALS[set]}
                </button>
            ))}
        </div>
    );
}
