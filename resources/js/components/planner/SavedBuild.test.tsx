import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import SavedBuild from '@/components/planner/SavedBuild';

const page = vi.hoisted(() => ({ flash: {} as Record<string, unknown> }));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<object>()),
    usePage: () => ({ props: {}, flash: page.flash }),
}));

const show = () =>
    render(
        <SavedBuild
            publicUrl="/build-planner/abc123"
            editUrl="/build-planner/abc123/edit"
            token="s3cr3t-token"
        />,
    );

beforeEach(() => {
    page.flash = { planCreated: true };
});

test('the first save hands over the links and the token, masked at first', () => {
    show();
    screen.getByText(`${window.location.origin}/build-planner/abc123`);
    screen.getByText(`${window.location.origin}/build-planner/abc123/edit`);
    expect(screen.queryByText('s3cr3t-token')).toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'Show' }));
    screen.getByText('s3cr3t-token');
});

test('only an answer closes it', () => {
    show();
    fireEvent.keyDown(document, { key: 'Escape' });
    fireEvent.click(screen.getByRole('dialog').parentElement!.parentElement!);
    screen.getByRole('dialog');

    fireEvent.click(screen.getByRole('button', { name: 'Got it' }));
    expect(screen.queryByRole('dialog')).toBeNull();
});

test('nothing shows on any other visit', () => {
    page.flash = {};
    show();
    expect(screen.queryByRole('dialog')).toBeNull();
});
