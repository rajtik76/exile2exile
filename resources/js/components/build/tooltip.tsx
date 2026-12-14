import { Fragment, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { withAssetVersion } from '@/lib/assetVersion';
import type { ReferenceSprite } from '@/lib/planReferences';
import { splitNumberedText } from './tooltipText';
import type { TooltipAccent, TooltipRarityFrame } from './tooltipText';

// The pure palette/number helpers live in tooltipText.ts (unit-tested there);
// re-exported so existing importers keep one tooltip entry point.
export { rarityFrame, rarityTone } from './tooltipText';
export type { TooltipAccent, TooltipRarityFrame } from './tooltipText';

/**
 * The app's own tooltip blocks, for what tooltip-react does not draw yet: items,
 * runes and soul cores. Passive nodes, notables and gems are tooltip-react's.
 */

/** Fontin SmallCaps - the game's own tooltip typeface, self-hosted (see app.css). */
const FONTIN = { fontFamily: "'Fontin SmallCaps', serif" } as const;

/** A rune/soul core's title colour, pixel-matched against poe2db's tooltips. */
export const RUNE_TITLE_COLOR = '#aa9e82';
/**
 * Muted grey shared across tooltip bodies: the dash inside a numeric range, and a
 * rune's type line ("Rune"/"Soul Core") plus its own "Requires:" label.
 */
export const MUTED_TEXT_COLOR = '#7f7f7f';
/**
 * The game's own mod-line blue (same value as the magic-item name colour in
 * {@link rarityTone}, but named separately since its meaning here is "this is a
 * modifier line", not "this item is magic rarity"). Used for item explicit/implicit
 * mods and rune effects - anywhere a tooltip lists mechanical
 * effect text rather than flavour or a title.
 */
export const MOD_TEXT_COLOR = '#8888ff';

/** Centred stat list, one line per mod - matches the game's own tooltip layout. */
export function BulletList({
    lines,
    color,
}: {
    lines: string[];
    color: string;
}) {
    return (
        <ul className="space-y-0.5">
            {lines.map((line, j) => (
                <li key={j} className="whitespace-pre-line" style={{ color }}>
                    {line}
                </li>
            ))}
        </ul>
    );
}

/** Small pill used for tooltip tags. Shares the tooltip palette. */
export function TooltipBadge({
    children,
    color,
}: {
    children: React.ReactNode;
    color?: string;
}) {
    // A colour tints the pill to the entity's game colour (e.g. attribute
    // requirements); without one it uses the default neutral token.
    if (color) {
        return (
            <span
                className="inline-flex items-center rounded-[2px] border px-2 py-0.5 text-xs font-medium tracking-wide"
                style={{
                    color,
                    borderColor: `${color}66`,
                    backgroundColor: `${color}1f`,
                }}
            >
                {children}
            </span>
        );
    }

    return (
        <span className="inline-flex items-center rounded-[2px] border border-pewter-700 px-2 py-0.5 text-xs font-medium tracking-wide text-bone">
            {children}
        </span>
    );
}

/**
 * A single icon cropped out of a sprite atlas sheet with CSS, for art that ships
 * only in an atlas (notable passives). `size` is any CSS length - `1.1em` inline in
 * a chip, `2.5rem` in a tooltip header - and the crop scales uniformly to it.
 */
export function SpriteIcon({
    sprite,
    size,
    className,
}: {
    sprite: ReferenceSprite;
    size: string;
    className?: string;
}) {
    // scale = size / frameWidth; every length below is that scale applied to the
    // atlas geometry, expressed as a calc() so it works for em- or rem-based sizes.
    const scaled = (value: number): string =>
        `calc(${size} * ${value} / ${sprite.w})`;

    return (
        <span
            aria-hidden
            className={className}
            style={{
                display: 'inline-block',
                width: size,
                height: size,
                backgroundImage: `url(${withAssetVersion(sprite.url)})`,
                backgroundPosition: `${scaled(-sprite.x)} ${scaled(-sprite.y)}`,
                backgroundSize: `${scaled(sprite.sheetW)} ${scaled(sprite.sheetH)}`,
                backgroundRepeat: 'no-repeat',
            }}
        />
    );
}

/** Faint gold rule separating tooltip sections, as in the game. */
export function TooltipRule({ color = '#c9a24a' }: { color?: string }) {
    return (
        <div
            className="mx-auto my-2.5 h-px w-4/5"
            style={{
                background: `linear-gradient(90deg, transparent, ${color}73, transparent)`,
            }}
        />
    );
}

/**
 * Which banner {@link TooltipCard} draws behind its header, keyed to the game's
 * own `ItemsHeader{Variant}{Left,Middle,Right}` GGPK art (decoded by
 * `tools/poe-data-extract` into `public/icons/poe2/ui/tooltip-header-*`). Left/right
 * are the carved corner caps (a different motif per variant - spearhead for Rare,
 * a leaf scroll for Unique); middle tiles between them.
 *
 * `white`/`magic`/`rare`/`unique` come from an item's rarity (see {@link rarityFrame}).
 * `currency` is the banner runes and soul cores use - both share one GGPK `ItemClass`
 * (`SoulCore`) and the game renders both with the currency banner; there is no
 * separate rune/soul-core header art in the GGPK (verified: `itemsheaderrune*` /
 * `itemsheadersoulcore*` don't exist, `itemsheadercurrency*` does and matches the
 * in-game tooltip). Passive nodes, notables and gems draw tooltip-react's own
 * tooltip, not this card. (The type and the `rarityFrame` mapping live in
 * {@link ./tooltipText} and are re-exported above.)
 */

/**
 * One end cap of the rarity banner (the game's own carved corner art - a
 * spearhead for Rare, a leaf scroll for Unique, ...). A real `<img>`, not a
 * background-image on a sized box: browsers size an `<img>` with `height: 100%`
 * from its own intrinsic aspect ratio reliably, where a CSS `aspect-ratio` on an
 * absolutely-positioned box does not.
 */
function HeaderCap({
    frame,
    side,
}: {
    frame: TooltipRarityFrame;
    side: 'left' | 'right';
}) {
    return (
        <img
            aria-hidden
            alt=""
            src={withAssetVersion(
                `/icons/poe2/ui/tooltip-header-${frame}-${side}.png`,
            )}
            className="pointer-events-none absolute top-0 h-full w-auto max-w-none"
            style={{ [side]: 0 }}
        />
    );
}

/**
 * Shared tooltip card: a framed panel with an icon-led header and an optional
 * body. Every item and rune hover tooltip is built from this.
 * Pass `frame` (an item's rarity, or `currency` for runes/soul cores) to draw the
 * game's own carved header banner; without it the header is a plain hairline.
 */
export function TooltipCard({
    accent,
    icon,
    iconNode,
    title,
    subtitle,
    subtitleColor,
    frame,
    children,
}: {
    accent: TooltipAccent;
    icon?: string | null;
    /** A pre-rendered icon (e.g. a cropped {@link SpriteIcon}); wins over `icon`. */
    iconNode?: React.ReactNode;
    title: string;
    subtitle?: string;
    /** Subtitle colour override; defaults to `accent.text` (same as the title). */
    subtitleColor?: string;
    /** An item's rarity, or `currency` for runes/soul cores - draws the game's own carved banner behind the header. */
    frame?: TooltipRarityFrame;
    children?: React.ReactNode;
}) {
    return (
        <div
            className="relative overflow-hidden shadow-2xl backdrop-blur-sm"
            style={{
                background: 'rgba(0,0,0,0.75)',
                boxShadow: '0 12px 30px rgba(0,0,0,0.7)',
            }}
        >
            <div
                className={`relative flex items-center justify-center gap-3 py-3 ${frame ? 'px-14' : 'px-4'}`}
                style={
                    frame
                        ? undefined
                        : {
                              background: `linear-gradient(180deg, ${accent.glow}, transparent)`,
                              borderTop: `2px solid ${accent.edge}`,
                              borderBottom: `1px solid ${accent.edge}`,
                          }
                }
            >
                {frame && (
                    <>
                        {/* Painted first (behind the caps): a later sibling with no
                            z-index still wins the paint order in the same stacking
                            context, so the caps must come after this or it covers them.
                            Stretched to fill (not tiled): tiling this repeating strip
                            at an arbitrary header width always leaves a visible seam
                            at the tile boundary, since the header's width is never a
                            whole multiple of the tile's native width. A single
                            stretched copy has no boundary to seam at. */}
                        <span
                            aria-hidden
                            className="pointer-events-none absolute inset-0"
                            style={{
                                backgroundPosition: 'center',
                                backgroundSize: '100% 100%',
                                backgroundRepeat: 'no-repeat',
                                backgroundImage: `url(${withAssetVersion(`/icons/poe2/ui/tooltip-header-${frame}-middle.png`)})`,
                            }}
                        />
                        <HeaderCap frame={frame} side="left" />
                        <HeaderCap frame={frame} side="right" />
                    </>
                )}

                {!frame &&
                    (iconNode
                        ? iconNode
                        : icon && (
                              <img
                                  src={icon}
                                  alt=""
                                  aria-hidden
                                  loading="lazy"
                                  className="relative size-10 shrink-0 rounded-sm object-contain"
                              />
                          ))}
                <div className="relative min-w-0 text-center">
                    {/* Header in Fontin SmallCaps (the game's own tooltip face); the
                        second line smaller. The body below reads in the same face.
                        Both sizes shrink one step below the card's own
                        min-width breakpoint (sm) - the card itself is capped to 88vw
                        there, so the desktop size would otherwise force
                        wrapping/overflow on a narrow phone regardless of how short
                        the title is. */}
                    <p
                        className="text-base leading-tight tracking-wide sm:text-xl"
                        style={{
                            ...FONTIN,
                            color: accent.text,
                            textShadow: '0 1px 2px rgba(0,0,0,0.9)',
                        }}
                    >
                        {title}
                    </p>
                    {subtitle && (
                        <p
                            className="mt-0.5 text-sm leading-tight tracking-wide sm:text-base"
                            style={{
                                ...FONTIN,
                                color: subtitleColor ?? accent.text,
                                textShadow: '0 1px 2px rgba(0,0,0,0.9)',
                                opacity: subtitleColor ? 1 : 0.85,
                            }}
                        >
                            {subtitle}
                        </p>
                    )}
                </div>
            </div>

            {children && (
                <div
                    className="relative px-5 py-3 text-center text-sm leading-tight sm:text-base"
                    style={FONTIN}
                >
                    {children}
                </div>
            )}
        </div>
    );
}

/**
 * Renders a stat/mod line with its numbers picked out: a parenthesised range like
 * `(1—20)` gets white digits and a grey em dash, a lone number (with an optional
 * leading `+`) is plain white, everything else inherits the caller's colour
 * (the mod-blue). The parsing lives in {@link splitNumberedText} (unit-tested);
 * this is only the segment-to-JSX mapping.
 */
function renderNumberedText(text: string): React.ReactNode {
    return splitNumberedText(text).map((segment, key) => {
        if (segment.kind === 'range') {
            return (
                <Fragment key={key}>
                    <span style={{ color: '#fff' }}>({segment.low}</span>
                    <span style={{ color: MUTED_TEXT_COLOR }}>—</span>
                    <span style={{ color: '#fff' }}>{segment.high})</span>
                </Fragment>
            );
        }

        if (segment.kind === 'number') {
            return (
                <span key={key} style={{ color: '#fff' }}>
                    {segment.text}
                </span>
            );
        }

        return <Fragment key={key}>{segment.text}</Fragment>;
    });
}

/**
 * Centred mod/effect lines, mod-blue with numeric values picked out white (see
 * {@link renderNumberedText}). Shared shape for a rune/notable tooltip's effect
 * list - anywhere a tooltip lists mechanical effect text with no bullets.
 */
export function ModLines({
    lines,
    hangSigns = false,
}: {
    lines: string[];
    /** Left-aligned lists: a leading +/- hangs in a gutter so the digits line up. */
    hangSigns?: boolean;
}) {
    return (
        <div
            className="space-y-0.5"
            style={{
                color: MOD_TEXT_COLOR,
                ...(hangSigns ? { paddingLeft: SIGN_GUTTER } : {}),
            }}
        >
            {lines.map((line, i) => {
                const sign = hangSigns
                    ? LEADING_SIGN.exec(line)?.[0]
                    : undefined;

                return (
                    // A single line can itself carry real "\n"s (a multi-sentence
                    // passive stat, e.g.) - whitespace-pre-line renders those as
                    // actual line breaks instead of collapsing them into one run-on
                    // paragraph, the default for any block element.
                    <div key={i} className="whitespace-pre-line">
                        {sign && (
                            <span
                                className="inline-block text-right"
                                style={{
                                    width: SIGN_GUTTER,
                                    marginLeft: `-${SIGN_GUTTER}`,
                                    color: '#fff',
                                }}
                            >
                                {sign}
                            </span>
                        )}
                        {renderNumberedText(sign ? line.slice(1) : line)}
                    </div>
                );
            })}
        </div>
    );
}

/** Width of the gutter a hanging sign sits in: about one +/- glyph. */
const SIGN_GUTTER = '0.6em';

/** A +/- that opens a line and belongs to the number right after it. */
const LEADING_SIGN = /^[+-](?=[\d(])/;

/**
 * A rune/soul-core tooltip's full body: its type line, an optional level
 * requirement, and its effect lines - everything below {@link TooltipCard}'s
 * header. Pixel-matched against a reference tooltip.
 */
export function RuneTooltipBody({
    category,
    levelRequirement,
    effects,
}: {
    category: string;
    levelRequirement: number | null;
    effects: string[];
}) {
    return (
        <>
            <div style={{ color: MUTED_TEXT_COLOR }}>{category}</div>

            {(levelRequirement !== null || effects.length > 0) && (
                <TooltipRule color={MUTED_TEXT_COLOR} />
            )}

            {levelRequirement !== null && (
                <>
                    <div>
                        <span style={{ color: MUTED_TEXT_COLOR }}>
                            REQUIRES:{' '}
                        </span>
                        <span style={{ color: '#fff' }}>
                            LEVEL {levelRequirement}
                        </span>
                    </div>

                    {effects.length > 0 && (
                        <TooltipRule color={MUTED_TEXT_COLOR} />
                    )}
                </>
            )}

            {effects.length > 0 && <ModLines lines={effects} />}
        </>
    );
}

/**
 * Cursor-following tooltip wrapper: fixed beside the pointer, to its right when
 * it fits else to its left, clamped vertically into the viewport. Portalled to
 * the body so no panel clips it, and pointer-transparent so it never steals the
 * hover it tracks. The standard placement for planner reference tooltips.
 */
export function CursorTooltip({
    x,
    y,
    interactive = false,
    rootRef,
    children,
}: {
    x: number;
    y: number;
    /** Let the pointer onto the card (a held or pinned tooltip's links and tabs). */
    interactive?: boolean;
    /** The card's root, for a caller that must tell a tap on it from one outside it. */
    rootRef?: React.RefObject<HTMLDivElement | null>;
    children: React.ReactNode;
}) {
    const ref = useRef<HTMLDivElement | null>(null);
    const [height, setHeight] = useState(0);
    const [width, setWidth] = useState(0);

    // Measure after layout so the vertical clamp uses the real card height, and
    // the horizontal placement below uses the card's real (fit-content) width -
    // it's no longer a fixed 26rem, it grows to keep a title on one line where
    // it fits. Intentionally runs every render (both change with the hovered
    // entity); the prev-equals guards make setState a no-op when unchanged, so
    // it can never loop.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useLayoutEffect(() => {
        const h = ref.current?.offsetHeight ?? 0;
        setHeight((prev) => (prev === h ? prev : h));
        const w = ref.current?.offsetWidth ?? 0;
        setWidth((prev) => (prev === w ? prev : w));
    });

    const gap = 16;
    // Before the first measured render, fall back to the card's own max-width
    // (see the className below) - the conservative upper bound, not the
    // min-width - so a title that grows the card past the min never gets
    // placed against a too-small estimate and overflows the viewport for a
    // frame before the real measurement corrects it.
    const tipWidth = width || Math.min(512, window.innerWidth * 0.88);
    const fitsRight = x + gap + tipWidth <= window.innerWidth;

    // Clamp horizontally into the viewport, same as the vertical clamp below -
    // on a narrow phone the card is wider than the space on either side of the
    // cursor, and without this it renders partly (or entirely) off-screen
    // instead of just sitting flush against the nearer edge.
    const left = Math.max(
        8,
        Math.min(
            fitsRight ? x + gap : x - gap - tipWidth,
            window.innerWidth - tipWidth - 8,
        ),
    );

    // Centre on the cursor, then keep the whole card inside the viewport.
    const top = Math.max(
        8,
        Math.min(y - height / 2, window.innerHeight - height - 8),
    );

    return createPortal(
        <div
            ref={(element) => {
                ref.current = element;

                if (rootRef) {
                    rootRef.current = element;
                }
            }}
            // min-w matches max-w's 88vw ceiling - a plain min-w-[26rem] (416px)
            // wins over max-w on any viewport narrower than that (CSS min-width
            // always overrides a conflicting max-width), forcing the card wider
            // than the screen on mobile regardless of the max-w cap below.
            className={`fixed z-[120] w-max max-w-[min(32rem,88vw)] min-w-[min(26rem,88vw)] ${interactive ? 'pointer-events-auto' : 'pointer-events-none'}`}
            style={{ left, top }}
        >
            {children}
        </div>,
        document.body,
    );
}
