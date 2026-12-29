import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';
import Excerpt from '@/components/planner/Excerpt';

/** jsdom lays nothing out, so the text is given its height. */
function show(height: number): void {
    vi.spyOn(HTMLElement.prototype, 'offsetHeight', 'get').mockReturnValue(
        height,
    );
    render(
        <div style={{ lineHeight: '20px' }}>
            <Excerpt>Stay behind them.</Excerpt>
        </div>,
    );
}

afterEach(() => vi.restoreAllMocks());

test('a long text unfolds in its place and folds again', () => {
    show(400);

    fireEvent.click(screen.getByRole('button', { name: 'Show more' }));
    fireEvent.click(screen.getByRole('button', { name: 'Show less' }));
    screen.getByRole('button', { name: 'Show more' });
});

test('a short one is just there', () => {
    show(140);

    screen.getByText('Stay behind them.');
    expect(screen.queryByRole('button')).toBeNull();
});
