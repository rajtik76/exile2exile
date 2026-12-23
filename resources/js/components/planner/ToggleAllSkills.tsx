import type { PanelLayout } from '@poe2-toolkit/skillpanel-scene';
import { useState } from 'react';
import { tooltipArtUrl } from '@/lib/tooltipData';

/**
 * The button that collapses or expands every row of the skills window at once, in the
 * rows' own art. It sits over the window, in line with the rows' buttons, midway between
 * the title bar and the first row.
 */
export default function ToggleAllSkills({
    layout,
    scale,
    collapsed,
    onToggle,
}: {
    layout: PanelLayout;
    /** The window's drawn width to its reference one. */
    scale: number;
    /** Every row is collapsed. */
    collapsed: boolean;
    onToggle: () => void;
}) {
    const [state, setState] = useState<'normal' | 'hover' | 'pressed'>(
        'normal',
    );
    const { rows, row, titleBar, viewport } = layout;
    const { toggle } = row;
    const art = collapsed ? toggle.expand : toggle.collapse;
    const label = collapsed ? 'Expand all skills' : 'Collapse all skills';
    const middle = (titleBar.y + titleBar.height + viewport.y) / 2;

    return (
        <button
            type="button"
            aria-label={label}
            title={label}
            onClick={onToggle}
            onPointerEnter={() => setState('hover')}
            onPointerLeave={() => setState('normal')}
            onPointerDown={() => setState('pressed')}
            onPointerUp={() => setState('hover')}
            className="absolute focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400"
            style={{
                left: (rows.x + toggle.x) * scale,
                top: (middle - toggle.height / 2) * scale,
                width: toggle.width * scale,
                height: toggle.height * scale,
            }}
        >
            <img
                src={tooltipArtUrl(art[state])}
                alt=""
                draggable={false}
                className="size-full max-w-none"
            />
        </button>
    );
}
