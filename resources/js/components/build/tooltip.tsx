import { Fragment, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { withAssetVersion } from '@/lib/assetVersion';
import type {
    GemGrantedSkill,
    GemRequires,
    GemScaling,
    GemTooltipArt,
    ReferenceSprite,
} from '@/lib/planReferences';
import {
    displayedLevels,
    gemDisplayOrder,
    gemEffectRows,
    gemQualityLines,
    gemStatLines,
    rangeText,
    splitNumberedText,
} from './tooltipText';
import type { GemEffectRow, GemStatSetLines } from './tooltipText';
import type { TooltipAccent, TooltipRarityFrame } from './tooltipText';

// The pure palette/number helpers live in tooltipText.ts (unit-tested there);
// re-exported so existing importers keep one tooltip entry point.
export { rarityFrame, rarityTone } from './tooltipText';
export type { TooltipAccent, TooltipRarityFrame } from './tooltipText';

/**
 * Shared tooltip system. Every tooltip in the project (item, gem, rune,
 * passive-tree node, ...) is composed from these same blocks and tokens
 * - never hand-roll a new tooltip or bespoke styles, just assemble these.
 */

/** Fontin SmallCaps - the game's own tooltip typeface, self-hosted (see app.css). */
const FONTIN = { fontFamily: "'Fontin SmallCaps', serif" } as const;

/**
 * Fontin's regular (non-small-caps) cut - the game's own face for a gem tooltip's
 * category tags and its italic flavour description, which the game sets in normal
 * case unlike everything else in the card (title, stat labels, mod lines all stay
 * in {@link FONTIN}).
 */
const FONTIN_REGULAR = { fontFamily: "'Fontin', serif" } as const;

/**
 * Gem tooltip palette, pixel-matched against poe2db's own stylesheet
 * (`--gem-color` and the `.typeLine`/`.secDescrText` rules) rather than guessed -
 * see the tooltip-header-frame investigation this was confirmed against.
 */
export const GEM_TITLE_COLOR = '#1ba29b';
/** Subtitle ("Spell") and every stat row's label (e.g. "Cost:") - all but "Requires:". */
export const GEM_LABEL_COLOR = '#6e9a97';
/** A rune/soul core's title colour - pixel-matched the same way as the gem palette. */
export const RUNE_TITLE_COLOR = '#aa9e82';
/**
 * A notable/keystone passive's title colour - pixel-matched against poe2db's own
 * `.notablePopup .itemHeader { color: #F9E6CA }` rule. Independent of `accent.text`
 * (which stays teal for the card's edge/glow and the tree-map panel below it).
 */
export const NOTABLE_TITLE_COLOR = '#f9e6ca';
/**
 * Muted grey shared across tooltip bodies: a gem's category tags and its
 * "Requires:" label, the dash inside a numeric range, and a rune's type line
 * ("Rune"/"Soul Core") plus its own "Requires:" label.
 */
export const MUTED_TEXT_COLOR = '#7f7f7f';
/** The gem's flavour/description text (italic). */
const GEM_DESC_COLOR = '#baad85';

/** A gem's flavour text, Path of Building's `colorCodes.UNIQUE`. */
const GEM_FLAVOUR_COLOR = '#af6025';

/**
 * The game's own mod-line blue (same value as the magic-item name colour in
 * {@link rarityTone}, but named separately since its meaning here is "this is a
 * modifier line", not "this item is magic rarity"). Used for item explicit/implicit
 * mods, rune effects, and gem stat lines - anywhere a tooltip lists mechanical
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
                <li key={j} style={{ color }}>
                    {line}
                </li>
            ))}
        </ul>
    );
}

/** Small pill used for tooltip tags (gem tags, …). Shares the tooltip palette. */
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
 * in-game tooltip). `normal`/`notable`/`keystone` are the passive tree's own
 * banners (`NormalPassiveHeader*`/`NotablePassiveHeader*`/`KeystonePassiveHeader*`
 * GGPK art, a distinct texture set per tier, pixel-checked against real in-game
 * tree tooltips - an ascendancy notable reuses the plain `notable` banner, it has
 * no distinct art of its own). `notable` and `keystone` also switch the title to
 * {@link NOTABLE_TITLE_COLOR} and a larger FontinRegular face, matching the
 * game's own tooltip rather than the smaller FontinSmallCaps `normal` and every
 * other frame use. Gems use no frame at all - {@link ReferenceTooltip} paints
 * their `hoverImage` behind the header instead, matching the game's own gem
 * tooltip, which has no carved banner. (The type and the `rarityFrame` mapping
 * live in {@link ./tooltipText} and are re-exported above.)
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
 * body. Every hover tooltip (item, gem, rune, tree node) is built from this.
 * Pass `frame` (an item's rarity, or `currency` for runes/soul cores) to draw the
 * game's own carved header banner; pass `backgroundImage` (a gem's hover art) to
 * paint full-card art behind everything instead, matching the game's own gem
 * tooltip, which has no carved banner. Neither prop set gives a plain hairline
 * header (runes/tree nodes with no art of their own).
 */
