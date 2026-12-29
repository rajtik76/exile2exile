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

test('the token shows and copies only when asked for', () => {
    render(<PlanTools slug="abc123" token="s3cr3t-token" />);
    expect(screen.queryByText('s3cr3t-token')).toBeNull();

    fireEvent.click(button('Show token'));
    screen.getByText('s3cr3t-token');
    fireEvent.click(button('Copy edit token'));
    expect(writeText).toHaveBeenCalledWith('s3cr3t-token');
});

test('deleting takes the token, which can be read back, and a final confirm', () => {
    render(<PlanTools slug="abc123" token="s3cr3t-token" />);
    fireEvent.click(button('Delete build'));

    const input = screen.getByPlaceholderText<HTMLInputElement>('Edit token…');
    expect(button('Delete for good').disabled).toBe(true);
    fireEvent.change(input, { target: { value: 's3cr3t-token' } });
    expect(button('Delete for good').disabled).toBe(false);

    expect(input.type).toBe('password');
    fireEvent.click(button('Show'));
    expect(input.type).toBe('text');

    const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false);
    fireEvent.click(button('Delete for good'));
    expect(confirm).toHaveBeenCalledOnce();
    confirm.mockRestore();

    fireEvent.click(button('Cancel'));
    expect(screen.queryByRole('alertdialog')).toBeNull();
});

test('a refused token opens the dialog again after a reload', () => {
    page.errors = { token: 'Wrong token.' };
    render(<PlanTools slug="abc123" token="s3cr3t-token" />);

    expect(screen.getByRole('alert').textContent).toBe('Wrong token.');
});

test('another tool stands beside the link', () => {
    render(
        <PlanTools slug="abc123" token="s3cr3t-token">
            <button type="button">Export to PoB</button>
        </PlanTools>,
    );

    expect(
        screen.getAllByRole('button').map((tool) => tool.textContent),
    ).toEqual(['Copy link', 'Export to PoB', 'Show token', 'Delete build']);
});
