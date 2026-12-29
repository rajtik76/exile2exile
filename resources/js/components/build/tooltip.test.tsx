import { act, render, screen, within } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { BulletList, CursorTooltip, ModLines } from './tooltip';

vi.mock('@/lib/errorReport', async (importOriginal) => ({
    ...(await importOriginal<object>()),
    reportError: vi.fn(),
}));

test('a tooltip that failed does not take the next one with it', () => {
    // React logs every caught error.
    const log = vi.spyOn(console, 'error').mockImplementation(() => undefined);
    const Broken = (): never => {
        throw new Error('no base');
    };
    const { rerender } = render(
        <CursorTooltip x={0} y={0} resetKey="helmet">
            <Broken />
        </CursorTooltip>,
    );

    expect(screen.getByText(/could not be drawn/)).toBeTruthy();

    rerender(
        <CursorTooltip x={0} y={0} resetKey="gloves">
            <p>Gloves</p>
        </CursorTooltip>,
    );

    expect(screen.getByText('Gloves')).toBeTruthy();
    log.mockRestore();
});

test('a card that grows after it opened moves back inside the window', () => {
    let height = 100;
    let resized = () => {};

    vi.spyOn(HTMLElement.prototype, 'offsetHeight', 'get').mockImplementation(
        () => height,
    );
    vi.stubGlobal(
        'ResizeObserver',
        class {
            constructor(callback: () => void) {
                resized = callback;
            }

            observe() {}

            disconnect() {}
        },
    );
    vi.stubGlobal('innerHeight', 800);

    render(
        <CursorTooltip x={0} y={700} resetKey="jewel">
            <p>Jewel</p>
        </CursorTooltip>,
    );

    const card = screen.getByText('Jewel').parentElement!;

    expect(card.style.top).toBe('650px');

    height = 400;
    act(() => resized());

    expect(card.style.top).toBe('392px');
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

test('hanging signs move a leading +/- into the gutter and keep the line text', () => {
    const { container } = render(
        <ModLines
            lines={['15% increased Armour', '+15% of Armour', 'Adds +5 Life']}
            hangSigns
        />,
    );
    const rows = [...container.querySelectorAll('.whitespace-pre-line')];

    expect(rows.map((row) => row.textContent)).toEqual([
        '15% increased Armour',
        '+15% of Armour',
        'Adds +5 Life',
    ]);
    // Only a sign that opens the line hangs, and only in a hanging list.
    expect(rows[1].firstElementChild?.textContent).toBe('+');
    expect((rows[1].firstElementChild as HTMLElement).style.marginLeft).toBe(
        '-0.6em',
    );
    expect(rows[2].querySelector('[style*="margin-left"]')).toBeNull();
});

test('without hanging signs a leading + stays inline', () => {
    const { container } = render(<ModLines lines={['+15% of Armour']} />);

    expect(container.querySelector('[style*="margin-left"]')).toBeNull();
});

test("an item's multi-line implicit breaks where the game breaks it", () => {
    const { container } = render(
        <BulletList
            lines={[
                'Ambushing Hits with this Weapon inflict Corrupted Blood on\nHit equal to (21-37)% of Damage dealt',
            ]}
            color="#fff"
        />,
    );

    const line = within(container).getByRole('listitem');

    expect(line.className).toContain('whitespace-pre-line');
    expect(line.textContent).toContain('Corrupted Blood on\nHit');
});
