import type {
    GemRangeValue,
    GemScaling,
    GemScalingLevel,
    GemSkillScaling,
} from '@/lib/planReferences';

/**
 * Pure text/number helpers behind the shared tooltip system: rarity palettes,
 * the gem tooltip's level-range maths and the coloured-number line parser.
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
    | 'white'
    | 'magic'
    | 'rare'
    | 'unique'
    | 'currency'
    | 'normal'
    | 'notable'
    | 'keystone';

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

/** A low-high pair: the two ends of a value across the displayed levels. */
export type Span = [number, number];

/** The extractor's `{from, to}`, or null where the skill has no such value. */
function span(range: GemRangeValue | null | undefined): Span | null {
    return range && range.from !== null && range.to !== null
        ? [range.from, range.to]
        : null;
}

/** One level's value as a span with equal ends, or null where it has none. */
function single(value: number | null | undefined): Span | null {
    return value === null || value === undefined ? null : [value, value];
}

/** A labelled extra stat set as the tooltip lists it, with its own attack damage. */
export interface GemStatSetLines {
    label: string;
    lines: string[];
    attackDamage: Span | null;
}

/**
 * A skill's stat lines and labelled extra stat sets as the tooltip lists them: the
 * extractor's range across the gem's levels, or the lowest level's own lines for
 * a skill shown at one level (every support, and data without ranges).
 */
export function gemStatLines(scaling: GemSkillScaling | null): {
    stats: string[];
    sets: GemStatSetLines[];
} {
    const range = scaling?.range;

    if (range) {
        return {
            stats: range.stats,
            sets: (range.additionalStatSets ?? []).map((set) => ({
                label: set.label,
                lines: set.stats,
                attackDamage: span(set.attackDamage),
            })),
        };
    }

    const first = scaling?.levels[0];

    return {
        stats: first?.stats.map((stat) => stat.text) ?? [],
        sets: (first?.additionalStatSets ?? []).map((set) => ({
            label: set.label,
            lines: set.stats.map((stat) => stat.text),
            attackDamage: single(set.attackDamage),
        })),
    };
}

/** The gem levels the tooltip spans: the extractor's range, null for a skill shown at one level. */
export function gemLevelSpan(scaling: GemSkillScaling | null): Span | null {
    const range = scaling?.range;

    return range && range.from !== range.to ? [range.from, range.to] : null;
}

/**
 * The order the tooltip lists a gem's skills in: 0 is the gem's own skill, k the
 * k-th skill it grants. Without an order of its own, the gem's skill comes first.
 */
export function gemDisplayOrder(scaling: GemScaling | null): number[] {
    const granted = scaling?.grantedSkills ?? [];

    return (
        scaling?.displayOrder ?? [0, ...granted.map((_, index) => index + 1)]
    );
}

/** A min/max pair as the tooltip writes it: one number when both ends agree, "(low—high)" otherwise. */
export function rangeText(
    [low, high]: Span,
    format: (value: number) => string = String,
): string {
    return low === high ? format(low) : `(${format(low)}—${format(high)})`;
}

/**
 * A support's multiplier line as Path of Building labels it: one line when cost
 * and reservation share the multiplier, otherwise whichever the support has
 * (reservation first). Null when it changes neither.
 */
export function gemMultiplierLine(
    level: GemScalingLevel | null,
): { label: string; value: number } | null {
    const cost = level?.costMultiplier ?? null;
    const reservation = level?.reservationMultiplier ?? null;

    if (cost !== null && cost === reservation) {
        return { label: 'Cost & Reservation Multiplier:', value: cost };
    }

    if (reservation !== null) {
        return { label: 'Reservation Multiplier:', value: reservation };
    }

    return cost !== null ? { label: 'Cost Multiplier:', value: cost } : null;
}

/** One row of a skill's header block: its label and the value as the tooltip writes it. */
export interface GemEffectRow {
    label: string;
    value: string;
}

/** Two decimals, as the game writes times and chances. */
const twoDecimals = (value: number) => value.toFixed(2);

/** The range values a skill's header rows read. */
type RangedValue =
    | 'cooldown'
    | 'storedUses'
    | 'reservation'
    | 'attackSpeed'
    | 'attackTime'
    | 'attackDamage'
    | 'spellCritChance'
    | 'attackCritChance';

/**
 * A skill's own rows under the gem header, in Path of Building's order
 * (Classes/GemTooltip.lua): a support's multiplier, reservation (additional for a
 * support, flat Spirit), cost, cooldown with its stored uses, then the attack rows
 * for an attack gem or the cast time otherwise, and crit chance. Values span the
 * extractor's level range, or are the lowest level's for a skill shown at one
 * level.
 */
export function gemEffectRows(
    scaling: GemSkillScaling | null,
    { attack, support }: { attack: boolean; support: boolean },
): GemEffectRow[] {
    const range = scaling?.range;
    const first = scaling?.levels[0] ?? null;
    const value = (key: RangedValue): Span | null =>
        range ? span(range[key]) : single(first?.[key]);
    const text = (key: RangedValue, format?: (value: number) => string) => {
        const values = value(key);

        return values ? rangeText(values, format) : null;
    };

    const rows: GemEffectRow[] = [];
    const add = (label: string, row: string | null) => {
        if (row !== null) {
            rows.push({ label, value: row });
        }
    };

    const multiplier = support ? gemMultiplierLine(first) : null;

    if (multiplier) {
        add(multiplier.label, `${multiplier.value}%`);
    }

    const reservation = text('reservation');
    add(
        support ? 'Additional Reservation:' : 'Reservation:',
        reservation && `${reservation} Spirit`,
    );

    const costs = (range?.costs ?? first?.costs ?? []).map((cost) => cost.text);
    add('Cost:', costs.length > 0 ? costs.join(', ') : null);

    const cooldown = text('cooldown', twoDecimals);
    const uses = value('storedUses');
    add(
        'Cooldown Time:',
        cooldown &&
            `${cooldown} sec${uses && uses[1] > 1 ? ` (${rangeText(uses)} uses)` : ''}`,
    );

    if (attack) {
        const speed = text('attackSpeed');
        const time = text('attackTime', twoDecimals);
        const damage = text('attackDamage');
        add('Attack Speed:', speed && `${speed}% of base`);
        add('Attack Time:', time && `${time} sec`);
        add('Attack Damage:', damage && `${damage}% of base`);
    } else {
        const cast = single(first?.castTime);
        add('Cast Time:', cast && `${rangeText(cast, twoDecimals)} sec`);
    }

    const spellCrit = value('spellCritChance');
    const crit =
        spellCrit && spellCrit[1] > 0 ? spellCrit : value('attackCritChance');

    if (crit && crit[1] > 0) {
        add('Critical Hit Chance:', `${rangeText(crit, twoDecimals)}%`);
    }

    return rows;
}

/**
 * A skill's quality bonus lines at the level the tooltip shows: the skill's own
 * (its natural max level, where the range ends) when it shows a level range, the
 * level's own when it shows one level (the skill's own again in older data, which
 * has none per level). Each is the extractor's 0-20 quality range, or the lines at
 * quality 20 in older data.
 */
export function gemQualityLines(scaling: GemSkillScaling | null): string[] {
    const level = scaling?.levels[0];
    // Older data carries quality lines for the gem only, not per level.
    const shown =
        scaling?.range || !(level?.qualityRange ?? level?.qualityStats)
            ? scaling
            : level;

    return (
        shown?.qualityRange ??
        shown?.qualityStats?.map((stat) => stat.text) ??
        []
    );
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
