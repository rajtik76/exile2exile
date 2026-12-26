import type { AllocMode, WeaponSet } from '@poe2-toolkit/tree-core';
import { DEFAULT_TREE_COLORS } from '@poe2-toolkit/tree-react';
import * as TooltipPrimitive from '@radix-ui/react-tooltip';
import {
    ChevronUp,
    CircleHelp,
    Maximize,
    Minimize,
    Minus,
    Plus,
    Search,
    SlidersHorizontal,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { COLOR } from '@/components/brand';
import { TextField } from '@/components/ui/field';
import {
    ClearGlyph,
    FIELD_ICON_BUTTON,
    FOCUS_RING,
    ICON_STROKE,
    STRIP_ICON_BUTTON,
} from './chrome';
import { hexColor, WEAPON_SET_LABEL } from './treeBudgets';

/**
 * Weapon-set accent colours, derived from the renderer's default set tints (set
 * I red, set II green, set III blue, the in-game colours) so the counters and
 * paint toggle always read as the same sets drawn on the tree. The basic tree
 * reads in the plain text colour.
 */
export const WEAPON_SET_HEX: Record<WeaponSet, string> = {
    1: hexColor(DEFAULT_TREE_COLORS.weaponSet[1]),
    2: hexColor(DEFAULT_TREE_COLORS.weaponSet[2]),
    3: hexColor(DEFAULT_TREE_COLORS.weaponSet[3]),
};

/**
 * Tint for the ascendancy budget - a violet, distinct from the plain basic
 * count and the weapon-set red/green, so the four budgets read as one family.
 */
const ASCENDANCY_HEX = '#b48ce0';

/**
 * Node search over names and stat lines, standing on a line of its own in the
 * tool strip. Typing highlights matches live on the tree; Enter frames them.
 * The match count reads out beside it. A narrow strip has room for either the
 * syntax hint or the count, so typing swaps one for the other.
 */
export function SearchBox({
    value,
    onValue,
    onSubmit,
    matchCount,
}: {
    value: string;
    onValue: (value: string) => void;
    onSubmit: () => void;
    matchCount: number;
}) {
    return (
        <div className="flex min-w-0 flex-1 items-center gap-2 @4xl:gap-4">
            <TextField
                className="min-w-0 flex-1 @4xl:max-w-[22rem]"
                icon={
                    <Search
                        size={18}
                        strokeWidth={ICON_STROKE}
                        className="shrink-0"
                        aria-hidden="true"
                    />
                }
                type="text"
                name="node-search"
                value={value}
                onChange={(event) => onValue(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        onSubmit();
                    }
                }}
                placeholder="Search name or stat…"
                aria-label="Search passive nodes by name or stat"
                spellCheck={false}
            >
                {value !== '' && (
                    <button
                        type="button"
                        onClick={() => onValue('')}
                        title="Clear search"
                        aria-label="Clear search"
                        className={FIELD_ICON_BUTTON}
                    >
                        <ClearGlyph />
                    </button>
                )}
                <span
                    className={`${value === '' ? 'contents' : 'hidden @4xl:contents'}`}
                >
                    <SearchHint />
                </span>
            </TextField>
            <span
                className={`shrink-0 font-display text-base text-paper tabular-nums ${value === '' ? 'hidden @4xl:inline' : ''}`}
            >
                {matchCount}
                <span className="hidden text-mist @5xl:inline">
                    {matchCount === 1 ? ' hit' : ' hits'}
                </span>
            </span>
        </div>
    );
}

/** Each runs as typed, and each needs the pattern half to work. */
const SEARCH_EXAMPLES: { query: string; effect: string }[] = [
    { query: 'ailment|channelling', effect: 'either word' },
    { query: 'minion.*(life|damage)', effect: 'both, in that order' },
    { query: '\\d+% increased Attack Speed', effect: 'any number' },
    { query: '^Life', effect: 'starts with' },
];

/**
 * Regex support is invisible without this. The panel keeps the lightest text
 * on a plain dark field, because a pattern has to be legible character by
 * character. Radix runs through its primitives to set those colours directly,
 * and the panel outranks the fullscreen canvas (`z-[120]`).
 */
