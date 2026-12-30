import type { PanelLayout } from '@poe2-toolkit/skillpanel-scene';
import type { ShownWeaponSet } from '@/lib/weaponSets';
import { WEAPON_SET_NUMERALS } from '@/types/planner';

/**
 * The switch of the weapon set shown, the equipment's too, in the bar over the skills
 * where the game has the support gem capacity: a plan has no attributes to count it from.
 */
export default function WeaponSetSwitch({
    layout,
    scale,
    weaponSet: { sets, active, select },
}: {
    layout: PanelLayout;
    /** The window's drawn width to its reference one. */
    scale: number;
    weaponSet: ShownWeaponSet;
}) {
    const { titleBar, viewport, width } = layout;
    const middle = (titleBar.y + titleBar.height + viewport.y) / 2;

    return (
        <div
            role="group"
            aria-label="Weapon set"
            className="absolute flex -translate-x-1/2 -translate-y-1/2 items-center gap-[0.6em] leading-none whitespace-nowrap text-[#a8916b]"
            style={{
                left: (width / 2) * scale,
                top: middle * scale,
                fontSize: Math.max(14, 24 * scale),
                // The window's own face.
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
