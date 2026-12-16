import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import type { AugmentSocket } from '@poe2-toolkit/tooltip-core';
import { TooltipView, useTooltipPin } from '@poe2-toolkit/tooltip-react';
import {
    createContext,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import { rarityTone } from '@/components/build/tooltip';
import ReferenceTooltip from '@/components/planner/ReferenceTooltip';
import { useCoarsePointer } from '@/hooks/use-coarse-pointer';
import type { ItemTooltipSource } from '@/lib/itemTooltip';
import { withModTiers } from '@/lib/itemTooltip';
import type { PlanReference } from '@/lib/planReferences';
import {
    tooltipArtUrl,
    useModTiers,
    useStatDescriptions,
    useTooltipData,
} from '@/lib/tooltipData';

/**
 * The equipment display used by the build planner. A {@link SlotTile} draws an item's
 * art, overlays its socketed runes and reveals the full {@link ItemTooltip} on hover;
 * passing `onEdit` makes the tile interactive for editing. Callers feed the
 * {@link Item} shape, so the visual is defined in exactly one place.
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

export type TooltipAlign = 'left' | 'center' | 'right';

/** Close any click-pinned tooltip when the pointer moves onto another trigger. */
export function dismissPinnedTooltip() {
    const active = document.activeElement;

    if (active instanceof HTMLElement) {
        active.blur();
    }
}

/**
 * Forces every item/rune tooltip beneath it to open on a fixed side; null lets each
 * tooltip auto-flip by viewport fit.
 */
export const TooltipSideContext = createContext<'left' | 'right' | null>(null);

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
    const forcedSide = useContext(TooltipSideContext);
    const ref = useRef<HTMLDivElement>(null);
    const [autoSide, setAutoSide] = useState<
        'right' | 'left' | 'top' | 'bottom'
    >('right');

    useEffect(() => {
        if (forcedSide) {
            return;
        }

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
    }, [forcedSide]);

    const side = forcedSide ?? autoSide;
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

/** Curled quatrefoil filigree, four-fold symmetric: the mark of an empty charm slot. */
function Filigree() {
    const curl = 'M20 9 C 12 9 10 16 15.5 18 C 19 19.2 18 13.5 15.5 13.5';
    const arc = 'M20 11.5 C 16.5 14.5 16.5 17 20 18.5';

    return (
        <svg
            viewBox="0 0 40 40"
            className="h-full w-full"
            preserveAspectRatio="xMidYMid meet"
            aria-hidden
        >
            <g
                fill="none"
                stroke="#364454"
                strokeWidth="1.4"
                strokeLinecap="round"
            >
                <circle cx="20" cy="20" r="3" />
                {[0, 90, 180, 270].map((deg) => (
                    <path
                        key={`c${deg}`}
                        d={curl}
                        transform={`rotate(${deg} 20 20)`}
                    />
                ))}
                {[45, 135, 225, 315].map((deg) => (
                    <path
                        key={`a${deg}`}
                        d={arc}
                        transform={`rotate(${deg} 20 20)`}
                        opacity="0.65"
                    />
                ))}
            </g>
        </svg>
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
}: {
    item: Item;
    /** The game's advanced view (Alt held): each mod apart, with its range and tier. */
    advanced?: boolean;
    /** The game's pin button (`useTooltipPin()`'s `pinned` and `toggle`); none without it. */
    pin?: { pinned: boolean; onToggle: () => void };
}) {
    const tooltipData = useTooltipData();
    const descriptions = useStatDescriptions();
    // The tiers load the first time the advanced view shows; until then it shows none.
    const tiers = useModTiers(advanced);
    const mods = useMemo(
        () =>
            advanced && tiers
                ? withModTiers(item.tooltip.mods, tiers)
                : item.tooltip.mods,
        [advanced, tiers, item.tooltip.mods],
    );
    const tooltip = useMemo(() => {
        if (!tooltipData || !descriptions) {
            return null;
        }

        try {
            return buildTooltip(
                {
                    kind: 'item',
                    ...item.tooltip,
                    mods,
                    descriptions,
                    advanced,
                },
                tooltipData,
            );
        } catch (error) {
            console.error(error);

            return null;
        }
    }, [item.tooltip, mods, tooltipData, descriptions, advanced]);

    if (tooltip && tooltipData) {
        return (
            <TooltipView
                tooltip={tooltip}
                data={tooltipData}
                artUrl={tooltipArtUrl}
                className="game-tooltip"
                pin={pin}
            />
        );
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

export function ItemTooltip({
    item,
    held = false,
    advanced = false,
    pin,
}: {
    item: Item;
    held?: boolean;
    advanced?: boolean;
    pin?: { pinned: boolean; onToggle: () => void };
}) {
    return (
        <HoverTooltip
            held={held}
            show="group-focus-within:block group-hover:block group-has-[[data-priority]:hover]:hidden! group-has-[[data-priority]:focus]:hidden!"
        >
            <ItemCard item={item} pin={pin} advanced={advanced} />
        </HoverTooltip>
    );
}

/**
 * A single paper-doll cell: the item's art in a rarity-toned frame, its socketed
 * runes overlaid, and the item tooltip on hover. Read-only by default; pass `onEdit`
 * (planner) to make the cell open its editor on click and show a clear button.
 */
export function SlotTile({
    slot,
    item,
    ghostItem = null,
    align = 'center',
    strip = false,
    flask = false,
    trinket = false,
    trinketSize = '2.6rem',
    highlighted = false,
    style,
    onEdit,
    onClear,
    overlay,
}: {
    slot: string;
    item: Item | null;
    ghostItem?: Item | null;
    align?: TooltipAlign;
    strip?: boolean;
    flask?: boolean;
    trinket?: boolean;
    /** Trinket tile edge length; the planner's larger paper-doll overrides the default. */
    trinketSize?: string;
    /** Ring the item's actual frame (not the wider grid cell) - used for the priority
     *  strip's cross-highlight, so a narrow flask lights up at its own width. */
    highlighted?: boolean;
    style?: React.CSSProperties;
    onEdit?: () => void;
    onClear?: () => void;
    /**
     * Corner controls drawn over the tile (planner priority square / picker). A `[data-priority]`
     * element inside it hides the item tooltip on hover via CSS `:has` (see {@link ItemTooltip}),
     * so its own hint shows instead of the big item card - with no mount-timing flash.
     */
    overlay?: React.ReactNode;
}) {
    const [artFailed, setArtFailed] = useState(false);
    // Hovering a rune suppresses the item tooltip, so they never overlap.
    const [runeActive, setRuneActive] = useState(false);
    // The tooltip (and the data it loads) mounts on the tile's first hover or focus.
    const [tooltipWanted, setTooltipWanted] = useState(false);
    // Alt holds the open tooltip still and lets the pointer onto it, its pin keeps it
    // open (tooltip-react's hook, as on the passive tree). Every tile's hook sees Alt,
    // so only the tile hovered the moment the hold starts is held.
    const pin = useTooltipPin();
    const coarsePointer = useCoarsePointer();
    const [hovering, setHovering] = useState(false);
    const [held, setHeld] = useState(false);
    const [wasHeld, setWasHeld] = useState(pin.held);

    if (pin.held !== wasHeld) {
        setWasHeld(pin.held);
        setHeld(pin.held && (hovering || held) && !coarsePointer);
    }

    const tone = item ? rarityTone(item.rarity) : null;
    const showArt = item?.icon && !artFailed;
    // Trinkets get their size inline (runtime value), so Tailwind never purges it.
    const trinketStyle: React.CSSProperties | undefined = trinket
        ? { width: trinketSize, height: trinketSize }
        : undefined;
    const sizeClass = strip ? 'size-[3.25rem]' : trinket ? '' : 'h-full w-full';
    const flaskJustify =
        align === 'left'
            ? 'justify-start'
            : align === 'right'
              ? 'justify-end'
              : 'justify-center';

    // A right-side slot opens its tooltip to the left (and vice versa), so it never
    // runs off the doll's edge. An ancestor that forces a side (a whole column) still
    // wins over the per-slot align.
    const ancestorSide = useContext(TooltipSideContext);
    const alignedSide: 'left' | 'right' | null =
        align === 'right' ? 'left' : align === 'left' ? 'right' : null;
    const tooltipSide = ancestorSide ?? alignedSide;

    return (
        <TooltipSideContext.Provider value={tooltipSide}>
            <div
                className={`group relative ${sizeClass} ${flask ? `flex ${flaskJustify}` : ''} ${onEdit ? 'cursor-pointer' : ''}`}
                style={{ ...trinketStyle, ...style }}
                tabIndex={item ? 0 : -1}
                onMouseEnter={() => {
                    dismissPinnedTooltip();
                    setTooltipWanted(true);
                    setHovering(true);
                }}
                onMouseLeave={() => setHovering(false)}
                onFocus={() => setTooltipWanted(true)}
                onClick={onEdit}
            >
                {/* The frame column: sized to the art (narrow for flasks), so the tooltip,
                clear button and priority overlay all anchor to the item, not the wider
                grid cell a left/right-justified flask leaves around it. */}
                <div
                    className={`relative flex h-full items-center justify-center rounded-[2px] ${flask ? 'w-[45%] min-w-[1.6rem]' : 'w-full'} ${highlighted ? 'outline-2 outline-offset-2 outline-ember-400' : ''}`}
                >
                    <div
                        className={`flex h-full w-full items-center justify-center overflow-hidden rounded-[2px] border border-line bg-void transition-colors duration-[120ms] ${onEdit && !item ? 'group-hover:border-pewter-500' : ''}`}
                        // A filled tile carries the rarity's own colour: its border and
                        // a glow fading into the dark field (as the game's inventory
                        // does), so the art stays readable. An empty one is a plain
                        // dark field.
                        style={
                            tone
                                ? {
                                      borderColor: tone.edge,
                                      background: `radial-gradient(85% 85% at 50% 18%, ${tone.glow} 0%, transparent 70%), var(--color-void)`,
                                      boxShadow: `inset 0 0 26px -12px ${tone.glow}`,
                                  }
                                : undefined
                        }
                    >
                        {item ? (
                            showArt ? (
                                <img
                                    src={item.icon as string}
                                    alt={item.name || item.baseType}
                                    loading="lazy"
                                    onError={() => setArtFailed(true)}
                                    className="h-full w-full object-contain p-1"
                                />
                            ) : (
                                <span
                                    className="line-clamp-3 px-1 text-center text-[9px] leading-tight font-medium"
                                    style={{ color: tone?.text }}
                                >
                                    {item.name || item.baseType}
                                </span>
                            )
                        ) : ghostItem?.icon ? (
                            <img
                                src={ghostItem.icon}
                                alt=""
                                aria-hidden
                                loading="lazy"
                                className="h-full w-full object-contain p-1 opacity-50"
                            />
                        ) : trinket ? (
                            <Filigree />
                        ) : (
                            <span className="flex flex-col items-center gap-1">
                                {onEdit && (
                                    <svg
                                        aria-hidden
                                        viewBox="0 0 16 16"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="1.6"
                                        strokeLinecap="round"
                                        className="size-3 text-mist transition-colors group-hover:text-paper"
                                    >
                                        <path d="M8 3.5 V12.5 M3.5 8 H12.5" />
                                    </svg>
                                )}
                                <span
                                    className={`px-1 text-center font-label text-[11px] leading-tight tracking-[0.05em] text-mist transition-colors ${onEdit ? 'group-hover:text-paper' : 'opacity-60'}`}
                                >
                                    {slot}
                                </span>
                            </span>
                        )}
                    </div>

                    {item && (
                        <SocketCluster
                            runes={item.runes}
                            emptySockets={item.emptySockets ?? 0}
                            onRuneActiveChange={setRuneActive}
                        />
                    )}

                    {item && tooltipWanted && (!runeActive || held) && (
                        <ItemTooltip
                            item={item}
                            held={held}
                            // Alt shows the game's advanced view of the held tooltip.
                            advanced={held && pin.frozen}
                            pin={
                                coarsePointer
                                    ? undefined
                                    : {
                                          pinned: pin.pinned,
                                          onToggle: () => {
                                              // Its cross closes it: the click
                                              // focused the tile, which would keep
                                              // it open.
                                              if (pin.pinned) {
                                                  dismissPinnedTooltip();
                                              }

                                              pin.toggle();
                                          },
                                      }
                            }
                        />
                    )}

                    {onClear && item && (
                        <button
                            type="button"
                            title="Clear slot"
                            onClick={(event) => {
                                event.stopPropagation();
                                onClear();
                            }}
                            className="pointer-events-none absolute top-1.5 right-1.5 z-[61] flex size-5 items-center justify-center rounded-[2px] bg-stone-900 text-blood-lit opacity-0 shadow-[inset_0_0_0_1px_var(--color-blood),0_1px_4px_rgba(0,0,0,0.6)] transition-opacity duration-150 group-focus-within:pointer-events-auto group-focus-within:opacity-100 group-hover:pointer-events-auto group-hover:opacity-100 hover:bg-blood hover:text-white"
                        >
                            <svg
                                aria-hidden
                                viewBox="0 0 16 16"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="1.8"
                                strokeLinecap="round"
                                className="size-2.5"
                            >
                                <path d="M4 4 L12 12 M12 4 L4 12" />
                            </svg>
                        </button>
                    )}

                    {overlay}
                </div>
            </div>
        </TooltipSideContext.Provider>
    );
}