function SearchHint() {
    const [open, setOpen] = useState(false);

    return (
        <TooltipPrimitive.Provider delayDuration={150}>
            <TooltipPrimitive.Root open={open} onOpenChange={setOpen}>
                <TooltipPrimitive.Trigger asChild>
                    <button
                        type="button"
                        // Touch never hovers, so a press toggles the panel.
                        // Radix closes on pointerdown and again on click, both
                        // against a stale `open` prop, so the toggle runs first
                        // and the click close is cancelled.
                        onPointerDown={(event) => {
                            if (event.button !== 0) {
                                return;
                            }

                            setOpen((shown) => !shown);
                        }}
                        onClick={(event) => {
                            // Keyboard activation reports no button press, and
                            // fires no pointerdown to have toggled on.
                            if (event.detail === 0) {
                                setOpen((shown) => !shown);

                                return;
                            }

                            event.preventDefault();
                        }}
                        aria-label="Search syntax"
                        className={`${FIELD_ICON_BUTTON} data-[state=delayed-open]:text-ember-400 data-[state=instant-open]:text-ember-400`}
                    >
                        <CircleHelp
                            size={15}
                            strokeWidth={ICON_STROKE}
                            aria-hidden="true"
                        />
                    </button>
                </TooltipPrimitive.Trigger>
                <TooltipPrimitive.Portal>
                    <TooltipPrimitive.Content
                        side="bottom"
                        align="end"
                        sideOffset={16}
                        collisionPadding={12}
                        className="z-[200] max-w-[min(27rem,calc(100vw-1.5rem))] rounded-[2px] border border-line-strong bg-stone-700 px-4 py-3.5 font-ui text-[13px]/[1.5] text-paper shadow-xl shadow-black/60"
                    >
                        <p>
                            Matches a node name or a stat line. Add regex
                            punctuation to search several at once.
                        </p>
                        <table className="mt-3 w-full border-collapse text-left">
                            <thead>
                                <tr className="border-b border-pewter-700 text-slate">
                                    <th className="border-r border-line-strong py-1.5 pr-3 font-medium">
                                        Example
                                    </th>
                                    <th className="py-1.5 pl-3 font-medium">
                                        Matches
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {SEARCH_EXAMPLES.map(({ query, effect }) => (
                                    <tr
                                        key={query}
                                        className="border-b border-line-strong last:border-b-0"
                                    >
                                        <td className="border-r border-line-strong py-1.5 pr-3 font-mono whitespace-nowrap">
                                            {query}
                                        </td>
                                        <td className="py-1.5 pl-3 text-bone">
                                            {effect}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        <p className="mt-3">
                            A query without regex punctuation, or one that is
                            not a valid pattern, is searched as plain text.
                        </p>
                    </TooltipPrimitive.Content>
                </TooltipPrimitive.Portal>
            </TooltipPrimitive.Root>
        </TooltipPrimitive.Provider>
    );
}

/**
 * The point budgets, doubling as the paint toggle: each segment is a budget
 * (Basic, Weapon set I/II/III) with its label in the mode tint over its
 * `used/limit`. While editing the segments are radio buttons picking the
 * paint target (the active one carries the ember underline); read-only they
 * just read out.
 * Ascendancy, which isn't a paint mode, is appended as a static count. No ring
 * gauges - the numbers carry the read-out, so the bar fits a phone.
 */
export function BudgetBar({
    mode,
    onMode,
    basic,
    basicLimit,
    weaponSets,
    ascendancy,
}: {
    mode: AllocMode;
    /** Paint-mode setter while editing; null read-only (segments aren't buttons). */
    onMode: ((mode: AllocMode) => void) | null;
    basic: number;
    basicLimit: number;
    /** Usage of each shown set + the per-set cap, or null to hide the weapon-set segments. */
    weaponSets: {
        used: Partial<Record<WeaponSet, number>>;
        limit: number;
    } | null;
    /** Ascendancy usage + cap, or null to hide it. */
    ascendancy: { used: number; limit: number } | null;
}) {
    const segments: {
        value: AllocMode;
        label: string;
        color: string;
        used: number;
        limit: number;
    }[] = [
        {
            value: 0,
            label: 'Basic',
            color: COLOR.pewter300,
            used: basic,
            limit: basicLimit,
        },
    ];

    for (const [set, used] of Object.entries(weaponSets?.used ?? {})) {
        const value = Number(set) as WeaponSet;

        segments.push({
            value,
            label: `Set ${WEAPON_SET_LABEL[value]}`,
            color: WEAPON_SET_HEX[value],
            used,
            limit: weaponSets?.limit ?? 0,
        });
    }

    const segmentLabel = (
        label: string,
        color: string,
        used: number,
        limit: number,
    ): React.JSX.Element => (
        <>
            <span
                className="font-label text-[15px] leading-[1.1] tracking-[0.06em]"
                style={{ color }}
            >
                {label}
            </span>
            <span
                className={`font-display text-[21px] leading-[1.15] tabular-nums @4xl:text-2xl ${used > limit ? 'text-blood-lit' : ''}`}
            >
                {used}/{limit}
            </span>
        </>
    );

    const segmentShape =
        'relative flex flex-col items-center px-2 pt-1 pb-2 @md:px-3 @5xl:px-5';

    return (
        <div
            className="flex items-center divide-x divide-pewter-700"
            role={onMode ? 'radiogroup' : undefined}
            aria-label="Point budgets"
        >
            {segments.map((segment) => {
                const label = segmentLabel(
                    segment.label,
                    segment.color,
                    segment.used,
                    segment.limit,
                );

                return onMode ? (
                    <button
                        key={segment.value}
                        type="button"
                        role="radio"
                        aria-checked={mode === segment.value}
                        onClick={() => onMode(segment.value)}
                        className={`${segmentShape} text-mist transition-colors duration-[120ms] after:absolute after:inset-x-3 after:bottom-0.5 after:h-0.5 after:bg-linear-to-r after:from-transparent after:via-ember-500 after:to-transparent after:opacity-0 hover:text-paper aria-checked:text-paper aria-checked:after:opacity-100 ${FOCUS_RING}`}
                    >
                        {label}
                    </button>
                ) : (
                    <span
                        key={segment.value}
                        className={`${segmentShape} text-paper`}
                    >
                        {label}
                    </span>
                );
            })}

            {ascendancy && (
                <span
                    className={`${segmentShape} text-paper`}
                    aria-label="Ascendancy points"
                >
                    {segmentLabel(
                        'Asc',
                        ASCENDANCY_HEX,
                        ascendancy.used,
                        ascendancy.limit,
                    )}
                </span>
            )}
        </div>
    );
}

/**
 * Clears every allocated node - basic, the weapon sets and the ascendancy - in
 * one click.
 */
export function ClearBuildButton({ onClear }: { onClear: () => void }) {
    return (
        <button
            type="button"
            onClick={onClear}
            title="Clear the whole build"
            aria-label="Clear the whole build"
            className={`flex h-9 shrink-0 items-center gap-2 px-2 font-display text-lg text-bone transition-colors duration-[120ms] hover:text-blood-lit ${FOCUS_RING}`}
        >
            <Trash2 size={17} strokeWidth={ICON_STROKE} aria-hidden="true" />
            <span className="hidden @5xl:inline">Clear</span>
        </button>
    );
}

/**
 * Unfolds the search and the budgets of a narrow tool strip; a wide one shows
 * them anyway and drops the toggle. Lit while a folded search still marks nodes.
 */
export function ToolsToggle({
    open,
    searching,
    onToggle,
}: {
    open: boolean;
    searching: boolean;
    onToggle: () => void;
}) {
    const Icon = open ? ChevronUp : SlidersHorizontal;

    return (
        <button
            type="button"
            onClick={onToggle}
            aria-expanded={open}
            aria-label="Tree tools"
            title={open ? 'Hide search and points' : 'Show search and points'}
            className={`flex h-9 min-w-8 shrink-0 items-center gap-2 font-display text-lg transition-colors duration-[120ms] hover:text-ember-300 @4xl:hidden ${searching && !open ? 'text-ember-300' : 'text-bone'} ${FOCUS_RING}`}
        >
            <Icon size={18} strokeWidth={ICON_STROKE} aria-hidden="true" />
            {!open && 'Tools'}
        </button>
    );
}

/** Zoom + fullscreen as one group. View-only, both modes. */
export function ZoomBar({
    onZoomIn,
    onZoomOut,
    fullscreen,
    onToggleFullscreen,
}: {
    onZoomIn: () => void;
    onZoomOut: () => void;
    fullscreen: boolean;
    onToggleFullscreen: () => void;
}) {
    return (
        <div className="flex shrink-0 items-center @4xl:gap-1.5">
            <button
                type="button"
                onClick={onZoomIn}
                title="Zoom in"
                aria-label="Zoom in"
                className={STRIP_ICON_BUTTON}
            >
                <Plus size={21} strokeWidth={ICON_STROKE} aria-hidden="true" />
            </button>
            <button
                type="button"
                onClick={onZoomOut}
                title="Zoom out"
                aria-label="Zoom out"
                className={STRIP_ICON_BUTTON}
            >
                <Minus size={21} strokeWidth={ICON_STROKE} aria-hidden="true" />
            </button>
            <button
                type="button"
                onClick={onToggleFullscreen}
                title={fullscreen ? 'Exit fullscreen (Esc)' : 'Fullscreen'}
                aria-label={fullscreen ? 'Exit fullscreen' : 'Fullscreen'}
                className={STRIP_ICON_BUTTON}
            >
                <FullscreenIcon active={fullscreen} />
            </button>
        </div>
    );
}

function FullscreenIcon({ active }: { active: boolean }) {
    const Icon = active ? Minimize : Maximize;

    return <Icon size={19} strokeWidth={ICON_STROKE} aria-hidden="true" />;
}
