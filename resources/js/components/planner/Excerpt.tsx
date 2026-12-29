import { useLayoutEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import MoreButton from '@/components/planner/ui/MoreButton';
import { cn } from '@/lib/utils';

/** Less than this over the limit is not worth a "Show more". */
const TOLERANCE = 32;

/** The first lines of a text, which fade out where it goes on; "Show more" unfolds the rest in its place. */
export default function Excerpt({ children }: { children: ReactNode }) {
    const [isOpen, setIsOpen] = useState(false);
    const [height, setHeight] = useState(0);
    const [limit, setLimit] = useState(Infinity);
    const boxRef = useRef<HTMLDivElement>(null);
    const textRef = useRef<HTMLDivElement>(null);
    const isLong = height > limit + TOLERANCE;

    useLayoutEffect(() => {
        const box = boxRef.current;
        const text = textRef.current;

        if (!box || !text) {
            return;
        }

        const measure = (): void => {
            // Six lines of whatever size the text is set in.
            setLimit(parseFloat(getComputedStyle(box).lineHeight) * 6.5);
            setHeight(text.offsetHeight);
        };

        measure();

        if (typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(measure);
        observer.observe(text);

        return () => observer.disconnect();
    }, []);

    return (
        <>
            <div
                ref={boxRef}
                style={isLong && !isOpen ? { maxHeight: limit } : undefined}
                className={cn(
                    isLong &&
                        !isOpen &&
                        'overflow-hidden [mask-image:linear-gradient(#000_60%,transparent)]',
                )}
            >
                <div ref={textRef} className="flow-root">
                    {children}
                </div>
            </div>
            {isLong && (
                <MoreButton
                    isOpen={isOpen}
                    onToggle={() => setIsOpen((open) => !open)}
                >
                    {isOpen ? 'Show less' : 'Show more'}
                </MoreButton>
            )}
        </>
    );
}
