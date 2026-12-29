import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import type { ReportedPage } from '@/lib/errorReport';

const PAGE: ReportedPage = {
    component: 'planner/show',
    path: '/build-planner/abc',
    patch: '1.0.1.2',
};

const send = vi.fn(() => Promise.resolve(new Response()));

beforeEach(() => {
    vi.resetModules();
    send.mockClear();
    vi.stubGlobal('fetch', send);
});

afterEach(() => vi.unstubAllGlobals());

/** A fresh module each time: it remembers what the page load has sent. */
const load = () => import('@/lib/errorReport');

/** The bodies sent so far. */
const bodies = (): Record<string, unknown>[] =>
    (send.mock.calls as unknown as [string, RequestInit][]).map(
        ([, init]) => JSON.parse(String(init.body)) as Record<string, unknown>,
    );

test('an error goes out with its build, part and patch', async () => {
    const { reportError } = await load();

    reportError(PAGE, 'passive tree', new TypeError('no node'), 'at Tree');

    expect(bodies()).toEqual([
        expect.objectContaining({
            part: 'passive tree',
            message: 'TypeError: no node',
            componentStack: 'at Tree',
            ...PAGE,
        }),
    ]);
});

test('the same error goes out once, another part of it again', async () => {
    const { reportError } = await load();

    reportError(PAGE, 'passive tree', new Error('no'));
    reportError(PAGE, 'passive tree', new Error('no'));
    reportError(PAGE, 'equipment', new Error('no'));

    expect(bodies().map(({ part }) => part)).toEqual([
        'passive tree',
        'equipment',
    ]);
});

test('a page that keeps failing stops reporting', async () => {
    const { reportError } = await load();

    for (let index = 0; index < 30; index++) {
        reportError(PAGE, 'equipment', new Error(`no ${index}`));
    }

    expect(send).toHaveBeenCalledTimes(10);
});

test('texts are cut to what the server takes', async () => {
    const { reportError } = await load();
    const error = new Error('m'.repeat(5000));
    error.stack = 's'.repeat(50000);

    reportError(PAGE, 'p'.repeat(500), error, 'c'.repeat(50000));

    const [body] = bodies();

    expect(String(body.part)).toHaveLength(200);
    expect(String(body.message)).toHaveLength(1000);
    expect(String(body.stack)).toHaveLength(8000);
    expect(String(body.componentStack)).toHaveLength(8000);
});

test('a report that does not get through is let go', async () => {
    send.mockRejectedValueOnce(new Error('offline'));
    const { reportError } = await load();

    expect(() => reportError(PAGE, 'gems', 'a plain text')).not.toThrow();
    expect(bodies()[0]).toMatchObject({ message: 'a plain text', stack: null });
});

test('a page is named without its query, with the patch it is drawn on', async () => {
    const { reportedPage } = await load();
    const live = {
        component: 'planner/show',
        url: '/build-planner/abc?tab=act-2#gems',
        props: { dataVersion: '1.0.1.2', archive: null },
    };

    expect(reportedPage(live)).toEqual(PAGE);
    expect(
        reportedPage({
            ...live,
            props: { ...live.props, archive: { treePatch: '0.5.5.10' } },
        }).patch,
    ).toBe('0.5.5.10');
});

test('an error the page got over goes out, a lost connection does not', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {});
    const { reportCaught } = await load();

    reportCaught('pasting an item', new TypeError('Failed to fetch'));
    reportCaught('pasting an item', new DOMException('stop', 'AbortError'));
    expect(bodies()).toEqual([]);

    reportCaught('pasting an item', new TypeError('x is undefined'));
    expect(bodies()).toMatchObject([
        { part: 'pasting an item', message: 'TypeError: x is undefined' },
    ]);
});
