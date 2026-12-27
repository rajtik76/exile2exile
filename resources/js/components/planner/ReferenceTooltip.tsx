import type { PanelSkill } from '@poe2-toolkit/gem-extractor/skill-types';
import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import type {
    AugmentSocket,
    Tooltip,
    TooltipData,
} from '@poe2-toolkit/tooltip-core';
import { TooltipView, useTooltipPin } from '@poe2-toolkit/tooltip-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import {
    CursorTooltip,
    MOD_TEXT_COLOR,
    SpriteIcon,
    TooltipBadge,
    TooltipCard,
    TooltipRule,
} from '@/components/build/tooltip';
import type { TooltipAccent } from '@/components/build/tooltip';
import { referenceToDisplayItem } from '@/components/planner/equipment/displayItem';
import NotableTreeMap from '@/components/planner/NotableTreeMap';
import { useSocketedSupports } from '@/components/planner/SocketedSupportsContext';
import { useCoarsePointer } from '@/hooks/use-coarse-pointer';
import { useGemTooltip } from '@/lib/gemTooltip';
import type { GemValues } from '@/lib/gemValues';
import { baseImplicitSources, itemTooltipSource } from '@/lib/itemTooltip';
import type { PlanReference } from '@/lib/planReferences';
import { supportBracketsFor, supportPanelFor } from '@/lib/supportSkills';
import type { SocketedGem } from '@/lib/supportSkills';
import { tooltipArtUrl, useTooltipData } from '@/lib/tooltipData';

/** Gem socket colour from the single-letter attribute (b/g/r/w). */
const SOCKET: Record<string, string> = {
    r: '#d0584a',
    g: '#5fbf6a',
    b: '#4a8fe0',
};

/**
 * Text/tooltip accent for a reference: gem socket colour, rune gold, notable teal,
 * unique orange.
 */
export function accentColor(type: string, color?: string | null): string {
    if (type === 'gem') {
        return SOCKET[color ?? ''] ?? '#cdc6b8';
    }

    if (type === 'rune') {
        return '#e9c95a';
    }

    return type === 'notable' ? '#7fd4c9' : '#cf8a4a';
}

/**
 * The tooltip tooltip-core builds for a reference it draws (a notable, a keystone, a
 * gem, a rune, a base item or a unique) from what the server passes for it; null for
 * anything else. A rune
 * `socketed` in an item reads as the game shows it there; anywhere else it lists its
 * bonded effects too. A support gem given the phase's `skills` ends in the boxes of
 * the ones it does and does not support; given the phase's `socketedSupports`, its
 * support requirements carry their brackets. A gem given its `values` reads at that
 * level and quality instead of their range.
 */
export function toolkitTooltip(
    reference: PlanReference | undefined,
    data: TooltipData,
    socketed: boolean | AugmentSocket = false,
    skills: readonly PanelSkill[] | null = null,
    socketedSupports: readonly SocketedGem[] | null = null,
    advanced = false,
    values: GemValues = {},
): Tooltip | null {
    if (reference?.type === 'notable' && reference.node) {
        return buildTooltip({ kind: 'node', node: reference.node }, data);
    }

    if (reference?.type === 'gem' && reference.gem) {
        return buildTooltip(
            {
                kind: 'gem',
                gem: reference.gem,
                scaling: reference.scaling ?? undefined,
                requirement: reference.requirement ?? undefined,
                ...values,
                supportPanel: supportPanelFor(reference, skills) ?? undefined,
                supportBrackets: supportBracketsFor(
                    reference,
                    socketedSupports,
                ),
            },
            data,
        );
    }

    if (reference?.type === 'rune' && reference.augment) {
        return buildTooltip(
            {
                kind: 'augment',
                name: reference.name,
                augment: reference.augment,
                socketed,
                bonded: socketed === false,
            },
            data,
        );
    }

    if (reference?.type === 'unique') {
        return buildTooltip(
            {
                kind: 'item',
                ...referenceToDisplayItem(reference).tooltip,
                advanced,
            },
            data,
        );
    }

    if (reference?.type === 'base' && reference.item) {
        return buildTooltip(
            {
                kind: 'item',
                ...itemTooltipSource({
                    name: reference.name,
                    item: reference.item,
                    rarity: 'normal',
                    implicits: baseImplicitSources(reference),
                    explicits: [],
                }),
                advanced,
            },
            data,
        );
    }

    return null;
}

/**
 * Wraps any trigger (an inline chip, an equipment slot icon…) with the reference's
 * tooltip on hover: tooltip-react's for a notable, keystone, gem or rune, the app's
 * own {@link TooltipCard} for items. Holding Alt (Option) keeps it still and
 * lets the pointer onto it, its pin keeps it open (tooltip-react's hook, as on the
 * passive tree); on a touch screen a tap on the trigger pins it until a tap outside
 * it or on the trigger again, so its tabs and keyword links can be tapped.
 */
