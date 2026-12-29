import { ChevronDown } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * The notch in the masthead's pewter rule, named by what the page has open: a phase of a
 * build, the class of a tree. With `onToggle` it opens a panel to pick another from, else
 * it only names it. Whoever draws it puts it over the masthead (z-40), whose rule it breaks.
 */
export default function Notch({
    name,
    label,
    icon,
    isOpen = false,
    onToggle,
}: {
    name: string;
    /** What it opens, for a screen reader. */
    label?: string;
    /** Stands in place of the arrow of one that opens nothing. */
    icon?: React.ReactNode;
    isOpen?: boolean;
    onToggle?: () => void;
}) {
    const className =
        'group flex font-display text-[17px] leading-none text-paper';
    const body = (
        <>
            <NotchSide />
            <span className="-mx-px flex h-[29px] items-center gap-1.5 border-b-[1.5px] border-pewter-300 bg-ink px-2 whitespace-nowrap">
                <span className="max-w-[56vw] truncate py-1 sm:max-w-md">
                    {name}
                </span>
                {onToggle ? (
                    <ChevronDown
                        aria-hidden
                        strokeWidth={2.5}
                        className={cn(
                            'size-4 shrink-0 text-ember-400 transition-transform duration-200',
                            isOpen && 'rotate-180',
                        )}
                    />
                ) : (
                    icon
                )}
            </span>
            <NotchSide mirrored />
        </>
    );

    return onToggle ? (
        <button
            type="button"
            data-sticky-top
            aria-expanded={isOpen}
            aria-label={label}
            onClick={onToggle}
            className={cn(
                className,
                'cursor-pointer transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300',
            )}
        >
            {body}
        </button>
    ) : (
        <span className={className}>{body}</span>
    );
}

/** The slope from the rule down to the notch's floor, over the piece of the rule it takes out. */
function NotchSide({ mirrored = false }: { mirrored?: boolean }) {
    return (
        <svg
            viewBox="0 0 22 29"
            aria-hidden
            className={cn(
                'h-[29px] w-[22px] shrink-0',
                mirrored && '-scale-x-100',
            )}
        >
            <path
                d="M2 0 Q5 1 6 4 L13.5 23.5 Q15.3 28.25 20 28.25 H22 V0 Z"
                className="fill-ink"
            />
            <path
                d="M0 1 H2 Q5 1 6 4 L13.5 23.5 Q15.3 28.25 20 28.25 H22"
                fill="none"
                strokeWidth="1.5"
                className="stroke-pewter-300"
            />
        </svg>
    );
}
