import { useLayoutEffect, useRef, useState } from 'react';

/** The width of an element, followed as it resizes. */
export function useWidth(): [React.RefObject<HTMLDivElement | null>, number] {
    const ref = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(0);

    useLayoutEffect(() => {
        const element = ref.current;

        if (!element || typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(() =>
            setWidth(element.clientWidth),
        );
        setWidth(element.clientWidth);
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return [ref, width];
}
