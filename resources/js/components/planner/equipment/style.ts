import type { CSSProperties } from 'react';

/** Modifier text colour: the game's own, as the item tooltip draws it. */
export const MOD_COLOR = '#8888ff';

/** Prefix/suffix badge colours, shared by the editor and the mod rows. */
export const MOD_TYPE_STYLE: Record<'prefix' | 'suffix', CSSProperties> = {
    prefix: { color: '#8fb3ff', backgroundColor: '#8fb3ff20' },
    suffix: { color: '#e0b070', backgroundColor: '#e0b07020' },
};

/** The small label over a part of the item editor. */
export const EDITOR_LABEL =
    'font-label text-[17px] leading-none tracking-[0.16em] text-[#f0d9b8] lowercase';

/** One modifier of the item editor. */
export const EDITOR_ROW = 'py-[5px]';

/** An {@link AddButton} of the item editor: only its words. */
export const EDITOR_ADD =
    'h-9 self-start border-transparent px-0 text-[17px] text-ember-400 hover:border-transparent hover:text-ember-300';

/** Where a slot's corner controls sit, each the same distance from the slot's edges: its clear button top right, its priority bottom right. */
export const SLOT_CORNER_TOP = 'top-1.5 right-1.5';
export const SLOT_CORNER_BOTTOM = 'bottom-1.5 right-1.5';
