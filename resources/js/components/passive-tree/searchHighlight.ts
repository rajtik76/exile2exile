import type { HighlightStyle } from '@poe2-toolkit/tree-react';

/**
 * Ember search-highlight rings with a stronger pulse than the renderer default -
 * a wider, faster, higher-contrast throb so name-search hits pop on the busy tree.
 */
export const SEARCH_HIGHLIGHT_STYLE: HighlightStyle = {
    glowColor: 0xff6a00,
    coreColor: 0xffba86,
    glowWidth: 8,
    coreWidth: 3,
    radius: 6,
    pulseMs: 200,
    glowAlpha: [0.2, 0.85],
    coreAlpha: [0.6, 1],
};
