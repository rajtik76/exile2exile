import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import type { AugmentSocket } from '@poe2-toolkit/tooltip-core';
import { TooltipView } from '@poe2-toolkit/tooltip-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { useCharacterLevel } from '@/components/planner/CharacterLevelContext';
import ReferenceTooltip from '@/components/planner/ReferenceTooltip';
import { useGemTooltip } from '@/lib/gemTooltip';
import { wearerOf, withQualityType, withRawValues } from '@/lib/itemTooltip';
import type { ItemTooltipSource } from '@/lib/itemTooltip';
import type { PlanReference } from '@/lib/planReferences';
import {
    tooltipArtUrl,
    useBones,
    useModLadders,
    useQualityTypes,
    useStatDescriptions,
    useTooltipData,
} from '@/lib/tooltipData';

/**
 * The item pieces the build planner shows beside its paper doll: an item's tooltip card
 * ({@link ItemCard}), its socketed runes ({@link SocketCluster}) and the hover tooltip
 * that holds them. Callers feed the {@link Item} shape, so the visual is defined in
 * exactly one place.
 */

export interface Item {
    /** Inventory slot label (used by the paper-doll mapping). */
    slot: string;
    rarity: string;
    name: string;
    baseType: string;
    icon: string | null;
    twoHanded: boolean;
    runes: Rune[];
    /** Empty rune sockets to draw (as bare rings) after the filled ones. */
    emptySockets?: number;
    /** What tooltip-core draws the item's tooltip from (see itemTooltipSource). */
    tooltip: ItemTooltipSource;
}

export interface Rune {
    name: string;
    icon: string | null;
    /** The resolved rune reference its tooltip is drawn from; absent until it resolves. */
    reference?: PlanReference;
    /** The item's slots, for the lines of the rune that apply to it; `true` shows every line. */
    socketed: true | AugmentSocket;
}

/** Close any click-pinned tooltip when the pointer moves onto another trigger. */
export function dismissPinnedTooltip() {
    const active = document.activeElement;

    if (active instanceof HTMLElement) {
        active.blur();
    }
}

/**
 * How far a sideways tooltip, centred on its trigger, moves down to clear a bar stuck
 * to the top of the page (a `data-sticky-top` element above the trigger, which paints
 * over it) and up to stay inside the viewport. Measured whenever the panel shows or
 * changes size: it is `display: none` until hovered.
 */
function useStickyClearance(
    ref: React.RefObject<HTMLDivElement | null>,
    enabled: boolean,
): number {
    const [nudge, setNudge] = useState(0);

    useEffect(() => {
        const panel = ref.current;

        if (!enabled || !panel || typeof ResizeObserver === 'undefined') {
            setNudge(0);

            return;
        }

        const fit = () => {
            const rect = panel.getBoundingClientRect();
            const trigger = panel.parentElement?.getBoundingClientRect();

            if (rect.height === 0 || !trigger) {
                return;
            }

            const bars = [
                ...document.querySelectorAll<HTMLElement>('[data-sticky-top]'),
            ]
                .map((bar) => bar.getBoundingClientRect())
                .filter((bar) => bar.top <= trigger.top);
            const safeTop = Math.max(0, ...bars.map((bar) => bar.bottom));

            setNudge((current) => {
                const top = rect.top - current;
                const down = Math.max(0, safeTop - top);
                const up = Math.max(
                    0,
                    Math.min(
                        rect.bottom - current + down - window.innerHeight,
                        top + down - safeTop,
                    ),
                );

                return down - up;
            });
        };

        const observer = new ResizeObserver(fit);
        observer.observe(panel);

        return () => observer.disconnect();
    }, [ref, enabled]);

    return nudge;
}

