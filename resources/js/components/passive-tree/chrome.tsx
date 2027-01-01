import { X } from 'lucide-react';

/**
 * Shared working-tier chrome for the passive-tree controls. Both the on-canvas
 * controls inside {@link PassiveTreeView} (search, budgets, zoom) and what the
 * tree pages put around them are built from the same shells and hairlines.
 */

/** Stroke width of every line icon in the tools. */
export const ICON_STROKE = 1.6;

/** The ember focus ring every control in the tree chrome shares. */
export const FOCUS_RING =
    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400';

/** A small icon button sitting inside a text field (clear, hint). */
export const FIELD_ICON_BUTTON = `grid size-6 shrink-0 place-items-center rounded-[2px] text-mist transition-colors duration-[120ms] hover:text-paper ${FOCUS_RING}`;

/** A round button over the tree: search, clear, zoom, fullscreen. */
export const ROUND_BUTTON = `grid size-(--tree-tool) shrink-0 cursor-pointer place-items-center rounded-full border border-pewter-700 bg-ink/85 text-pewter-300 transition-[color,border-color,filter] duration-[120ms] hover:border-ember-400 hover:text-ember-300 ${FOCUS_RING}`;

/** The three dots of a tree's page: on a phone round, as the buttons beside them. */
export const TREE_MENU =
    'max-sm:size-11 max-sm:rounded-full max-sm:border-pewter-700 max-sm:bg-ink/85 max-sm:text-pewter-300';

/** Side padding of the bars above the canvas, matching the masthead's. */
export const BAR_GUTTER = 'px-[min(3.4%,76px)] max-[820px]:px-[6%]';

/** Section label in the face's own small caps. */
export const LABEL = 'font-label text-[15px] tracking-[0.06em] text-pewter-300';

/** Small cross to wipe an input field or close a panel. */
export function ClearGlyph() {
    return <X size={14} strokeWidth={ICON_STROKE} aria-hidden="true" />;
}

/**
 * The round holder of a class or ascendancy portrait, in a pewter ring. The
 * portraits are the game's own round art, so this is the one round shape in
 * the chrome.
 */
export const MEDALLION =
    'grid shrink-0 place-items-center overflow-hidden rounded-full border border-pewter-700 bg-[radial-gradient(circle_at_50%_30%,#1a2531,#05080c_80%)]';
