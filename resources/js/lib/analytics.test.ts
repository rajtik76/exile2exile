import { afterEach, expect, test, vi } from 'vitest';
import { outboundHost, track } from '@/lib/analytics';

function linkTo(href: string): HTMLElement {
    const link = document.createElement('a');
    link.href = href;
    const inner = document.createElement('span');
    link.append(inner);

    return inner;
}

afterEach(() => {
    delete window.umami;
});

test('track is a no-op without the tracker', () => {
    expect(() => track('plan-create')).not.toThrow();
});

test('track forwards the event to Umami', () => {
    const umamiTrack = vi.fn();
    window.umami = { track: umamiTrack };

    track('pob-import', { result: 'ok' });

    expect(umamiTrack).toHaveBeenCalledWith('pob-import', { result: 'ok' });
});

test('outboundHost names the host of an external link', () => {
    expect(outboundHost(linkTo('https://pobb.in/abc'))).toBe('pobb.in');
});

test('outboundHost ignores same-site, non-http and non-link targets', () => {
    expect(outboundHost(linkTo('/build-planner'))).toBeNull();
    expect(outboundHost(linkTo('mailto:someone@example.com'))).toBeNull();
    expect(outboundHost(document.createElement('div'))).toBeNull();
    expect(outboundHost(null)).toBeNull();
});
