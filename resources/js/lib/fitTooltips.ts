import { clipBounds, EDGE_MARGIN } from '@poe2-toolkit/tooltip-react';

/** The size of a tooltip with everything in it (tooltip-react); app.css sets it for the desktop. */
const SCALE = '--poe2-tooltip-scale';

/** Every box a tooltip pops up in: the app's own two and those of the toolkit's panels. */
const POPUPS =
    '.tooltip-popup, .poe2-paperdoll-tooltip, .poe2-skillpanel-tooltip';

/** A smaller text wraps elsewhere, so the height does not follow the scale exactly. */
const ATTEMPTS = 4;

/** Makes an enlarged tooltip as small as it takes to be seen whole, never below its normal size. */
export function fitTooltip(popup: HTMLElement): void {
    const enlarged = Number.parseFloat(
        getComputedStyle(document.body).getPropertyValue(SCALE),
    );

    popup.style.removeProperty(SCALE);

    if (!(enlarged > 1)) {
        return;
    }

    const { top, bottom } = clipBounds(popup);
    const room = bottom - top - 2 * EDGE_MARGIN;
    let scale = enlarged;

    for (let attempt = 0; attempt < ATTEMPTS && scale > 1; attempt++) {
        const height = popup.offsetHeight;

        if (height <= room) {
            return;
        }

        scale = Math.max(1, Math.floor((scale * room * 100) / height) / 100);
        popup.style.setProperty(SCALE, String(scale));
    }
}

/** The popups a change of the page opened or redrew. */
function changedPopups(mutations: MutationRecord[]): Set<HTMLElement> {
    const popups = new Set<HTMLElement>();

    for (const { target, addedNodes } of mutations) {
        const element =
            target instanceof Element ? target : target.parentElement;
        const around = element?.closest<HTMLElement>(POPUPS);

        if (around) {
            popups.add(around);

            continue;
        }

        for (const node of addedNodes) {
            if (!(node instanceof HTMLElement)) {
                continue;
            }

            if (node.matches(POPUPS)) {
                popups.add(node);
            }

            node.querySelectorAll<HTMLElement>(POPUPS).forEach((popup) =>
                popups.add(popup),
            );
        }
    }

    return popups;
}

/**
 * Fits every tooltip of the page as it opens or changes. An observer, as the toolkit's panels
 * render their tooltips themselves; it runs before the browser paints, so none is seen to shrink.
 */
export function fitTooltips(): void {
    if (typeof document === 'undefined') {
        return;
    }

    new MutationObserver((mutations) =>
        changedPopups(mutations).forEach(fitTooltip),
    ).observe(document.body, {
        childList: true,
        characterData: true,
        subtree: true,
    });
}
