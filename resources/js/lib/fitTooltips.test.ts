import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import { fitTooltip } from './fitTooltips';

const SCALE = '--poe2-tooltip-scale';

/** A popup `height` pixels high at its normal size, in a window of 1016: 1000 of room. */
function popupOf(height: number): HTMLElement {
    const popup = document.createElement('div');

    document.body.append(popup);
    vi.spyOn(popup, 'offsetHeight', 'get').mockImplementation(
        () =>
            height *
            Number(
                popup.style.getPropertyValue(SCALE) ||
                    document.body.style.getPropertyValue(SCALE) ||
                    1,
            ),
    );

    return popup;
}

beforeEach(() => {
    vi.spyOn(document.documentElement, 'clientHeight', 'get').mockReturnValue(
        1016,
    );
    document.body.style.setProperty(SCALE, '1.5');
});

afterEach(() => {
    document.body.replaceChildren();
    document.body.removeAttribute('style');
    vi.restoreAllMocks();
});

test('a tooltip that fits keeps the size of the page', () => {
    const popup = popupOf(600);

    fitTooltip(popup);

    expect(popup.style.getPropertyValue(SCALE)).toBe('');
});

test('a tooltip too high for the window shrinks until it fits', () => {
    const popup = popupOf(800);

    fitTooltip(popup);

    expect(popup.style.getPropertyValue(SCALE)).toBe('1.25');
});

test('a tooltip never gets smaller than its normal size', () => {
    const popup = popupOf(2000);

    fitTooltip(popup);

    expect(popup.style.getPropertyValue(SCALE)).toBe('1');
});

test('a tooltip that got shorter grows back', () => {
    const popup = popupOf(600);
    popup.style.setProperty(SCALE, '1.1');

    fitTooltip(popup);

    expect(popup.style.getPropertyValue(SCALE)).toBe('');
});

test('nothing is touched where tooltips are not enlarged', () => {
    document.body.removeAttribute('style');
    const popup = popupOf(2000);

    fitTooltip(popup);

    expect(popup.style.getPropertyValue(SCALE)).toBe('');
});