/** Positioned, hover/focus-revealed tooltip anchored to its trigger. */
export function HoverTooltip({
    show,
    held = false,
    children,
}: {
    show: string;
    /** Held open (Alt or its pin): shown and taking the pointer whatever the hover. */
    held?: boolean;
    children: React.ReactNode;
}) {
    const ref = useRef<HTMLDivElement>(null);
    const [autoSide, setAutoSide] = useState<
        'right' | 'left' | 'top' | 'bottom'
    >('right');

    useEffect(() => {
        const trigger = ref.current?.parentElement;

        if (!trigger) {
            return;
        }

        const place = () => {
            const rect = trigger.getBoundingClientRect();
            // The panel is hidden (display:none) until hover, so its real
            // fit-content width can't be measured up front - use its widest
            // possible width (the same ceiling the className below caps it at)
            // as a conservative estimate, so this never picks a side only for
            // the panel to then overflow the viewport.
            const tipWidth = Math.min(512, window.innerWidth * 0.88);
            const fitsRight = rect.right + 8 + tipWidth <= window.innerWidth;
            const fitsLeft = rect.left - 8 - tipWidth >= 0;

            if (fitsRight || fitsLeft) {
                setAutoSide(fitsRight ? 'right' : 'left');

                return;
            }

            // Neither side has room - a centre paper-doll slot (helmet, body
            // armour, belt, the middle charm) on a narrow screen, where the
            // panel is wider than the space to either flank. Drop to above/
            // below instead, whichever has more room; flipping sides alone
            // could never fit these, the trigger has no side clearance at all.
            setAutoSide(
                window.innerHeight - rect.bottom >= rect.top ? 'bottom' : 'top',
            );
        };

        place();
        window.addEventListener('resize', place);

        return () => window.removeEventListener('resize', place);
    }, []);

    const side = autoSide;
    const sideways = side === 'left' || side === 'right';
    const nudge = useStickyClearance(ref, sideways);
    const pos =
        side === 'right'
            ? 'top-1/2 left-full ml-2 -translate-y-1/2'
            : side === 'left'
              ? 'top-1/2 right-full mr-2 -translate-y-1/2'
              : side === 'bottom'
                ? 'top-full left-1/2 mt-2 -translate-x-1/2'
                : 'bottom-full left-1/2 mb-2 -translate-x-1/2';

    return (
        <div
            ref={ref}
            // Pointer-transparent while merely hovered: the panel is wide enough to
            // overlap neighbouring paper-doll slots, and without this the mouse can
            // wander onto the floating panel itself and keep it (and the trigger's
            // group-hover) open indefinitely, even over another item's tile. Once
            // pinned open (a click focuses the trigger - group-focus-within, either
            // the default group or the rune-scoped `group/rune`), it regains normal
            // pointer events so its text can be selected/copied.
            // The 26rem floor keeps the desktop layout roomy, but on a narrow
            // screen it alone would overflow every side (and top/bottom centred)
            // placement alike - drop it below the `sm` breakpoint so only the
            // 88vw ceiling governs there.
            className={`${held ? 'pointer-events-auto block' : `pointer-events-none hidden ${show}`} absolute z-[65] w-max max-w-[min(32rem,88vw)] min-w-[26rem] select-text group-focus-within:pointer-events-auto group-focus-within/rune:pointer-events-auto max-sm:min-w-0 ${pos}`}
            style={nudge !== 0 ? { marginTop: nudge } : undefined}
        >
            {children}
        </div>
    );
}

/**
 * GGPK socket textures: the empty ring, and the game's own filled overlays (blue rune
 * star / red soul-core orb). A filled socket is the ring with its overlay on top.
 * Decoded from the GGPK by build-data.mjs.
 */
const EMPTY_SOCKET_IMAGE = '/icons/poe2/ui/socket-empty.png';
const RUNE_SOCKET_IMAGE = '/icons/poe2/ui/rune-socket.png';
const SOUL_CORE_SOCKET_IMAGE = '/icons/poe2/ui/soul-core-socket.png';

/** Whether a socketed item is a soul core (red orb) rather than a rune (blue star). */
function isSoulCore(name: string): boolean {
    return /soul\s*core/i.test(name);
}

/**
 * The socket visual, filling its container: the bare GGPK ring always drawn, with
 * the game's rune star / soul-core orb layered on top when `name` is a filled
 * socket. `null`/omitted `name` renders the empty ring. Both the paper-doll badges
 * and the planner's socket editor share this so every socket looks identical.
 */
export function SocketIcon({ name }: { name?: string | null }) {
    return (
        <span className="relative block aspect-square w-full">
            <img
                src={EMPTY_SOCKET_IMAGE}
                alt=""
                aria-hidden
                loading="lazy"
                className={SOCKET_ART_FILL}
            />
            {name != null && (
                <img
                    src={
                        isSoulCore(name)
                            ? SOUL_CORE_SOCKET_IMAGE
                            : RUNE_SOCKET_IMAGE
                    }
                    alt=""
                    aria-hidden
                    loading="lazy"
                    className={SOCKET_ART_FILL}
                />
            )}
        </span>
    );
}

/**
 * The GGPK socket textures draw their ring in the top-left 60x60 (px 1-60) of a
 * 72x72 canvas, so each is scaled to 72/60 of the box and shifted by the 1px
 * margin - the ring then fills the box and sits on its centre.
 */
const SOCKET_ART_FILL =
    'pointer-events-none absolute top-[-1.667%] left-[-1.667%] size-[120%] max-w-none object-contain';

/** An empty rune socket - the bare GGPK socket ring, no contents. Fills its cell. */
export function EmptySocketBadge() {
    return (
        <span className="pointer-events-none block aspect-square w-full">
            <SocketIcon />
        </span>
    );
}

