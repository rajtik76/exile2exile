import { useState } from 'react';
import { cn } from '@/lib/utils';

/**
 * The one section used across the build planner - build description, every content
 * group, the loot filter. No box: a pewter rule opens it, a display-face title names
 * it and the content takes the full width. `collapsible` adds a chevron toggle.
 */
export function Panel({
    title,
    action,
    children,
    className,
    bodyClassName,
    collapsible = false,
    defaultCollapsed = false,
    overflowVisible = false,
}: {
    title?: React.ReactNode;
    action?: React.ReactNode;
    children: React.ReactNode;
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

    return (
        <section
            className={cn(
                "relative flex flex-col pt-5 pb-4 before:absolute before:inset-x-0 before:top-0 before:h-0.5 before:content-[''] before:rule-pewter",
                className,
            )}
        >
            {title && (
                <div className="flex items-center gap-3">
                    <h2 className="min-w-0 font-display text-[26px] leading-[1.2] text-paper">
                        {title}
                    </h2>
                    {action && <div className="ml-auto">{action}</div>}
                    {collapsible && (
                        <button
                            type="button"
                            onClick={() => setCollapsed((value) => !value)}
                            aria-label={collapsed ? 'Expand' : 'Collapse'}
                            aria-expanded={!collapsed}
                            className={cn(
                                'inline-flex size-6 items-center justify-center rounded-[2px] text-pewter-300 transition-colors duration-[120ms] hover:text-ember-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400',
                                action ? 'ml-1.5' : 'ml-auto',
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
                        title && 'pt-4',
                        !overflowVisible && 'overflow-hidden',
                        bodyClassName,
                    )}
                >
                    {children}
                </div>
            )}
        </section>
    );
}
