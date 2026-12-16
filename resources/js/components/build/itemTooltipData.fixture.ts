import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import type { TooltipData } from '@poe2-toolkit/tooltip-core';

const HEADER = { left: 'L', middle: 'M', right: 'R' };

const frame = (colour: string) => ({
    header: HEADER,
    headerDouble: HEADER,
    doubleLine: false,
    separator: 'S',
    colour,
});

/** The least tooltip data an item's tooltip draws from in a test: its frames. */
export const ITEM_TOOLTIP_DATA = {
    colours: {},
    keywords: {},
    art: { pin: { pin: 'P', close: 'C', background: 'B' } },
    anointments: {},
    images: {},
    strings: {},
    frames: {
        Normal: frame('#c8c8c8'),
        Magic: frame('#8888ff'),
        Rare: frame('#ffff77'),
        Unique: frame('#af6025'),
    },
} as unknown as TooltipData;

/** No stat descriptions (mods, augments): enough for an item without rolled values. */
export const NO_STAT_DESCRIPTIONS: readonly StatDescriptions[] = [
    { blocks: [], stats: {} },
    { blocks: [], stats: {} },
];
