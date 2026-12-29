import { fireEvent, render, screen, within } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';
import PublicLayout from '@/layouts/public-layout';

const page = vi.hoisted(() => ({ url: '/', component: 'welcome', props: {} }));

vi.mock('@inertiajs/react', () => ({
    Link: ({ children, ...props }: React.ComponentProps<'a'>) => (
        <a {...props}>{children}</a>
    ),
    router: { on: () => () => {} },
    usePage: () => page,
}));
vi.mock('@/components/patch-status', () => ({ PatchStatusWidget: () => null }));

const nav = () =>
    within(screen.getAllByRole('navigation', { name: 'Main' })[0]);
const current = () =>
    nav()
        .getAllByRole('link')
        .filter((link) => link.hasAttribute('aria-current'))
        .map((link) => link.textContent);

beforeEach(() => {
    page.url = '/';
});

test.each([
    ['/', []],
    ['/tree?from=abc', ['Tree']],
    ['/t/abc123/edit', ['Tree']],
    ['/build-planner/abc123', ['Builds']],
    ['/patch-webhook', ['Patches']],
    ['/terms', []],
])('the masthead marks the section of %s', (url, marked) => {
    page.url = url;
    render(<PublicLayout>page</PublicLayout>);
    expect(current()).toEqual(marked);
});

test('the GitHub menu closes by Escape and by a press elsewhere', () => {
    render(<PublicLayout>page</PublicLayout>);
    const toggle = nav().getByRole('button', { name: 'GitHub' });

    for (const close of [
        () => fireEvent.keyDown(document.body, { key: 'Escape' }),
        () => fireEvent.pointerDown(screen.getByText('page')),
    ]) {
        fireEvent.click(toggle);
        nav().getByRole('link', { name: /poe2-toolkit/ });
        close();
        expect(nav().queryByRole('link', { name: /poe2-toolkit/ })).toBeNull();
    }
});
