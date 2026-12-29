import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * One thing beside a section's picture (its notes, its jewels). In the column next to it on
 * a wide screen it is always open; under it on a narrower one it is a row that unfolds.
 */
export default function Fold({
    title,
    hint,
    value,
    lead = false,
    defaultOpen = false,
    children,
}: {
    title: string;
    /** What is inside, shown while folded. */
    hint?: string;
    /** A count or a value, shown while it is a row. */
    value?: ReactNode;
    /** The first of the column, headed as the section beside it. */
    lead?: boolean;
    defaultOpen?: boolean;
    children: ReactNode;
}) {
    const [open, setOpen] = useState(defaultOpen);

    return (
        <div className="border-b border-pewter-900 lg:mb-9 lg:border-b-0">
            <h3>
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={() => setOpen((value) => !value)}
                    className={cn(
                        'flex w-full items-center gap-3 py-3.5 text-left font-display text-[19px] leading-tight text-[#fbe6cb] outline-none focus-visible:text-ember-300 lg:pointer-events-none lg:pt-0 lg:pb-2',
                        lead
                            ? 'lg:text-[26px]'
                            : 'lg:font-label lg:text-[17px] lg:tracking-[0.16em] lg:text-[#f0d9b8] lg:lowercase',
                    )}
                >
                    <span className="min-w-0 flex-1">
                        {title}
                        {hint && !open && (
                            <span className="mt-0.5 block truncate text-[15px] leading-snug text-mist lg:hidden">
                                {hint}
                            </span>
                        )}
                    </span>
                    {value !== undefined && (
                        <span className="text-ember-400 lg:hidden">
                            {value}
                        </span>
                    )}
                    <ChevronDown
                        aria-hidden
                        className={cn(
                            'size-5 shrink-0 transition-transform duration-200 lg:hidden',
                            open && 'rotate-180',
                        )}
                    />
                </button>
            </h3>
            <div className={cn('pb-5 lg:pb-0', !open && 'max-lg:hidden')}>
                {children}
            </div>
        </div>
    );
}
