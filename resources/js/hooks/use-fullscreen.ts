import { useEffect, useRef, useState } from 'react';

/**
 * Whether a part of the page covers the whole window. The page behind does not scroll
 * meanwhile. `onChange` also hears of the end that comes with the part itself going
 * away, or a page that hid its own UI for it would stay without it.
 */
export function useFullscreen(
    onChange?: (fullscreen: boolean) => void,
): [boolean, (next: boolean) => void] {
    const [fullscreen, setFullscreen] = useState(false);
    const latest = useRef({ fullscreen, onChange });

    useEffect(() => {
        latest.current = { fullscreen, onChange };
    }, [fullscreen, onChange]);

    useEffect(
        () => () => {
            if (latest.current.fullscreen) {
                latest.current.onChange?.(false);
            }
        },
        [],
    );

    useEffect(() => {
        if (!fullscreen) {
            return;
        }

        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        return () => {
            document.body.style.overflow = previousOverflow;
        };
    }, [fullscreen]);

    return [
        fullscreen,
        (next) => {
            setFullscreen(next);
            onChange?.(next);
        },
    ];
}
