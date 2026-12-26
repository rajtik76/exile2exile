import type { CSSProperties } from 'react';

/** Modifier text colour: the game's own, as the item tooltip draws it. */
export const MOD_COLOR = '#8888ff';

/** Prefix/suffix badge colours, shared by the editor and the mod rows. */
export const MOD_TYPE_STYLE: Record<'prefix' | 'suffix', CSSProperties> = {
    prefix: { color: '#8fb3ff', backgroundColor: '#8fb3ff20' },
    suffix: { color: '#e0b070', backgroundColor: '#e0b07020' },
};

/** A row of the item editor: no rule under it, it lights up under the pointer instead. */
export const EDITOR_ROW =
    'rounded-[2px] px-1.5 py-1 transition-colors duration-[120ms] hover:bg-stone-800/70';

/** Where a slot's corner controls sit, each the same distance from the slot's edges: its clear button top right, its priority bottom right. */
export const SLOT_CORNER_TOP = 'top-1.5 right-1.5';
export const SLOT_CORNER_BOTTOM = 'bottom-1.5 right-1.5';
