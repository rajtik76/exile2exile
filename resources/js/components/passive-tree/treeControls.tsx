import type { AllocMode, WeaponSet } from '@poe2-toolkit/tree-core';
import { DEFAULT_TREE_COLORS } from '@poe2-toolkit/tree-react';
import * as TooltipPrimitive from '@radix-ui/react-tooltip';
import {
    CircleHelp,
    Maximize,
    Minimize,
    Minus,
    Plus,
    Search,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { TextField } from '@/components/ui/field';
import { cn } from '@/lib/utils';
import {
    ClearGlyph,
    FIELD_ICON_BUTTON,
    FOCUS_RING,
    ICON_STROKE,
    ROUND_BUTTON,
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
 * Node search over names and stat lines, in a dark field over the tree. Typing highlights
 * matches live on the tree and counts them; Enter frames them. The syntax hint comes with
 * the typing.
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
        <div
            className={cn(
                'group rounded-md bg-ink/90 px-3.5 pt-1 pb-1.5 transition-[width] duration-200 motion-reduce:transition-none @[36rem]/tree:focus-within:w-[340px]',
                value === ''
                    ? '@[36rem]/tree:w-[268px]'
                    : '@[36rem]/tree:w-[340px]',
            )}
        >
            <TextField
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
                    <>
                        <span className="shrink-0 font-display text-base text-paper tabular-nums">
                            {matchCount}
                            <span className="text-mist">
                                {matchCount === 1 ? ' hit' : ' hits'}
                            </span>
                        </span>
                        <button
                            type="button"
                            onClick={() => onValue('')}
                            title="Clear search"
                            aria-label="Clear search"
                            className={FIELD_ICON_BUTTON}
                        >
                            <ClearGlyph />
                        </button>
                    </>
                )}
                <span
                    className={cn(
                        value === '' && 'hidden group-focus-within:contents',
                    )}
                >
                    <SearchHint />
                </span>
            </TextField>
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
                        // The hint is there only while the field has the focus.
                        onMouseDown={(event) => event.preventDefault()}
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

/** One count of points in the dock; with a `mode` it can be the paint target. */
interface Budget {
    label: string;
    /** For a dock with little room. */
    short: string;
    color: string;
    used: number;
    limit: number;
    mode?: AllocMode;
}

/**
 * The point budgets at the sides of the class medallion, doubling as the paint toggle:
 * while editing the budgets of the tree are radio buttons picking the paint target (the
 * active one carries the ember underline); read-only they just read out. Ascendancy, which
 * isn't a paint mode, is a static count.
 */
export function BudgetBar({
    mode,
    onMode,
    basic,
    basicLimit,
    weaponSets,
    ascendancy,
    hub,
}: {
    mode: AllocMode;
    /** Paint-mode setter while editing; null read-only (budgets aren't buttons). */
    onMode: ((mode: AllocMode) => void) | null;
    basic: number;
    basicLimit: number;
    /** Usage of each shown set + the per-set cap, or null to hide the weapon sets. */
    weaponSets: {
        used: Partial<Record<WeaponSet, number>>;
        limit: number;
    } | null;
    /** Ascendancy usage + cap, or null to hide it. */
    ascendancy: { used: number; limit: number } | null;
    /** The medallion in the middle. */
    hub?: ReactNode;
}) {
    const sets = Object.entries(weaponSets?.used ?? {}).map(
        ([key, used]): Budget => {
            const set = Number(key) as WeaponSet;

            return {
                label: `Weapon set ${WEAPON_SET_LABEL[set]}`,
                short: `Set ${WEAPON_SET_LABEL[set]}`,
                color: WEAPON_SET_HEX[set],
                used,
                limit: weaponSets?.limit ?? 0,
                mode: set,
            };
        },
    );
    const left: Budget[] = [
        {
            label: 'Main',
            short: 'Main',
            color: '#fbe6cb',
            used: basic,
            limit: basicLimit,
            mode: 0,
        },
        ...sets.slice(0, 1),
    ];
    const right: Budget[] = [
        ...sets.slice(1),
        ...(ascendancy
            ? [
                  {
                      label: 'Ascendancy',
                      short: 'Asc',
                      color: ASCENDANCY_HEX,
                      ...ascendancy,
                  },
              ]
            : []),
    ];
    const draw = (budget: Budget) => (
        <BudgetCount
            key={budget.label}
            budget={budget}
            isReadOnly={onMode === null}
            isPicked={onMode !== null && budget.mode === mode}
            onPick={
                onMode && budget.mode !== undefined
                    ? () => onMode(budget.mode!)
                    : undefined
            }
        />
    );

    return (
        <div
            className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-end"
            role={onMode ? 'radiogroup' : 'group'}
            aria-label="Point budgets"
        >
            <div className="flex justify-end gap-(--tree-gap) pr-(--tree-gap)">
                {left.map(draw)}
            </div>
            {hub ?? <span className="size-(--tree-hub)" />}
            <div className="flex gap-(--tree-gap) pl-(--tree-gap)">
                {right.map(draw)}
            </div>
        </div>
    );
}

