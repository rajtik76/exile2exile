import { useEffect, useRef, useState } from 'react';
import { OPEN_SECTION, sectionId } from '@/lib/pageSections';
import type { PageSection } from '@/lib/pageSections';
import { cn } from '@/lib/utils';

const ASIDE_GRID =
    'lg:grid lg:grid-cols-[minmax(0,1fr)_264px] lg:gap-x-12 xl:grid-cols-[minmax(0,1fr)_320px] xl:gap-x-16';
/** Keeps the head over the content's own column. */
const ASIDE_HEAD = 'lg:mr-[312px] xl:mr-96';

/**
 * The one section used across the build planner - build description, every content
 * group, the loot filter. No box: a display-face title names it over a line that fades
 * out. `collapsible` adds a chevron toggle; `aside` stands in a column of its own beside
 * the content on a wide screen, under it on a narrower one.
 */
export function Panel({
    section,
    title,
    action,
    children,
    aside,
    className,
    bodyClassName,
    collapsible = false,
    defaultCollapsed = false,
    overflowVisible = false,
}: {
    /** What the page's navigator knows it by; a jump to it unfolds it. */
    section?: PageSection;
    title?: React.ReactNode;
    action?: React.ReactNode;
    children: React.ReactNode;
    /** Null keeps its column free, so that sections with one and without line up. */
    aside?: React.ReactNode;
    className?: string;
    bodyClassName?: string;
    collapsible?: boolean;
    defaultCollapsed?: boolean;
    /**
     * Let content spill past the panel edges instead of clipping it. Needed where a
     * child renders a hover tooltip that must stay visible above the panel (the
     * paper-doll, gems, tree).
     */
    overflowVisible?: boolean;
}) {
    const [collapsed, setCollapsed] = useState(defaultCollapsed);
    const ref = useRef<HTMLElement>(null);

    useEffect(() => {
        const element = ref.current;
        const open = () => setCollapsed(false);

        element?.addEventListener(OPEN_SECTION, open);

        return () => element?.removeEventListener(OPEN_SECTION, open);
    }, []);

    return (
        <section
            ref={ref}
            id={section && sectionId(section)}
            className={cn('relative flex flex-col', className)}
        >
            {title && (
                <div
                    className={cn(
                        'group/head flex items-center gap-4',
                        aside !== undefined && !collapsed && ASIDE_HEAD,
                    )}
                >
                    <h2 className="min-w-0 font-display text-[26px] leading-[1.2] text-[#fbe6cb] lg:text-[30px]">
                        {title}
                    </h2>
                    <span
                        aria-hidden
                        className="h-px min-w-4 flex-1 bg-linear-to-r from-pewter-500 to-transparent"
                    />
                    {action}
                    {collapsible && (
                        <button
                            type="button"
                            onClick={() => setCollapsed((value) => !value)}
                            aria-label={collapsed ? 'Expand' : 'Collapse'}
                            aria-expanded={!collapsed}
                            // Out of the way until it is reached for, where there is a pointer to reach with.
                            className={cn(
                                'inline-flex size-6 items-center justify-center rounded-[2px] text-pewter-300 transition-colors duration-[120ms] hover:text-ember-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400',
                                !collapsed &&
                                    '[@media(hover:hover)]:opacity-0 [@media(hover:hover)]:group-hover/head:opacity-100 [@media(hover:hover)]:focus-visible:opacity-100',
                            )}
                        >
                            <svg
                                viewBox="0 0 16 16"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="1.6"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                                className={cn(
                                    'size-4 transition-transform',
                                    collapsed && '-rotate-90',
                                )}
                            >
                                <path d="M4 6.5 8 10.5 12 6.5" />
                            </svg>
                        </button>
                    )}
                </div>
            )}

            {!collapsed && (
                <div
                    className={cn(
                        'flex flex-1 flex-col',
                        title && 'pt-4 lg:pt-5',
                        aside !== undefined && ASIDE_GRID,
                        !overflowVisible && 'overflow-hidden',
                        bodyClassName,
                    )}
                >
                    {aside === undefined ? (
                        children
                    ) : (
                        <>
                            <div className="min-w-0">{children}</div>
                            {aside !== null && (
                                <div className="relative min-w-0 pt-2 lg:-mt-[57px] lg:pt-0.5">
                                    <span
                                        aria-hidden
                                        className="absolute inset-y-0 -left-6 hidden w-px bg-linear-to-b from-transparent via-pewter-700 to-transparent lg:block xl:-left-8"
                                    />
                                    {aside}
                                </div>
                            )}
                        </>
                    )}
                </div>
            )}
        </section>
    );
}
