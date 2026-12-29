import { useLayoutEffect, useState } from 'react';
import type { RefObject } from 'react';

/** An element's rendered size in pixels; zero until it is measured. */
export interface ElementSize {
    w: number;
    h: number;
}

/**
 * The size of the element in `ref`, measured before each paint and again whenever the
 * element changes size by itself: content that loads later re-renders only the inside.
 */
export function useElementSize(
    ref: RefObject<HTMLElement | null>,
): ElementSize {
    const [size, setSize] = useState<ElementSize>({ w: 0, h: 0 });

    // Every render, as each can bring other content; the same size sets no state.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useLayoutEffect(() => {
        if (ref.current) {
            setSize(measured(ref.current));
        }
    });

    useLayoutEffect(() => {
        const element = ref.current;

        if (!element || typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(() => setSize(measured(element)));

        observer.observe(element);

        return () => observer.disconnect();
    }, [ref]);

    return size;
}

function measured(element: HTMLElement): (size: ElementSize) => ElementSize {
    const { offsetWidth: w, offsetHeight: h } = element;

    return (size) => (size.w === w && size.h === h ? size : { w, h });
}
