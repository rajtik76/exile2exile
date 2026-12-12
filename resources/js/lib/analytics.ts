/**
 * Custom Umami events. Each call is a no-op when the tracker is missing (local dev,
 * the stats page, an ad blocker), so callers never guard it. Event data carries only
 * coarse labels, never slugs, tokens or build content.
 */
type EventData = Record<string, string>;

declare global {
    interface Window {
        umami?: { track: (event: string, data?: EventData) => void };
    }
}

export function track(event: string, data?: EventData): void {
    if (typeof window === 'undefined') {
        return;
    }

    window.umami?.track(event, data);
}

/**
 * Host of the link a click landed on, or null when it stays on this site or is
 * not an http(s) link.
 */
export function outboundHost(target: EventTarget | null): string | null {
    if (!(target instanceof Element)) {
        return null;
    }

    const link = target.closest('a[href]');

    if (!(link instanceof HTMLAnchorElement)) {
        return null;
    }

    const url = new URL(link.href, window.location.href);

    if (!url.protocol.startsWith('http') || url.host === window.location.host) {
        return null;
    }

    return url.host;
}

/**
 * One document-level listener records every click (middle click included) on a
 * link that leaves the site, so individual links need no wiring.
 */
export function trackOutboundLinks(): void {
    if (typeof document === 'undefined') {
        return;
    }

    const record = (event: MouseEvent): void => {
        const host = outboundHost(event.target);

        if (host !== null) {
            track('outbound-link', { host });
        }
    };

    document.addEventListener('click', record, { capture: true });
    document.addEventListener('auxclick', record, { capture: true });
}
