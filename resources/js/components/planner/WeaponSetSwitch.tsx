import type { PanelLayout } from '@poe2-toolkit/skillpanel-scene';
import { tooltipArtUrl, usePaperdollLayout } from '@/lib/tooltipData';
import type { ShownWeaponSet } from '@/lib/weaponSets';
import { WEAPON_SET_NUMERALS } from '@/types/planner';

/** The window's text size in its reference pixels, and the least a caption may shrink to. */
const TEXT_SIZE = 26;
const LEAST_TEXT_SIZE = 13;

/** The equipment's tabs are smaller than the bar over the skills. */
const TAB_SCALE = 1.45;

/** How far down the tabs, open at the bottom, stand on the bar's lower edge, in reference pixels. */
const TAB_DROP = 14;

/** And the label, level with the tabs' numerals. */
const LABEL_DROP = 10;

/**
 * The switch of the weapon set shown, the equipment's too: the game's own tabs of the paper
 * doll, in the bar over the skills where the game has the support gem capacity (a plan has
 * no attributes to count it from).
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
    const { data: doll } = usePaperdollLayout();
    const { titleBar, viewport, width } = layout;
    const middle = (titleBar.y + titleBar.height + viewport.y) / 2;
    const tabs = (doll?.weaponSetTabs ?? []).filter(
        (tab) => tab.sets === sets.length && tab.side === 'weapon',
    );

    if (tabs.length === 0) {
        return null;
    }

    return (
        <div
            role="group"
            aria-label="Weapon set"
            className="absolute flex -translate-x-1/2 -translate-y-1/2 items-center gap-[0.5em] leading-none whitespace-nowrap text-[var(--poe2-skillpanel-text,#b9ab8d)]"
            style={{
                left: (width / 2) * scale,
                top: middle * scale,
                fontSize: Math.max(LEAST_TEXT_SIZE, TEXT_SIZE * scale),
                // The window's own face.
                fontFamily: "'Fontin SmallCaps', 'Fontin', Georgia, serif",
            }}
        >
            <span
                aria-hidden
                style={{ transform: `translateY(${LABEL_DROP * scale}px)` }}
            >
                Weapon Set:
            </span>
            <span
                className="flex"
                style={{ transform: `translateY(${TAB_DROP * scale}px)` }}
            >
                {tabs.map((tab) => {
                    const isActive = tab.set === active;
                    const { image, image4k } = isActive
                        ? tab.active
                        : tab.inactive;

                    return (
                        <button
                            key={tab.set}
                            type="button"
                            aria-label={`Weapon set ${WEAPON_SET_NUMERALS[tab.set]}`}
                            aria-pressed={isActive}
                            onClick={() => select(tab.set)}
                            // Taller to a finger than it is drawn.
                            className="relative transition after:absolute after:inset-x-0 after:-inset-y-2 hover:brightness-125 focus-visible:outline-2 focus-visible:outline-ember-400"
                            style={{
                                width: tab.width * TAB_SCALE * scale,
                                height: tab.height * TAB_SCALE * scale,
                            }}
                        >
                            <img
                                src={tooltipArtUrl(image4k ?? image)}
                                alt=""
                                draggable={false}
                                className="size-full max-w-none"
                            />
                        </button>
                    );
                })}
            </span>
        </div>
    );
}