export function TooltipCard({
    accent,
    icon,
    iconNode,
    title,
    subtitle,
    subtitleColor,
    frame,
    backgroundImage,
    headerImage,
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
    /**
     * A gem's hover-art background (`GemHoverImage`), painted full-card, top-right,
     * at 80% width - matches the game's own gem tooltip. Mutually exclusive with
     * `frame` in practice (only items/runes get a `frame`, only gems get this).
     */
    backgroundImage?: string | null;
    /**
     * A gem's header art (`GemHoverTitle`), painted left-aligned within the header
     * only, `background-size: contain` - the single-image header a gem tooltip uses
     * instead of a `frame`'s carved left/middle/right banner (pixel-matched against
     * poe2db's own `.item-popup--poe2.GemPopup .itemHeader` rule). Left-aligns the
     * title/subtitle and drops the header icon to match. Mutually exclusive with
     * `frame`.
     */
    headerImage?: string | null;
    children?: React.ReactNode;
}) {
    const leftAlign = Boolean(headerImage);
    // Notable and keystone both carve their title in the game's own larger
    // FontinRegular face and the shared cream colour (poe2db's own CSS groups
    // them together: `.notablePopup, .keystonePopup { font-family: FontinRegular }`,
    // matched against real in-game tree tooltip screenshots) - `normal` keeps the
    // smaller FontinSmallCaps every other frame uses.
    const isBigTitleFrame = frame === 'notable' || frame === 'keystone';
    // `normal` is only ever a passive tree node's frame (see `NODE_FRAME`), never
    // an item's - its body is prose (mod/flavour text) same as notable/keystone,
    // so it needs the same FontinSmallCaps-renders-as-uppercase escape hatch even
    // though its title stays the small `normal` face/size.
    const isProseBodyFrame = isBigTitleFrame || frame === 'normal';

    return (
        <div
            className="relative overflow-hidden shadow-2xl backdrop-blur-sm"
            style={{
                background: 'rgba(0,0,0,0.75)',
                boxShadow: '0 12px 30px rgba(0,0,0,0.7)',
            }}
        >
            {backgroundImage && (
                <span
                    aria-hidden
                    className="pointer-events-none absolute inset-0"
                    style={{
                        backgroundImage: `url(${withAssetVersion(backgroundImage)})`,
                        backgroundPosition: 'right top',
                        backgroundSize: '80% auto',
                        backgroundRepeat: 'no-repeat',
                    }}
                />
            )}

            <div
                className={`relative flex items-center gap-3 py-3 ${frame && !headerImage ? 'px-14' : 'px-4'} ${leftAlign ? 'justify-start' : 'justify-center'}`}
                style={
                    frame || headerImage
                        ? headerImage
                            ? {
                                  backgroundImage: `url(${withAssetVersion(headerImage)})`,
                                  backgroundPosition: 'left top',
                                  backgroundSize: 'contain',
                                  backgroundRepeat: 'no-repeat',
                              }
                            : undefined
                        : {
                              background: `linear-gradient(180deg, ${accent.glow}, transparent)`,
                              borderTop: `2px solid ${accent.edge}`,
                              borderBottom: `1px solid ${accent.edge}`,
                          }
                }
            >
                {frame && !headerImage && (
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
                    !headerImage &&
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
                <div
                    className={`relative min-w-0 ${leftAlign ? 'pl-[25px] text-left' : 'text-center'}`}
                >
                    {/* Header in Fontin SmallCaps (the game's own tooltip face); the
                        second line smaller. The body below reads in the same face.
                        Notable and keystone are the exception - the game sets their
                        title in the larger FontinRegular face and a fixed colour
                        instead. Both sizes shrink one step below the card's own
                        min-width breakpoint (sm) - the card itself is capped to 88vw
                        there, so the desktop size would otherwise force
                        wrapping/overflow on a narrow phone regardless of how short
                        the title is. */}
                    <p
                        className={`leading-tight tracking-wide ${isBigTitleFrame ? 'text-xl sm:text-[26px]' : 'text-base sm:text-xl'}`}
                        style={{
                            ...(isBigTitleFrame ? FONTIN_REGULAR : FONTIN),
                            color: isBigTitleFrame
                                ? NOTABLE_TITLE_COLOR
                                : accent.text,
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
                    className={`relative px-5 py-3 text-sm leading-tight sm:text-base ${leftAlign ? 'text-left' : 'text-center'}`}
                    // Notable and keystone read their body in FontinRegular too, not
                    // just the title - poe2db's own CSS scopes FontinRegular to the
                    // whole card for these two (`.notablePopup .implicitMod,
                    // .keystonePopup .implicitMod { font-family: FontinRegular }`).
                    // FontinSmallCaps is a real distinct font file (not a CSS
                    // text-transform), so mod text left on it renders visually as
                    // if it were all-caps - correct for a title, wrong for prose.
                    style={isProseBodyFrame ? FONTIN_REGULAR : FONTIN}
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

/** One label:value row in a gem tooltip's stat block (Tier, Level, Cost, ...). */
function GemStatRow({
    label,
    labelColor = GEM_LABEL_COLOR,
    children,
}: {
    label: string;
    labelColor?: string;
    children: React.ReactNode;
}) {
    return (
        <div>
            <span style={{ color: labelColor }}>{label}</span>{' '}
            <span style={{ color: '#fff' }}>{children}</span>
        </div>
    );
}

/**
 * A gem tooltip's section line: the game's own separator art when the release
 * ships it, the drawn {@link TooltipRule} otherwise.
 */
function GemRule({ image }: { image: string | null }) {
    if (!image) {
        return <TooltipRule color={GEM_TITLE_COLOR} />;
    }

    return (
        <div
            className="my-2 h-[13px] w-full bg-contain bg-center bg-no-repeat"
            style={{ backgroundImage: `url(${withAssetVersion(image)})` }}
        />
    );
}

/**
 * A gem tooltip's stat lines, every other one over the game's stat-line band as
 * Path of Building draws it (its 2nd, 4th, ... line).
 */
function GemStatLines({
    lines,
    band,
}: {
    lines: string[];
    band: string | null;
}) {
    return (
        <div
            className="space-y-1 text-center"
            style={{ color: MOD_TEXT_COLOR }}
        >
            {lines.map((line, i) => (
                <div
                    key={i}
                    style={
                        band && i % 2 === 1
                            ? {
                                  backgroundImage: `url(${withAssetVersion(band)})`,
                                  backgroundSize: '100% 100%',
                              }
                            : undefined
                    }
                >
                    {renderNumberedText(line)}
                </div>
            ))}
        </div>
    );
}

/** A skill's header rows ({@link gemEffectRows}). */
function GemEffectRows({ rows }: { rows: GemEffectRow[] }) {
    return (
        <>
            {rows.map((row) => (
                <GemStatRow key={row.label} label={row.label}>
                    {renderNumberedText(row.value)}
                </GemStatRow>
            ))}
        </>
    );
}

/**
 * A skill's stat lines, then each further stat set under its own label between
 * two rules with its attack damage, the way Path of Building's gem tooltip lays
 * them out. A granted support lists its lines with no rule or label at all.
 */
function GemSkillStats({
    stats,
    sets,
    separator,
    band,
    bare = false,
}: {
    stats: string[];
    sets: GemStatSetLines[];
    separator: string | null;
    band: string | null;
    bare?: boolean;
}) {
    if (bare) {
        return (
            <GemStatLines
                lines={[...stats, ...sets.flatMap((set) => set.lines)]}
                band={band}
            />
        );
    }

    return (
        <>
            {stats.length > 0 && (
                <>
                    <GemRule image={separator} />
                    <GemStatLines lines={stats} band={band} />
                </>
            )}

            {sets.map((set, i) => (
                <div key={i}>
                    <GemRule image={separator} />
                    <p
                        className="text-center"
                        style={{ ...FONTIN, color: GEM_TITLE_COLOR }}
                    >
                        {set.label}
                    </p>
                    {set.attackDamage && (
                        <div className="text-center">
                            <GemStatRow label="Attack Damage:">
                                {renderNumberedText(
                                    rangeText(set.attackDamage),
                                )}
                                %
                            </GemStatRow>
                        </div>
                    )}
                    <GemRule image={separator} />
                    <GemStatLines lines={set.lines} band={band} />
                </div>
            ))}
        </>
    );
}

/**
 * A skill the gem grants besides its own, as Path of Building lists it: its name
 * as a heading, its own rows, weapon requirement and description, then its
 * stats. A granted support has no heading and shows its stat lines only.
 */
function GemGrantedSkillBlock({
    skill,
    maxLevel,
    attack,
    separator,
    band,
}: {
    skill: GemGrantedSkill;
    maxLevel: number | null;
    attack: boolean;
    separator: string | null;
    band: string | null;
}) {
    const levels = displayedLevels(skill.levels, maxLevel);
    const first = levels[0] ?? null;
    const last = levels[levels.length - 1] ?? null;
    const { stats, sets } = gemStatLines(skill, first, last);
    const rows = gemEffectRows(first, last, { attack, support: false });

    if (skill.support) {
        return (
            <GemSkillStats
                stats={stats}
                sets={sets}
                separator={separator}
                band={band}
                bare
            />
        );
    }

    return (
        <>
            {skill.name && (
                <>
                    <GemRule image={separator} />
                    <p
                        className="text-center text-[17px]"
                        style={{ ...FONTIN, color: GEM_TITLE_COLOR }}
                    >
                        {skill.name}
                    </p>
                </>
            )}
            <GemRule image={separator} />
            <GemEffectRows rows={rows} />
            {skill.weaponRequirement && (
                <GemStatRow label="Requires:" labelColor={MUTED_TEXT_COLOR}>
                    {skill.weaponRequirement.text}
                </GemStatRow>
            )}
            {skill.description && (
                <>
                    {/* Back-to-back rules collapse into one, as in Path of Building. */}
                    {(rows.length > 0 || skill.weaponRequirement) && (
                        <GemRule image={separator} />
                    )}
                    <p
                        className="text-center"
                        style={{ ...FONTIN_REGULAR, color: GEM_DESC_COLOR }}
                    >
                        <em>{skill.description}</em>
                    </p>
                </>
            )}
            <GemSkillStats
                stats={stats}
                sets={sets}
                separator={separator}
                band={band}
            />
        </>
    );
}

/**
 * A gem tooltip's full body: category tags, the Level/Cost/... rows, description,
 * the gem's own and granted skills' stats in the game's order and the quality
 * bonuses - everything below {@link TooltipCard}'s header, laid out after Path of
 * Building's gem tooltip (Classes/GemTooltip.lua).
 */
export function GemTooltipBody({
    tags,
    description,
    scaling,
    requires,
    maxLevel,
    support = false,
    attack = false,
    families = [],
    weaponRequirement = null,
    tier = null,
    flavour = null,
    art = null,
}: {
    tags: string[];
    description: string | null;
    scaling: GemScaling | null;
    requires: GemRequires | null;
    /** The gem's natural max level; null shows level 1 only. */
    maxLevel: number | null;
    /** A support lists its multipliers and its reservation as additional. */
    support?: boolean;
    /** An attack gem shows attack speed, time and damage instead of cast time. */
    attack?: boolean;
    /** A support's families, listed as its category. */
    families?: string[];
    /** The weapons the gem's skill needs. */
    weaponRequirement?: string | null;
    /** The gem's tier; null when it has none. */
    tier?: number | null;
    /** The gem's flavour text, one game line per text line. */
    flavour?: string | null;
    /** The game's separator and stat-line art; drawn stand-ins without it. */
    art?: GemTooltipArt | null;
}) {
    const separator = art?.separator ?? null;
    const band = art?.statLineBg ?? null;

    const levels = scaling ? displayedLevels(scaling.levels, maxLevel) : [];
    const first = levels[0] ?? null;
    const last = levels[levels.length - 1] ?? null;

    const { stats, sets } = gemStatLines(scaling, first, last);
    const granted = scaling?.grantedSkills ?? [];
    const qualityLines = [
        ...gemQualityLines(scaling),
        ...granted.flatMap((skill) => gemQualityLines(skill)),
    ];

    return (
        <>
            {tags.length > 0 && (
                <div
                    className="mb-2"
                    style={{ ...FONTIN_REGULAR, color: MUTED_TEXT_COLOR }}
                >
                    {tags.join(', ')}
                </div>
            )}

            {families.length > 0 && (
                <GemStatRow label="Category:">{families.join(', ')}</GemStatRow>
            )}

            {tier !== null && (
                <GemStatRow label="Tier:">
                    {renderNumberedText(String(tier))}
                </GemStatRow>
            )}

            {first && last && first.level !== last.level && (
                <GemStatRow label="Level:">
                    {renderNumberedText(`(${first.level}—${last.level})`)}
                </GemStatRow>
            )}

            <GemEffectRows
                rows={gemEffectRows(first, last, { attack, support })}
            />

            {requires && (
                <GemStatRow label="Requires:" labelColor={MUTED_TEXT_COLOR}>
                    {renderNumberedText(`Level ${rangeText(requires.level)}`)}
                    {(['str', 'dex', 'int'] as const).map(
                        (attribute) =>
                            requires[attribute] && (
                                <Fragment key={attribute}>
                                    ,{' '}
                                    {renderNumberedText(
                                        rangeText(requires[attribute]),
                                    )}{' '}
                                    {attribute.charAt(0).toUpperCase() +
                                        attribute.slice(1)}
                                </Fragment>
                            ),
                    )}
                </GemStatRow>
            )}

            {weaponRequirement && (
                <GemStatRow label="Requires:" labelColor={MUTED_TEXT_COLOR}>
                    {weaponRequirement}
                </GemStatRow>
            )}

            {description && (
                <>
                    <GemRule image={separator} />
                    <p
                        className="text-center"
                        style={{ ...FONTIN_REGULAR, color: GEM_DESC_COLOR }}
                    >
                        <em>{description}</em>
                    </p>
                </>
            )}

            {gemDisplayOrder(scaling).map((index) =>
                index === 0 ? (
                    <GemSkillStats
                        key={index}
                        stats={stats}
                        sets={sets}
                        separator={separator}
                        band={band}
                    />
                ) : (
                    granted[index - 1] && (
                        <GemGrantedSkillBlock
                            key={index}
                            skill={granted[index - 1]}
                            maxLevel={maxLevel}
                            attack={attack}
                            separator={separator}
                            band={band}
                        />
                    )
                ),
            )}

            {qualityLines.length > 0 && (
                <>
                    <p
                        className="mt-3 mb-1 text-center"
                        style={{ color: '#fff' }}
                    >
                        Additional Effects From Quality:
                    </p>
                    <GemStatLines lines={qualityLines} band={band} />
                </>
            )}

            {flavour && (
                <>
                    <GemRule image={separator} />
                    {flavour.split('\n').map((line, index) => (
                        <p
                            key={index}
                            className="text-center italic"
                            style={{ ...FONTIN, color: GEM_FLAVOUR_COLOR }}
                        >
                            {line}
                        </p>
                    ))}
                </>
            )}
        </>
    );
}

/**
 * A rune/soul-core tooltip's full body: its type line, an optional level
 * requirement, and its effect lines - everything below {@link TooltipCard}'s
 * header. Pixel-matched against a reference tooltip, same as {@link GemTooltipBody}.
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
 * hover it tracks. The standard placement for gem and passive-tree tooltips.
 */
export function CursorTooltip({
    x,
    y,
    children,
}: {
    x: number;
    y: number;
    children: React.ReactNode;
}) {
    const ref = useRef<HTMLDivElement>(null);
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
            ref={ref}
            // min-w matches max-w's 88vw ceiling - a plain min-w-[26rem] (416px)
            // wins over max-w on any viewport narrower than that (CSS min-width
            // always overrides a conflicting max-width), forcing the card wider
            // than the screen on mobile regardless of the max-w cap below.
            className="pointer-events-none fixed z-[120] w-max max-w-[min(32rem,88vw)] min-w-[min(26rem,88vw)]"
            style={{ left, top }}
        >
            {children}
        </div>,
        document.body,
    );
}
