import { useSyncExternalStore } from 'react';
import { readStored, writeStored } from '@/lib/browserStorage';

/**
 * How large the tooltips are drawn on a desktop, as the reader picked it, over the game's own
 * size. Kept in the browser; app.css reads it from the root's property and ignores it on touch.
 */
export const TOOLTIP_SIZES = [1, 1.25, 1.5, 1.75] as const;

export type TooltipSize = (typeof TOOLTIP_SIZES)[number];

/** The same as the fallback in app.css. */
const DEFAULT_SIZE: TooltipSize = 1.5;
const KEY = 'tooltip-size';
const PROPERTY = '--tooltip-size';

const listeners = new Set<() => void>();

function storedSize(): TooltipSize {
    const stored = readStored(KEY);

    return TOOLTIP_SIZES.find((size) => size === stored) ?? DEFAULT_SIZE;
}

function apply(): void {
    document.documentElement.style.setProperty(PROPERTY, String(storedSize()));
    listeners.forEach((listener) => listener());
}

/** Draws the tooltips at the size picked, and at one picked in another tab later. */
export function initializeTooltipSize(): void {
    if (typeof document === 'undefined') {
        return;
    }

    apply();
    window.addEventListener('storage', (event) => {
        if (event.key === KEY || event.key === null) {
            apply();
        }
    });
}

export function setTooltipSize(size: TooltipSize): void {
    writeStored(KEY, size);
    apply();
}

export function useTooltipSize(): TooltipSize {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        storedSize,
        () => DEFAULT_SIZE,
    );
}
