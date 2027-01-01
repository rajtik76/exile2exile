import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import PlanTools from '@/components/planner/PlanTools';

const page = vi.hoisted(() => ({ errors: {} as Record<string, string> }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<object>()),
    usePage: () => ({ props: { errors: page.errors } }),
}));

const writeText = vi.fn(() => Promise.resolve());

beforeEach(() => {
    page.errors = {};
    writeText.mockClear();
    Object.assign(navigator, { clipboard: { writeText } });
});

const button = (name: string) =>
    screen.getByRole<HTMLButtonElement>('button', { name });

test('copies the public link as an absolute URL', () => {
    render(<PlanTools slug="abc123" token="s3cr3t-token" />);

    fireEvent.click(button('Copy link'));
    expect(writeText).toHaveBeenCalledWith(
        `${window.location.origin}/build-planner/abc123`,
    );
});

test('the token opens in the window of the first save, hidden until asked for, and copies', () => {
    render(<PlanTools slug="abc123" token="s3cr3t-token" />);
    expect(screen.queryByText('s3cr3t-token')).toBeNull();

    fireEvent.click(button('Manage build'));
    screen.getByRole('dialog', { name: 'Manage build' });
    expect(screen.queryByText('s3cr3t-token')).toBeNull();

    fireEvent.click(button('Copy edit token'));
    expect(writeText).toHaveBeenCalledWith('s3cr3t-token');
    fireEvent.click(button('Show'));
    screen.getByText('s3cr3t-token');

    fireEvent.click(button('Got it'));
    expect(screen.queryByRole('dialog')).toBeNull();
});

test('deleting unfolds in the same form and takes DELETE typed in capitals', () => {
    render(<PlanTools slug="abc123" token="s3cr3t-token" />);
    expect(screen.queryByRole('button', { name: 'Delete build' })).toBeNull();
    fireEvent.click(button('Manage build'));
    fireEvent.click(button('Delete build'));
    screen.getByRole('dialog', { name: 'Manage build' });

    const input = screen.getByLabelText('Type DELETE to confirm');
    expect(button('Delete for good').disabled).toBe(true);
    fireEvent.change(input, { target: { value: 'delete' } });
    expect(button('Delete for good').disabled).toBe(true);
    fireEvent.change(input, { target: { value: 'DELETE' } });
    expect(button('Delete for good').disabled).toBe(false);

    // Enter neither deletes nor submits what is around.
    expect(fireEvent.keyDown(input, { key: 'Enter' })).toBe(false);

    fireEvent.click(button('Cancel'));
    expect(screen.queryByLabelText('Type DELETE to confirm')).toBeNull();
    screen.getByRole('dialog', { name: 'Manage build' });
});

test('a refused delete opens the form again after a reload', () => {
    page.errors = { token: 'Wrong token.' };
    render(<PlanTools slug="abc123" token="s3cr3t-token" />);

    expect(screen.getByRole('alert').textContent).toBe('Wrong token.');
});
