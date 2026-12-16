import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';
import {
    HoverTooltip,
    ItemCard,
    SlotTile,
} from '@/components/build/ItemDisplay';
import type { Item } from '@/components/build/ItemDisplay';
import { UNKNOWN_ITEM } from '@/lib/itemTooltip';

function item(overrides: Partial<Item> = {}): Item {
    return {
        slot: 'Body Armour',
        rarity: 'rare',
        name: 'Doom Shell',
        baseType: 'Expert Plate Vest',
        icon: null,
        twoHanded: false,
        runes: [],
        tooltip: {
            name: 'Expert Plate Vest',
            item: UNKNOWN_ITEM,
            mods: {},
            rarity: 'rare',
            title: 'Doom Shell',
        },
        ...overrides,
    };
}

test('the card names the item while its tooltip data loads', () => {
    vi.stubGlobal(
        'fetch',
        vi.fn(() => new Promise(() => {})),
    );

    render(<ItemCard item={item()} />);

    expect(screen.getByText('Doom Shell')).toBeTruthy();
    vi.unstubAllGlobals();
});

test("Alt holds the hovered tile's tooltip open after the pointer leaves", () => {
    vi.stubGlobal(
        'fetch',
        vi.fn(() => new Promise(() => {})),
    );

    const { container } = render(<SlotTile slot="Body Armour" item={item()} />);
    const tile = container.querySelector('[tabindex="0"]')!;
    fireEvent.mouseEnter(tile);
    act(() => {
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Alt' }));
    });
    fireEvent.mouseLeave(tile);

    const panel = screen
        .getAllByText('Doom Shell')
        .map((title) => title.closest('.absolute'))
        .find(Boolean);

    expect(panel?.className).toContain('block');
    expect(panel?.className).not.toContain('hidden');
    expect(panel?.className).toContain('pointer-events-auto');

    act(() => {
        window.dispatchEvent(new KeyboardEvent('keyup', { key: 'Alt' }));
    });

    expect(panel?.className).toContain('hidden');
    vi.unstubAllGlobals();
});

/**
 * A centre-column paper-doll slot (helmet, body armour, belt, the middle
 * charm) has no `align`, so its tooltip falls into HoverTooltip's own
 * side-detection - which used to only ever choose left or right. On a phone,
 * where the panel's 26rem floor is wider than the whole viewport, neither
 * side ever fit; it now falls back to above/below instead.
 */
function setViewport(width: number, height: number) {
    Object.defineProperty(window, 'innerWidth', {
        writable: true,
        configurable: true,
        value: width,
    });
    Object.defineProperty(window, 'innerHeight', {
        writable: true,
        configurable: true,
        value: height,
    });
}

const originalGetBoundingClientRect = Element.prototype.getBoundingClientRect;

afterEach(() => {
    Element.prototype.getBoundingClientRect = originalGetBoundingClientRect;
});

test('HoverTooltip falls back to below the trigger when neither side has room', () => {
    setViewport(375, 700);
    Element.prototype.getBoundingClientRect = () =>
        ({
            top: 300,
            bottom: 340,
            left: 170,
            right: 205,
            width: 35,
            height: 40,
            x: 170,
            y: 300,
            toJSON() {},
        }) as DOMRect;

    render(
        <div className="group">
            <HoverTooltip show="group-hover:block">Tooltip body</HoverTooltip>
        </div>,
    );

    const panel = screen.getByText('Tooltip body');

    expect(panel?.className).toContain('top-full');
    expect(panel?.className).not.toContain('left-full');
    expect(panel?.className).not.toContain('right-full');
});

test('HoverTooltip still opens to the side with room when one flank has space', () => {
    setViewport(1200, 800);
    Element.prototype.getBoundingClientRect = () =>
        ({
            top: 300,
            bottom: 340,
            left: 900,
            right: 935,
            width: 35,
            height: 40,
            x: 900,
            y: 300,
            toJSON() {},
        }) as DOMRect;

    render(
        <div className="group">
            <HoverTooltip show="group-hover:block">Tooltip body</HoverTooltip>
        </div>,
    );

    const panel = screen.getByText('Tooltip body');

    expect(panel?.className).toContain('right-full');
});

test('a sideways HoverTooltip moves down clear of a bar stuck to the top', () => {
    setViewport(1200, 800);
    Element.prototype.getBoundingClientRect = function (this: Element) {
        const rect = (top: number, bottom: number, left = 0, right = 100) =>
            ({
                top,
                bottom,
                left,
                right,
                width: right - left,
                height: bottom - top,
                x: left,
                y: top,
                toJSON() {},
            }) as DOMRect;

        if (this.hasAttribute('data-sticky-top')) {
            return rect(0, 60);
        }

        return this.className.includes('z-[65]')
            ? rect(10, 300, 200, 500)
            : rect(100, 140, 100, 140);
    };
    vi.stubGlobal(
        'ResizeObserver',
        class {
            constructor(private callback: () => void) {}

            observe() {
                this.callback();
            }

            disconnect() {}
        },
    );

    render(
        <>
            <div data-sticky-top />
            <div className="group">
                <HoverTooltip show="group-hover:block">
                    Tooltip body
                </HoverTooltip>
            </div>
        </>,
    );

    expect(screen.getByText('Tooltip body').style.marginTop).toBe('50px');
    vi.unstubAllGlobals();
});
