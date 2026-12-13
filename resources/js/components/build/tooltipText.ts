import type {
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

/**
 * The gem levels the tooltip shows: 1 through the gem's natural max level. Data
 * without a max level (an archived era) shows level 1 only.
 */
export function displayedLevels(
    levels: GemScalingLevel[],
    maxLevel: number | null,
): GemScalingLevel[] {
    return levels.filter((level) => level.level <= (maxLevel ?? 1));
}

/** A single min/max pair across the displayed level range, or `null` when there's nothing to show. */
export function minMax(values: (number | null)[]): [number, number] | null {
    const present = values.filter((v): v is number => v !== null);

    return present.length > 0
        ? [Math.min(...present), Math.max(...present)]
        : null;
}

/** A labelled extra stat set as the tooltip lists it, with its own attack damage range. */
export interface GemStatSetLines {
    label: string;
    lines: string[];
    attackDamage: [number, number] | null;
}

/**
 * A skill's stat lines and labelled extra stat sets as the tooltip lists them: the
 * extractor's ranged lines across the displayed levels, or the lowest level's own
 * lines for a skill shown at a single level. A set's attack damage pairs the
 * lowest and highest level's set of the same label.
 */
export function gemStatLines(
    scaling: GemSkillScaling | null,
    first: GemScalingLevel | null,
    last: GemScalingLevel | null = first,
): { stats: string[]; sets: GemStatSetLines[] } {
    const range = scaling?.range;
    const attackDamage = (label: string) =>
        minMax([
            first?.additionalStatSets?.find((set) => set.label === label)
                ?.attackDamage ?? null,
            last?.additionalStatSets?.find((set) => set.label === label)
                ?.attackDamage ?? null,
        ]);

    if (range) {
        return {
            stats: range.stats,
            sets: (range.additionalStatSets ?? []).map((set) => ({
                label: set.label,
                lines: set.stats,
                attackDamage: attackDamage(set.label),
            })),
        };
    }

    return {
        stats: first?.stats.map((stat) => stat.text) ?? [],
        sets: (first?.additionalStatSets ?? []).map((set) => ({
            label: set.label,
            lines: set.stats.map((stat) => stat.text),
            attackDamage: attackDamage(set.label),
        })),
    };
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
    [low, high]: [number, number],
    format: (value: number) => string = String,
): string {
    return low === high ? format(low) : `(${format(low)}—${format(high)})`;
}

/**
 * A gem's cost line across the displayed levels, as Path of Building writes it:
 * each resource the highest level costs in the game's own words, its amount as a
 * "(low-high)" range when it changes ("(7-73) Mana, (6-61.33) Mana per second").
 * Null when the gem costs nothing or the data has no costs.
 */
export function gemCostLine(
    first: GemScalingLevel | null,
    last: GemScalingLevel | null,
): string | null {
    const costs = last?.costs ?? [];

    if (costs.length === 0) {
        return null;
    }

    return costs
        .map((cost) => {
            const low = first?.costs?.find((c) => c.resource === cost.resource);
            const amount = String(cost.amount);

            // The game's text always leads with the amount ("{0} Mana").
            return low &&
                low.amount !== cost.amount &&
                cost.text.startsWith(amount)
                ? `(${low.amount}-${cost.amount})${cost.text.slice(amount.length)}`
                : cost.text;
        })
        .join(', ');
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

/**
 * A skill's own rows under the gem header, in Path of Building's order
 * (Classes/GemTooltip.lua): a support's multiplier, reservation (additional for a
 * support, flat Spirit), cost, cooldown, then the attack rows for an attack gem
 * or the cast time otherwise, and crit chance.
 */
export function gemEffectRows(
    first: GemScalingLevel | null,
    last: GemScalingLevel | null,
    { attack, support }: { attack: boolean; support: boolean },
): GemEffectRow[] {
    const pair = (
        pick: (level: GemScalingLevel) => number | null | undefined,
    ) =>
        first && last
            ? minMax([pick(first) ?? null, pick(last) ?? null])
            : null;
    const rows: GemEffectRow[] = [];
    const add = (label: string, value: string | null) => {
        if (value !== null) {
            rows.push({ label, value });
        }
    };
    const ranged = (
        pick: (level: GemScalingLevel) => number | null | undefined,
        format: (value: number) => string = String,
    ) => {
        const values = pair(pick);

        return values ? rangeText(values, format) : null;
    };

    const multiplier = support ? gemMultiplierLine(first) : null;

    if (multiplier) {
        add(multiplier.label, `${multiplier.value}%`);
    }

    const reservation = ranged((level) => level.reservation);
    add(
        support ? 'Additional Reservation:' : 'Reservation:',
        reservation && `${reservation} Spirit`,
    );
    add('Cost:', gemCostLine(first, last));

    const cooldown = ranged((level) => level.cooldown, twoDecimals);
    const uses = pair((level) => level.storedUses);
    add(
        'Cooldown Time:',
        cooldown &&
            `${cooldown} sec${uses && uses[1] > 1 ? ` (${rangeText(uses)} uses)` : ''}`,
    );

    if (attack) {
        const speed = ranged((level) => level.attackSpeed);
        const time = ranged((level) => level.attackTime, twoDecimals);
        const damage = ranged((level) => level.attackDamage);
        add('Attack Speed:', speed && `${speed}% of base`);
        add('Attack Time:', time && `${time} sec`);
        add('Attack Damage:', damage && `${damage}% of base`);
    } else {
        const cast = ranged((level) => level.castTime, twoDecimals);
        add('Cast Time:', cast && `${cast} sec`);
    }

    const crit = pair(
        (level) => level.spellCritChance || level.attackCritChance,
    );

    if (crit && crit[1] > 0) {
        add('Critical Hit Chance:', `${rangeText(crit, twoDecimals)}%`);
    }

    return rows;
}

/** A skill's quality bonus lines: the extractor's 0-20 quality ranges, or the lines at quality 20 in older data. */
export function gemQualityLines(scaling: GemSkillScaling | null): string[] {
    return (
        scaling?.qualityRange ??
        scaling?.qualityStats.map((stat) => stat.text) ??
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
