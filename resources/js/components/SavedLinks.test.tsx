import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import SavedLinks from '@/components/SavedLinks';

const page = vi.hoisted(() => ({ flash: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<object>()),
    usePage: () => ({ props: {}, flash: page.flash }),
}));

const links = () => (
    <SavedLinks
        noun="build"
        publicUrl="/build-planner/abc123"
        editUrl="/build-planner/abc123/edit"
        token="s3cr3t-token"
    />
);

const show = () => render(links());

beforeEach(() => {
    page.flash = { firstSave: true };
});

test('the first save hands over the links and the token, masked at first', () => {
    show();
    screen.getByText(`${window.location.host}/build-planner/abc123`);
    screen.getByText(`${window.location.host}/build-planner/abc123/edit`);
    expect(screen.queryByText('s3cr3t-token')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Show' }));
    screen.getByText('s3cr3t-token');
});

test('a link is copied whole and the token as it is', () => {
    const writeText = vi.fn(() => Promise.resolve());
    Object.assign(navigator, { clipboard: { writeText } });
    show();

    fireEvent.click(screen.getByRole('button', { name: 'Copy edit link' }));
    expect(writeText).toHaveBeenLastCalledWith(
        `${window.location.origin}/build-planner/abc123/edit`,
    );
    fireEvent.click(screen.getByRole('button', { name: 'Copy edit token' }));
    expect(writeText).toHaveBeenLastCalledWith('s3cr3t-token');
});

test('only an answer closes it', () => {
    show();
    fireEvent.keyDown(document, { key: 'Escape' });
    fireEvent.click(screen.getByRole('dialog').parentElement!.parentElement!);
    screen.getByRole('dialog');

    fireEvent.click(screen.getByRole('button', { name: 'Got it' }));
    expect(screen.queryByRole('dialog')).toBeNull();
});

test('it stays open when a later response comes without the flash, until answered', () => {
    const { rerender } = show();

    page.flash = {};
    rerender(links());
    fireEvent.click(screen.getByRole('button', { name: 'Got it' }));
    expect(screen.queryByRole('dialog')).toBeNull();

    rerender(links());
    expect(screen.queryByRole('dialog')).toBeNull();
});

test('it opens when the flash comes to a page already open', () => {
    page.flash = {};
    const { rerender } = show();

    page.flash = { firstSave: true };
    rerender(links());
    screen.getByRole('dialog');
});

test('nothing shows on any other visit', () => {
    page.flash = {};
    show();
    expect(screen.queryByRole('dialog')).toBeNull();
});

test('copies without the clipboard API, which insecure origins lack', async () => {
    Object.assign(navigator, { clipboard: undefined });
    const execCommand = vi.fn(() => true);
    document.execCommand = execCommand as never;
    show();

    const button = screen.getByRole('button', { name: 'Copy public link' });
    fireEvent.click(button);
    expect(execCommand).toHaveBeenCalledWith('copy');
    expect(button.textContent).toBe('Copied');
});
