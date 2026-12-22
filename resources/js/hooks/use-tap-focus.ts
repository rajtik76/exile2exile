import { useEffect, useRef } from 'react';

/**
 * Focuses the button a click lands on, for the click capture of a container whose
 * tooltips open on focus: every browser on iOS leaves a tapped button without it, so the
 * tooltip would close as the finger lifts. A press anywhere but on that button or on a
 * tooltip takes the focus away again, which iOS does not do either.
 */
export function useTapFocus(): (event: React.MouseEvent) => void {
    const focused = useRef<HTMLElement | null>(null);

    useEffect(() => {
        const onPointerDown = ({ target }: PointerEvent): void => {
            const button = focused.current;

            if (
                !button ||
                !(target instanceof Element) ||
                button.contains(target) ||
                target.closest('.game-tooltip')
            ) {
                return;
            }

            button.blur();
            focused.current = null;
        };

        document.addEventListener('pointerdown', onPointerDown, true);

        return () =>
            document.removeEventListener('pointerdown', onPointerDown, true);
    }, []);

    return (event) => {
        const button = (event.target as Element).closest('button');

        if (button && button !== document.activeElement) {
            button.focus({ preventScroll: true });
            focused.current = button;
        }
    };
}
