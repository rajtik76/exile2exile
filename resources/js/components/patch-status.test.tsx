import { act, render, screen } from '@testing-library/react';
import { hydrateRoot } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import { beforeEach, expect, test, vi } from 'vitest';

const page = { props: {} as Record<string, unknown> };

vi.mock('@inertiajs/react', () => ({
    usePage: () => page,
    usePoll: vi.fn(),
}));

import { PatchStatusPanel, PatchStatusWidget } from './patch-status';

const PATCH = {
    version: '0.5.5.10',
    releasedAt: '2026-07-07T12:00:00Z',
    checkedAt: '2026-07-10T11:58:00Z',
};

beforeEach(() => {
    page.props = {};
});

test('the footer widget shows the latest patch and flags stale data', () => {
    page.props = { patch: PATCH, dataVersion: '0.5.5.4.2' };

    render(<PatchStatusWidget />);

    expect(screen.getByText('0.5.5.10')).toBeTruthy();
    expect(screen.getByText('0.5.5.4.2')).toBeTruthy();
    expect(screen.getByText('Behind the game')).toBeTruthy();
});

test('the footer widget flags data built from the latest patch as in step', () => {
    page.props = { patch: PATCH, dataVersion: PATCH.version };

    render(<PatchStatusWidget />);

    expect(screen.getByText('In step')).toBeTruthy();
});

test('the footer widget leaves the data unflagged when its version is unknown', () => {
    page.props = { patch: PATCH };

    render(<PatchStatusWidget />);

    expect(screen.getByText('-')).toBeTruthy();
    expect(screen.queryByText('Behind the game')).toBeNull();
    expect(screen.queryByText('In step')).toBeNull();
});

test('the footer widget stays up before the first patch poll', () => {
    page.props = { dataVersion: '0.5.5.4.2' };

    render(<PatchStatusWidget />);

    expect(screen.getByText('not checked yet')).toBeTruthy();
    expect(screen.getByText('0.5.5.4.2')).toBeTruthy();
    // Nothing to compare the data with yet, so it carries no flag.
    expect(screen.queryByText('Behind the game')).toBeNull();
    expect(screen.queryByText('In step')).toBeNull();
});

test('the footer widget shows dashes when both versions are unknown', () => {
    render(<PatchStatusWidget />);

    expect(screen.getAllByText('-')).toHaveLength(2);
});

test('the status strip renders nothing before the first patch poll', () => {
    page.props = { dataVersion: '0.5.5.4.2' };

    const { container } = render(<PatchStatusPanel />);

    expect(container.firstChild).toBeNull();
});

test('the footer widget says how far the refresh of the data is, only while there is one', () => {
    page.props = { patch: PATCH, dataVersion: PATCH.version };
    const { unmount } = render(<PatchStatusWidget />);
    expect(screen.queryByRole('status')).toBeNull();
    unmount();

    page.props.dataProgress = {
        phase: 'extracting',
        since: new Date(Date.now() - 3 * 60_000).toISOString(),
        nextAt: null,
    };
    render(<PatchStatusWidget />);
    expect(screen.getByRole('status').textContent).toBe(
        'Extracting game data· 3m',
    );
});

test('the footer widget links the release the site runs, where it is known', () => {
    const { unmount } = render(<PatchStatusWidget />);
    expect(screen.queryByText(/Site version/)).toBeNull();
    unmount();

    const url = 'https://github.com/owner/site/releases/tag/v1.23.0';
    page.props = { siteRelease: { label: 'v1.23.0', url } };
    render(<PatchStatusWidget />);

    expect(
        screen.getByRole('link', { name: 'v1.23.0' }).getAttribute('href'),
    ).toBe(url);
});

test('hydrating a server render from an earlier minute corrects its times without a mismatch', async () => {
    page.props = {
        patch: PATCH,
        dataVersion: PATCH.version,
        renderedAt: '2026-07-10T12:00:00Z',
    };
    const surfaces = (
        <>
            <PatchStatusWidget />
            <PatchStatusPanel />
        </>
    );
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime('2026-07-10T12:00:00Z');
    const container = document.createElement('div');
    container.innerHTML = renderToString(surfaces);
    expect(container.textContent).toContain('checked 2m ago');
    vi.setSystemTime('2026-07-10T12:05:00Z');
    const onRecoverableError = vi.fn();
    const consoleError = vi
        .spyOn(console, 'error')
        .mockImplementation(() => {});

    const root = await act(() =>
        hydrateRoot(container, surfaces, { onRecoverableError }),
    );

    expect(container.textContent).toContain('checked 7m ago');
    expect(onRecoverableError).not.toHaveBeenCalled();
    expect(consoleError).not.toHaveBeenCalled();
    expect(
        container.querySelector(
            `[title="${new Date(PATCH.checkedAt).toLocaleString()}"]`,
        ),
    ).not.toBeNull();

    act(() => root.unmount());
    consoleError.mockRestore();
    vi.useRealTimers();
});