function BudgetCount({
    budget: { label, short, color, used, limit },
    isReadOnly,
    isPicked,
    onPick,
}: {
    budget: Budget;
    isReadOnly: boolean;
    isPicked: boolean;
    onPick?: () => void;
}) {
    const shape =
        'pointer-events-auto relative flex shrink-0 flex-col items-center gap-0.5 pb-2.5 font-display leading-[1.15] whitespace-nowrap tabular-nums';
    const body = (
        <>
            <span
                className="text-(length:--tree-label) transition-colors duration-[120ms]"
                style={{ color: isPicked ? 'var(--color-ember-400)' : color }}
            >
                <span className={cn(short !== label && '@[54rem]/tree:hidden')}>
                    {short}
                </span>
                {short !== label && (
                    <span className="hidden @[54rem]/tree:inline">{label}</span>
                )}
            </span>
            <span
                className={cn(
                    'text-(length:--tree-value) transition-colors duration-[120ms]',
                    used > limit
                        ? 'text-blood-lit'
                        : isPicked || isReadOnly
                          ? 'text-[#fbe6cb]'
                          : 'text-mist group-hover:text-paper',
                )}
            >
                {used}/{limit}
            </span>
        </>
    );

    return onPick ? (
        <button
            type="button"
            role="radio"
            aria-checked={isPicked}
            aria-label={`${label} ${used}/${limit}`}
            onClick={onPick}
            className={`group cursor-pointer ${shape} after:absolute after:-inset-x-1 after:bottom-0.5 after:h-0.5 after:bg-linear-to-r after:from-transparent after:via-ember-500 after:to-transparent after:opacity-0 aria-checked:after:opacity-100 ${FOCUS_RING}`}
        >
            {body}
        </button>
    ) : (
        <span className={shape} role="group" aria-label={`${label} points`}>
            {body}
        </span>
    );
}

/** The round buttons at the side of a tree: clear, zoom and fullscreen. */
export function TreeTools({
    clear,
    onZoomIn,
    onZoomOut,
    fullscreen,
    onToggleFullscreen,
}: {
    /** Gives back every point in one click; `label` says of what. */
    clear?: { label: string; onClear: () => void };
    onZoomIn: () => void;
    onZoomOut: () => void;
    fullscreen: boolean;
    onToggleFullscreen: () => void;
}) {
    const buttons = [
        clear && {
            label: clear.label,
            Icon: Trash2,
            run: clear.onClear,
            className: 'hover:border-blood-lit hover:text-blood-lit',
        },
        { label: 'Zoom in', Icon: Plus, run: onZoomIn },
        { label: 'Zoom out', Icon: Minus, run: onZoomOut },
        {
            label: fullscreen ? 'Exit fullscreen' : 'Fullscreen',
            title: fullscreen ? 'Exit fullscreen (Esc)' : undefined,
            Icon: fullscreen ? Minimize : Maximize,
            run: onToggleFullscreen,
        },
    ];

    return (
        <div className="flex flex-col gap-2.5">
            {buttons.map(
                (button) =>
                    button && (
                        <button
                            key={button.label}
                            type="button"
                            onClick={button.run}
                            title={button.title ?? button.label}
                            aria-label={button.label}
                            className={cn(ROUND_BUTTON, button.className)}
                        >
                            <button.Icon
                                size={19}
                                strokeWidth={ICON_STROKE}
                                aria-hidden="true"
                            />
                        </button>
                    ),
            )}
        </div>
    );
}
