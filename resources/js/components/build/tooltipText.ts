/**
 * Pure text/number helpers behind the app's own tooltips: rarity palettes and the
 * coloured-number line parser.
 * Kept free of JSX so they can be unit-tested directly; the components in
 * `tooltip.tsx` render from these.
 */

/** Colour triplet tinting a card to its entity (rarity / socket / element). */
export interface TooltipAccent {
    text: string;
    edge: string;
    glow: string;
}

/** Item-rarity accent, matching the game's item-name palette. */
export function rarityTone(rarity: string): TooltipAccent {
    switch (rarity.toUpperCase()) {
        case 'MAGIC':
            // The game's own magic-item blue.
            return {
                text: '#8888ff',
                edge: '#6a74d0',
                glow: 'rgba(136,136,255,0.30)',
            };
        case 'RARE':
            // The game's own rare-item yellow.
            return {
                text: '#ffff77',
                edge: '#c2a23c',
                glow: 'rgba(255,255,119,0.30)',
            };
        case 'UNIQUE':
            // #af6025 is PoE1's burnt-orange unique; PoE2 overrides it to a
            // brighter, more saturated orange for the item name specifically.
            return {
                text: '#ef6916',
                edge: '#af6025',
                glow: 'rgba(239,105,22,0.32)',
            };
        default:
            // NORMAL (white) - bright neutral so it reads clearly, never gilded.
            return {
                text: '#f7f7f3',
                edge: '#c8c5b8',
                glow: 'rgba(245,245,238,0.36)',
            };
    }
}

/**
 * Which banner the tooltip card draws behind its header (see `tooltip.tsx`'s
 * {@link TooltipRarityFrame} doc for the full GGPK-art story).
 */
export type TooltipRarityFrame =
    'white' | 'magic' | 'rare' | 'unique' | 'currency';

/** Maps an item rarity string to its {@link TooltipRarityFrame} banner. */
export function rarityFrame(rarity: string): TooltipRarityFrame {
    switch (rarity.toUpperCase()) {
        case 'MAGIC':
            return 'magic';
        case 'RARE':
            return 'rare';
        case 'UNIQUE':
            return 'unique';
        default:
            return 'white';
    }
}

/** One coloured segment of a stat/mod line (see {@link splitNumberedText}). */
export type NumberedSegment =
    | { kind: 'text'; text: string }
    | { kind: 'number'; text: string }
    | { kind: 'range'; low: string; high: string };

/**
 * Splits a stat/mod line into colourable segments: a parenthesised range like
 * `(1—20)` or the extractor's `(-49--35)` becomes a `range` (white digits, grey
 * em dash), a lone number (with
 * an optional leading `+`) a `number` (plain white), everything else `text`
 * inheriting the caller's colour (the mod-blue). Mirrors the game's own tooltip
 * number styling exactly - pixel checked against a reference screenshot, not
 * guessed. The JSX mapping lives in `tooltip.tsx`.
 */
export function splitNumberedText(text: string): NumberedSegment[] {
    const pattern =
        /\(([+-]?\d+(?:\.\d+)?)[—-]([+-]?\d+(?:\.\d+)?)\)|([+-]?\d+(?:\.\d+)?)/g;
    const segments: NumberedSegment[] = [];
    let lastIndex = 0;
    let match: RegExpExecArray | null;

    while ((match = pattern.exec(text)) !== null) {
        if (match.index > lastIndex) {
            segments.push({
                kind: 'text',
                text: text.slice(lastIndex, match.index),
            });
        }

        if (match[1] !== undefined) {
            segments.push({ kind: 'range', low: match[1], high: match[2] });
        } else {
            segments.push({ kind: 'number', text: match[0] });
        }

        lastIndex = match.index + match[0].length;
    }

    if (lastIndex < text.length) {
        segments.push({ kind: 'text', text: text.slice(lastIndex) });
    }

    return segments;
}
