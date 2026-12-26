import { router } from '@inertiajs/react';
import { fireEvent, render, screen } from '@testing-library/react';
import { renderToString } from 'react-dom/server';
import { beforeEach, expect, test, vi } from 'vitest';
import PobImportBar from '@/components/landing/PobImportBar';
import { takePobCode } from '@/lib/pobCode';

vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn() } }));

beforeEach(() => vi.mocked(router.visit).mockClear());

function submit(code: string): void {
    fireEvent.change(screen.getByRole('textbox'), { target: { value: code } });
    fireEvent.click(screen.getByRole('button', { name: 'Import build' }));
}

test('takes a link to the build planner', () => {
    render(<PobImportBar />);
    submit('https://pobb.in/abc');

    expect(router.visit).toHaveBeenCalledWith('/build-planner');
    expect(takePobCode()).toBe('https://pobb.in/abc');
});

test('text that is no build stays here with an error', () => {
    render(<PobImportBar />);
    submit('my build');

    expect(router.visit).not.toHaveBeenCalled();
    screen.getByRole('alert');
});

test('cannot be submitted before the page is interactive', () => {
    const html = renderToString(<PobImportBar />);

    expect(html).toMatch(/<button[^>]* disabled=""/);
});
