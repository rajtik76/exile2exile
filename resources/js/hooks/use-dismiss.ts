import { useEffect, useRef } from 'react';
import type { RefObject } from 'react';

/** Closes what is open on a press outside of it and on Escape. The ref goes on all that counts as inside. */
export function useDismiss<T extends HTMLElement>(
    isOpen: boolean,
    onClose: () => void,
): RefObject<T | null> {
    const rootRef = useRef<T>(null);
    const onCloseRef = useRef(onClose);

    useEffect(() => {
        onCloseRef.current = onClose;
    }, [onClose]);

    useEffect(() => {
        if (!isOpen) {
            return;
        }

        const onPointerDown = (event: PointerEvent): void => {
            if (!rootRef.current?.contains(event.target as Node)) {
                onCloseRef.current();
            }
        };
        const onKeyDown = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                // Spent on this: what lies under it (a fullscreen tree) stays.
                event.preventDefault();
                onCloseRef.current();
            }
        };

        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('pointerdown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [isOpen]);

    return rootRef;
}
