import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { BudgetBar, SearchBox, TreeTools } from './treeControls';

test('SearchBox reports typing, submits on Enter and clears itself', function () {
    const onValue = vi.fn();
    const onSubmit = vi.fn();

    render(
        <SearchBox
            value="life"
            onValue={onValue}
            onSubmit={onSubmit}
            matchCount={2}
        />,
    );

    const input = screen.getByLabelText('Search passive nodes by name or stat');

    fireEvent.change(input, { target: { value: 'lifer' } });
    expect(onValue).toHaveBeenCalledWith('lifer');

    fireEvent.keyDown(input, { key: 'Enter' });
    expect(onSubmit).toHaveBeenCalledTimes(1);

    // A non-Enter key never submits.
    fireEvent.keyDown(input, { key: 'a' });
    expect(onSubmit).toHaveBeenCalledTimes(1);

    fireEvent.click(screen.getByLabelText('Clear search'));
    expect(onValue).toHaveBeenCalledWith('');
});

test('SearchBox pluralises the match count and hides it with Clear when empty', function () {
    const { rerender } = render(
        <SearchBox
            value=""
            onValue={() => {}}
            onSubmit={() => {}}
            matchCount={1}
        />,
    );

    expect(screen.queryByText('hit')).toBeNull();
    expect(screen.queryByLabelText('Clear search')).toBeNull();

    rerender(
        <SearchBox
            value="x"
            onValue={() => {}}
            onSubmit={() => {}}
            matchCount={1}
        />,
    );
    expect(screen.getByText('hit')).toBeTruthy();

    rerender(
        <SearchBox
            value="x"
            onValue={() => {}}
            onSubmit={() => {}}
            matchCount={3}
        />,
    );

    expect(screen.getByText('hits')).toBeTruthy();
    expect(screen.getByLabelText('Clear search')).toBeTruthy();
});

test('SearchBox opens and closes the syntax hint on a press', function () {
    render(
        <SearchBox
            value=""
            onValue={() => {}}
            onSubmit={() => {}}
            matchCount={0}
        />,
    );

    const hint = screen.getByLabelText('Search syntax');

    expect(screen.queryByText('ailment|channelling')).toBeNull();

    // The whole press, not just the click: the tooltip primitive closes on
    // pointerdown, which a click-only test never fires.
    press(hint);

    expect(screen.getByText('ailment|channelling')).toBeTruthy();
    expect(screen.getByText('^Life')).toBeTruthy();

    press(hint);

    expect(screen.queryByText('ailment|channelling')).toBeNull();
});

test('the syntax hint answers the keyboard and ignores non-primary buttons', function () {
    render(
        <SearchBox
            value=""
            onValue={() => {}}
            onSubmit={() => {}}
            matchCount={0}
        />,
    );

    const hint = screen.getByLabelText('Search syntax');

    // Enter and Space arrive as a click with no button press behind them.
    fireEvent.click(hint, { detail: 0 });
    expect(screen.getByText('^Life')).toBeTruthy();

    fireEvent.click(hint, { detail: 0 });
    expect(screen.queryByText('^Life')).toBeNull();

    // A right-click opens the context menu, not the panel.
    fireEvent.pointerDown(hint, { button: 2 });
    expect(screen.queryByText('^Life')).toBeNull();
});

/**
 * One full pointer press, in the order a browser fires it. `detail` counts the
 * clicks behind the event, and jsdom leaves it at 0 - the value a browser only
 * uses for keyboard activation.
 */
function press(element: HTMLElement) {
    fireEvent.pointerDown(element, { button: 0 });
    fireEvent.pointerUp(element, { button: 0 });
    fireEvent.click(element, { detail: 1 });
}

test('BudgetBar picks the paint mode while editing', function () {
    const onMode = vi.fn();

    render(
        <BudgetBar
            mode={0}
            onMode={onMode}
            basic={12}
            basicLimit={123}
            weaponSets={{ used: { 1: 3, 2: 0 }, limit: 24 }}
            ascendancy={{ used: 4, limit: 8 }}
        />,
    );

    const radios = screen.getAllByRole('radio');

    // Main + set I + set II; the active segment is checked.
    expect(radios).toHaveLength(3);
    expect(radios[0].getAttribute('aria-checked')).toBe('true');

    fireEvent.click(radios[1]);
    expect(onMode).toHaveBeenCalledWith(1);

    // Every budget reads out used/limit; ascendancy is a static count.
    expect(screen.getByText('12/123')).toBeTruthy();
    expect(screen.getByText('3/24')).toBeTruthy();
    expect(screen.getByText('4/8')).toBeTruthy();
    expect(screen.getByLabelText('Ascendancy points')).toBeTruthy();
});

test('BudgetBar adds a set III segment when the build has a third weapon set', function () {
    const onMode = vi.fn();

    render(
        <BudgetBar
            mode={3}
            onMode={onMode}
            basic={12}
            basicLimit={123}
            weaponSets={{ used: { 1: 0, 2: 0, 3: 5 }, limit: 30 }}
            ascendancy={null}
        />,
    );

    const radios = screen.getAllByRole('radio');

    expect(radios).toHaveLength(4);
    expect(radios[3].textContent).toContain('III');
    expect(radios[3].getAttribute('aria-checked')).toBe('true');
    expect(screen.getByText('5/30')).toBeTruthy();
});

test('BudgetBar reads out without buttons when read-only, hiding unused sections', function () {
    render(
        <BudgetBar
            mode={0}
            onMode={null}
            basic={40}
            basicLimit={123}
            weaponSets={null}
            ascendancy={null}
        />,
    );

    expect(screen.queryAllByRole('radio')).toHaveLength(0);
    expect(screen.getByText('40/123')).toBeTruthy();
    expect(screen.queryByLabelText('Ascendancy points')).toBeNull();
});

test('TreeTools clears on click, and only what there is to clear', function () {
    const onClear = vi.fn();
    const tools = {
        onZoomIn: () => {},
        onZoomOut: () => {},
        fullscreen: false,
        onToggleFullscreen: () => {},
    };
    const { rerender } = render(
        <TreeTools {...tools} clear={{ label: 'Clear the build', onClear }} />,
    );
    fireEvent.click(screen.getByLabelText('Clear the build'));
    expect(onClear).toHaveBeenCalledTimes(1);

    rerender(<TreeTools {...tools} />);
    expect(screen.queryByLabelText('Clear the build')).toBeNull();
});

test('TreeTools zooms and toggles fullscreen', function () {
    const onZoomIn = vi.fn();
    const onZoomOut = vi.fn();
    const onToggleFullscreen = vi.fn();

    const { rerender } = render(
        <TreeTools
            onZoomIn={onZoomIn}
            onZoomOut={onZoomOut}
            fullscreen={false}
            onToggleFullscreen={onToggleFullscreen}
        />,
    );

    fireEvent.click(screen.getByLabelText('Zoom in'));
    fireEvent.click(screen.getByLabelText('Zoom out'));
    fireEvent.click(screen.getByLabelText('Fullscreen'));

    expect(onZoomIn).toHaveBeenCalledTimes(1);
    expect(onZoomOut).toHaveBeenCalledTimes(1);
    expect(onToggleFullscreen).toHaveBeenCalledTimes(1);

    rerender(
        <TreeTools
            onZoomIn={onZoomIn}
            onZoomOut={onZoomOut}
            fullscreen
            onToggleFullscreen={onToggleFullscreen}
        />,
    );

    expect(screen.getByLabelText('Exit fullscreen')).toBeTruthy();
});