/** A socketed rune, shown as a round socket centred on the item, with its tooltip. */
export function RuneBadge({
    rune,
    onActiveChange,
}: {
    rune: Rune;
    onActiveChange: (active: boolean) => void;
}) {
    return (
        <div
            className="pointer-events-auto relative aspect-square w-full"
            aria-label={rune.name}
            onMouseEnter={() => onActiveChange(true)}
            onMouseLeave={() => onActiveChange(false)}
            onFocus={() => onActiveChange(true)}
            onBlur={() => onActiveChange(false)}
        >
            <ReferenceTooltip
                reference={rune.reference}
                socketed={rune.socketed}
                className="block h-full w-full"
            >
                {/* Empty socket ring, with the game's rune star / soul-core orb over it. */}
                <SocketIcon name={rune.name} />
            </ReferenceTooltip>
        </div>
    );
}

/**
 * An item's sockets, overlaid and centred on its art: filled runes first, then
 * empty rings. A two-column grid so a third socket drops to the first column of a
 * second row (`[1][2]` / `[3]`) rather than straddling the centre; one socket takes
 * a single centred column. Shared by the paper-doll and the planner preview so every
 * item shows sockets identically.
 */
export function SocketCluster({
    runes,
    emptySockets = 0,
    onRuneActiveChange,
    padClassName = 'p-[6%]',
}: {
    runes: Rune[];
    emptySockets?: number;
    onRuneActiveChange: (active: boolean) => void;
    /** Tailwind padding for the overlay box; tune per host tile size. */
    padClassName?: string;
}) {
    const count = runes.length + emptySockets;

    if (count === 0) {
        return null;
    }

    const twoColumn = count >= 2;

    return (
        <div
            className={`pointer-events-none absolute inset-0 flex items-center justify-center ${padClassName}`}
        >
            <div
                className="grid gap-[8%]"
                style={{
                    gridTemplateColumns: `repeat(${twoColumn ? 2 : 1}, minmax(0, 1fr))`,
                    width: twoColumn ? '84%' : '42%',
                }}
            >
                {runes.map((rune, i) => (
                    <RuneBadge
                        key={`r${i}`}
                        rune={rune}
                        onActiveChange={onRuneActiveChange}
                    />
                ))}
                {Array.from({ length: emptySockets }, (_, i) => (
                    <EmptySocketBadge key={`e${i}`} />
                ))}
            </div>
        </div>
    );
}

/**
 * The item tooltip's card, drawn by tooltip-core: shared by the hover tooltip on a
 * paper-doll tile, the cursor tooltip on the priority strip and a unique's inline
 * reference, so all read identically. Its data loads the first time a card shows.
 */
export function ItemCard({
    item,
    pin,
    advanced = false,
    fallback,
}: {
    item: Item;
    /** The game's advanced view (Alt held): each mod apart, with its range and tier. */
    advanced?: boolean;
    /** The game's pin button (`useTooltipPin()`'s `pinned` and `toggle`); none without it. */
    pin?: { pinned: boolean; onToggle: () => void };
    /** Shown while there is no tooltip to draw, in place of the item's name alone. */
    fallback?: ReactNode;
}) {
    const characterLevel = useCharacterLevel();
    const tooltipData = useTooltipData();
    const descriptions = useStatDescriptions();
    const qualityTypes = useQualityTypes(item.tooltip.qualityKey !== undefined);
    const gemTooltip = useGemTooltip(tooltipData);
    // The ladders and the bones load the first time the advanced view shows; until then no tiers.
    const modLadders = useModLadders(advanced);
    const bones = useBones(advanced);
    const tooltip = useMemo(() => {
        if (!tooltipData || !descriptions) {
            return null;
        }

        try {
            return buildTooltip(
                {
                    kind: 'item',
                    ...withRawValues(
                        withQualityType(item.tooltip, qualityTypes),
                        descriptions,
                    ),
                    descriptions,
                    ...wearerOf(item.tooltip, characterLevel),
                    advanced,
                    modLadders: modLadders ?? undefined,
                    bones: bones ?? undefined,
                },
                tooltipData,
            );
        } catch (error) {
            console.error(error);

            return null;
        }
    }, [
        item.tooltip,
        characterLevel,
        tooltipData,
        descriptions,
        qualityTypes,
        advanced,
        modLadders,
        bones,
    ]);

    if (tooltip && tooltipData) {
        return (
            <TooltipView
                tooltip={tooltip}
                data={tooltipData}
                artUrl={tooltipArtUrl}
                className="game-tooltip"
                pin={pin}
                gemTooltip={gemTooltip}
            />
        );
    }

    if (fallback !== undefined) {
        return fallback;
    }

    return (
        <div
            className="bg-black/75 px-4 py-3 text-center font-label text-paper shadow-2xl"
            aria-busy={!tooltipData || !descriptions}
        >
            {item.tooltip.title ?? item.name}
            {(!tooltipData || !descriptions) && (
                <span className="mx-auto mt-2 block h-2 w-3/4 animate-pulse rounded-sm bg-white/10" />
            )}
        </div>
    );
}
