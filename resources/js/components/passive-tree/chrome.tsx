import { X } from 'lucide-react';
import { ClassPortrait } from '@/components/build/classPortrait';
import { findClass, useClassCatalog } from '@/lib/classCatalog';

/**
 * Shared working-tier chrome for the passive-tree controls. Both the on-canvas
 * controls inside {@link PassiveTreeView} (search, budgets, zoom) and the
 * planner bar on the /tree page ({@link PlannerControls}) are built from the
 * same shells and hairlines, so they read as one set even though they live in
 * two places.
 */

/** Stroke width of every line icon in the tools. */
export const ICON_STROKE = 1.6;

/** The ember focus ring every control in the tree chrome shares. */
export const FOCUS_RING =
    'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400';

/**
 * A control floating over the canvas: flat stone behind a strong line border,
 * with the shadow only floating layers carry.
 */
export const PLAQUE =
    'rounded-[2px] border border-line-strong bg-stone-900/95 p-1 shadow-lg shadow-black/45 backdrop-blur-sm';

/** Colour treatment of a quiet control inside a plaque or a field. */
const SEGMENT_TONE = `text-slate transition-colors duration-[120ms] hover:bg-stone-700 hover:text-paper ${FOCUS_RING}`;

/** A square icon button on a panel or notice. */
export const ICON_SEGMENT = `grid size-8 place-items-center rounded-[2px] ${SEGMENT_TONE}`;

/** A small icon button sitting inside a text field (clear, hint). */
export const FIELD_ICON_BUTTON = `grid size-6 shrink-0 place-items-center rounded-[2px] text-mist transition-colors duration-[120ms] hover:text-paper ${FOCUS_RING}`;

/** An icon button standing free on the tool strip - zoom, fullscreen, clear. */
export const STRIP_ICON_BUTTON = `grid size-8 place-items-center text-pewter-300 @3xl:size-9 transition-[color,filter] duration-[120ms] hover:text-ember-300 hover:drop-shadow-[0_0_6px_rgba(255,106,0,0.65)] ${FOCUS_RING}`;

/** Side padding of the bars above the canvas, matching the masthead's. */
export const BAR_GUTTER = 'px-[min(3.4%,76px)] max-[820px]:px-[6%]';

/** A small message pinned under a control: what went wrong with it. */
export const FIELD_ERROR =
    'notice notice-bad absolute top-full z-30 mt-1.5 px-3 py-1.5 text-[13px] text-blood-lit shadow-lg shadow-black/45';

/** Section label in the face's own small caps. */
export const LABEL = 'font-label text-[15px] tracking-[0.06em] text-pewter-300';

/** Hairline between groups of controls, like the one between the masthead links. */
export function Divider({ className = '' }: { className?: string }) {
    return (
        <span
            className={`h-6 w-px shrink-0 bg-pewter-700 ${className}`}
            aria-hidden="true"
        />
    );
}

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

/**
 * A class or ascendancy portrait; the class initial for a class the catalog does
 * not list or when the catalog could not load, and empty while it loads.
 */
export function Medallion({
    className,
    ascendancy = null,
    size,
}: {
    className: string;
    ascendancy?: string | null;
    size: number;
}) {
    const { classes, failed } = useClassCatalog();
    const loading = classes === null && !failed;
    const known = classes !== null && findClass(classes, className) !== null;

    return (
        <span className={MEDALLION} style={{ width: size, height: size }}>
            {loading ? null : known ? (
                <ClassPortrait
                    className={className}
                    ascendancy={ascendancy}
                    size={size}
                />
            ) : (
                <span
                    className="font-display text-paper"
                    style={{ fontSize: Math.round(size * 0.42) }}
                >
                    {className.charAt(0).toUpperCase()}
                </span>
            )}
        </span>
    );
}
