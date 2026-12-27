/**
 * A unique item's own mods are fixed - the game rolls them, the author only records the
 * result. A `UniqueModLine` (see `uniqueItems.ts`) is its mod's text with `(min-max)`
 * tokens as the line shows them, decimal-capable ("11.9 Life Regeneration per second") -
 * `modLines.ts`'s `RANGE` is integer-only by design (GGPK affix rolls always are), so this
 * is a sibling, not a reuse.
 */

import type { ModToken } from '@/lib/modLines';
import type { UniqueModLine } from '@/lib/planReferences';

/** Matches a `(min-max)` range token, decimal-capable, e.g. `(80-120)` or `(3.1-6)`. */
const RANGE = /\((-?\d+(?:\.\d+)?)-(-?\d+(?:\.\d+)?)\)/g;

/**
 * Split a unique mod line into text runs and value inputs for inline editing - the same
 * `ModToken` shape `modDisplayLines` builds for an authored affix, so `ModRow`'s rendering
 * can be shared. Each `(min-max)` token becomes a `value` token bound to that roll.
 */
export function uniqueModTokens(line: UniqueModLine): ModToken[] {
    const tokens: ModToken[] = [];
    const regex = new RegExp(RANGE.source, 'g');
    let last = 0;
    let match: RegExpExecArray | null;
    let rollIndex = 0;

    while ((match = regex.exec(line.template)) !== null) {
        const roll = line.rolls[rollIndex];

        // A line known only as text ("Remembrancing (100-8000) songworthy deeds") has no
        // roll to take: its range is text too.
        if (!roll) {
            break;
        }

        if (match.index > last) {
            tokens.push({
                kind: 'text',
                text: line.template.slice(last, match.index),
            });
        }

        tokens.push({
            kind: 'value',
            rollIndex: rollIndex++,
            min: roll.min,
            max: roll.max,
        });
        last = match.index + match[0].length;
    }

    if (last < line.template.length) {
        tokens.push({ kind: 'text', text: line.template.slice(last) });
    }

    return tokens;
}
