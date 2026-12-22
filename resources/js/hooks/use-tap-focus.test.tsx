import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test } from 'vitest';
import { useTapFocus } from '@/hooks/use-tap-focus';

function Probe() {
    return (
        <>
            <div onClickCapture={useTapFocus()}>
                <button type="button">
                    <span>item</span>
                </button>
            </div>
            <p>outside</p>
            <div className="game-tooltip">tooltip</div>
        </>
    );
}

test('a tapped button keeps the focus until a press outside it and its tooltip', () => {
    render(<Probe />);
    const button = screen.getByRole('button');

    // fireEvent.click moves no focus, as a tap on iOS.
    fireEvent.click(screen.getByText('item'));
    expect(document.activeElement).toBe(button);

    fireEvent.pointerDown(screen.getByText('tooltip'));
    fireEvent.pointerDown(screen.getByText('item'));
    expect(document.activeElement).toBe(button);

    fireEvent.pointerDown(screen.getByText('outside'));
    expect(document.activeElement).not.toBe(button);
});