export default function ReferenceTooltip({
    reference,
    children,
    className,
    disabled = false,
    socketed = false,
}: {
    reference?: PlanReference;
    children: React.ReactNode;
    className?: string;
    /** Suppress the tooltip entirely (e.g. while a drag is in progress). */
    disabled?: boolean;
    /** A rune socketed in an item, with the item's slots or `true` for all of them: drawn as the game shows it there. */
    socketed?: boolean | AugmentSocket;
}) {
    const [cursor, setCursor] = useState<{ x: number; y: number } | null>(null);
    const triggerRef = useRef<HTMLSpanElement>(null);
    const tooltipRef = useRef<HTMLDivElement | null>(null);
    const coarsePointer = useCoarsePointer();
    const pin = useTooltipPin();
    const socketedSupports = useSocketedSupports();
    const [hovering, setHovering] = useState(false);
    // Where the tooltip stood when Alt (or its pin) started holding it.
    const [heldAt, setHeldAt] = useState<{ x: number; y: number } | null>(null);
    const [tapPinned, setTapPinned] = useState(false);

    // Every chip's hook sees Alt, so only the tooltip open the moment the hold
    // starts is held; a chip the pointer crosses on its way stays a plain hover.
    const [wasHeld, setWasHeld] = useState(pin.held);

    if (pin.held !== wasHeld) {
        setWasHeld(pin.held);

        if (pin.held && !coarsePointer && cursor !== null) {
            setHeldAt(cursor);
        } else if (!pin.held && heldAt !== null) {
            setHeldAt(null);

            if (!hovering) {
                setCursor(null);
            }
        }
    }

    // A held or pinned tooltip takes the pointer and stays where it stood.
    const interactive = heldAt !== null || tapPinned;

    const isOpen = cursor !== null;

    // A wheel/trackpad scroll moves the content under a stationary cursor
    // without firing mousemove/mouseleave - the trigger never learns the
    // pointer left it, so the tooltip would otherwise stay stuck open over
    // whatever ends up under the cursor. Capture phase so this fires for a
    // scroll on any nested scrollable ancestor, not just the window. Depends
    // on the open/closed boolean, not `cursor` itself - the coordinates
    // change on every mousemove while open, which would otherwise tear down
    // and re-add this listener on every pixel of movement.
    useEffect(() => {
        if (!isOpen || interactive) {
            return;
        }

        const close = () => setCursor(null);

        document.addEventListener('scroll', close, {
            capture: true,
            passive: true,
        });

        return () =>
            document.removeEventListener('scroll', close, { capture: true });
    }, [isOpen, interactive]);

    // A tap-pinned tooltip closes on a tap anywhere but on it or its trigger.
    useEffect(() => {
        if (!tapPinned) {
            return;
        }

        const closeOutside = (event: PointerEvent) => {
            const target = event.target as Node;

            if (
                triggerRef.current?.contains(target) ||
                tooltipRef.current?.contains(target)
            ) {
                return;
            }

            setTapPinned(false);
            setCursor(null);
        };

        document.addEventListener('pointerdown', closeOutside, true);

        return () =>
            document.removeEventListener('pointerdown', closeOutside, true);
    }, [tapPinned]);

    const type = reference?.type ?? 'gem';
    const name = reference?.name ?? '';
    const icon = reference?.icon ?? null;
    const sprite = reference?.sprite ?? null;
    const category = reference?.category ?? null;
    const tags = reference?.tags ?? [];
    const tooltip = reference?.tooltip ?? null;
    const flavour = reference?.flavour ?? null;
    const isNotable = type === 'notable';
    const drawnByToolkit = Boolean(
        (isNotable && reference?.node) ||
        (type === 'gem' && reference?.gem) ||
        (type === 'rune' && reference?.augment) ||
        (type === 'base' && reference?.item) ||
        type === 'unique',
    );
    // Alt shows an item's advanced view while it holds the tooltip.
    const advanced = pin.frozen && heldAt !== null;
    // Fetched the first time such a tooltip opens, not with the page.
    const tooltipData = useTooltipData(drawnByToolkit && cursor !== null);
    const gemTooltip = useGemTooltip(tooltipData);
    // Until the tooltip data is in, or when it cannot build this reference (data
    // it lacks), the app's own card shows the reference instead of nothing.
    const builtTooltip = useMemo(() => {
        if (!tooltipData) {
            return null;
        }

        try {
            return toolkitTooltip(
                reference,
                tooltipData,
                socketed,
                null,
                socketedSupports,
                advanced,
            );
        } catch {
            return null;
        }
    }, [reference, tooltipData, socketed, socketedSupports, advanced]);

    const color = accentColor(type, reference?.color);
    const accent: TooltipAccent = {
        text: color,
        edge: color,
        glow: `${color}28`,
    };

    /** Whether an event happened on the trigger, not on its portalled tooltip. */
    const onTrigger = (event: { target: EventTarget }): boolean =>
        triggerRef.current?.contains(event.target as Node) ?? false;

    const hasTooltip = Boolean(
        reference &&
        (drawnByToolkit || tooltip || tags.length || category || flavour),
    );

    return (
        <span
            ref={triggerRef}
            className={className}
            // No hover on touch devices - a tap focuses the trigger instead, so
            // this doubles as the mobile fallback (mirrors HoverTooltip's own
            // group-focus-within pattern, just without a group/CSS-only trick
            // since this tooltip follows the cursor rather than the trigger).
            // Only a real tab stop when there's something to show - an
            // unresolved reference has no popover, so it shouldn't eat a stop.
            tabIndex={disabled || !hasTooltip ? -1 : 0}
            onMouseEnter={(event) => {
                setHovering(true);
                setCursor({ x: event.clientX, y: event.clientY });
            }}
            onMouseMove={(event) => {
                // React passes the portalled tooltip's own events up here too.
                if (onTrigger(event)) {
                    setCursor({ x: event.clientX, y: event.clientY });
                }
            }}
            onMouseLeave={() => {
                setHovering(false);

                // A touch screen sends this too, for a tap elsewhere: a held or
                // tap-pinned tooltip stays.
                if (!interactive) {
                    setCursor(null);
                }
            }}
            onClick={(event) => {
                if (
                    !coarsePointer ||
                    !hasTooltip ||
                    disabled ||
                    !onTrigger(event)
                ) {
                    return;
                }

                // A tap pins the tooltip; a tap on the trigger again closes it.
                if (tapPinned) {
                    setTapPinned(false);
                    setCursor(null);

                    return;
                }

                setTapPinned(true);
            }}
            onFocus={() => {
                // Clicking a focusable element also fires focus in most
                // browsers - skip repositioning when the mouse already placed
                // the cursor, or a click on an already-hovered trigger would
                // make the tooltip visibly jump to the trigger's centre.
                setCursor((prev) => {
                    if (prev !== null) {
                        return prev;
                    }

                    const rect = triggerRef.current?.getBoundingClientRect();

                    return rect
                        ? {
                              x: rect.left + rect.width / 2,
                              y: rect.top + rect.height / 2,
                          }
                        : prev;
                });
            }}
            onBlur={() => {
                // Focus moving onto a held or pinned tooltip keeps it.
                if (!interactive) {
                    setCursor(null);
                }
            }}
        >
            {children}

            {cursor && hasTooltip && !disabled && (
                <CursorTooltip
                    x={(heldAt ?? cursor).x}
                    y={(heldAt ?? cursor).y}
                    interactive={interactive}
                    rootRef={tooltipRef}
                >
                    <>
                        {builtTooltip && tooltipData ? (
                            <TooltipView
                                tooltip={builtTooltip}
                                data={tooltipData}
                                artUrl={tooltipArtUrl}
                                className="game-tooltip"
                                gemTooltip={gemTooltip}
                                pin={
                                    coarsePointer
                                        ? undefined
                                        : {
                                              pinned: pin.pinned,
                                              onToggle: pin.toggle,
                                          }
                                }
                            />
                        ) : (
                            <TooltipCard
                                accent={accent}
                                icon={icon}
                                iconNode={
                                    sprite ? (
                                        <SpriteIcon
                                            sprite={sprite}
                                            size="2.5rem"
                                            className="shrink-0 rounded-sm"
                                        />
                                    ) : undefined
                                }
                                title={name}
                                subtitle={category ?? undefined}
                            >
                                {tags.length > 0 && (
                                    <div className="mb-2.5 flex flex-wrap gap-1.5">
                                        {tags.map((tag, index) => (
                                            <TooltipBadge key={index}>
                                                {tag.charAt(0).toUpperCase() +
                                                    tag.slice(1)}
                                            </TooltipBadge>
                                        ))}
                                    </div>
                                )}

                                {tooltip && (
                                    <>
                                        {tags.length > 0 && <TooltipRule />}
                                        <p
                                            className="whitespace-pre-line"
                                            style={{
                                                color: MOD_TEXT_COLOR,
                                            }}
                                        >
                                            {tooltip}
                                        </p>
                                    </>
                                )}

                                {flavour && (
                                    <p className="text-[15px] leading-snug whitespace-pre-line text-[#a08fd0] italic">
                                        {flavour}
                                    </p>
                                )}
                            </TooltipCard>
                        )}

                        {/* A second panel below the card: a wireframe mini-map of the
                        tree with this notable highlighted, so the reader sees where
                        it sits at a glance. */}
                        {type === 'notable' && reference?.id && (
                            <div className="mt-2 overflow-hidden border border-pewter-700 bg-ink/95 shadow-2xl backdrop-blur-sm">
                                <div
                                    className="border-b border-pewter-900 px-4 py-2 font-label text-[15px] tracking-[0.06em]"
                                    style={{ color }}
                                >
                                    Tree location
                                </div>
                                <div className="p-2">
                                    <NotableTreeMap
                                        name={reference.id}
                                        skill={reference.skill}
                                    />
                                </div>
                            </div>
                        )}
                    </>
                </CursorTooltip>
            )}
        </span>
    );
}
