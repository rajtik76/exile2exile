import { createContext } from 'react';
import { isRecord } from '@/lib/guards';
import { store } from '@/routes/client-errors';

/** The page an error is reported from. */
export interface ReportedPage {
    /** Inertia's name of it; null outside of any page. */
    component: string | null;
    /** Its address without the query, which can carry what the visitor typed. */
    path: string | null;
    /** The game patch whose data it draws. */
    patch: string | null;
}

export const ReportedPageContext = createContext<ReportedPage>({
    component: null,
    path: null,
    patch: null,
});

/** An older era's build is drawn on the data of its own patch, any other page on the live one. */
export function reportedPage({
    component,
    url,
    props,
}: {
    component: string;
    url: string;
    props: Record<string, unknown>;
}): ReportedPage {
    const patch = isRecord(props.archive)
        ? props.archive.treePatch
        : props.dataVersion;

    return {
        component,
        path: url.split(/[?#]/)[0],
        patch: typeof patch === 'string' ? patch : null,
    };
}

/** Most reports one page load sends: a page that keeps failing says nothing new. */
const MAX_REPORTS = 10;

/** Longest texts sent. Mirrors StoreClientErrorRequest. */
const MAX_PART = 200;
const MAX_MESSAGE = 1000;
const MAX_STACK = 8000;

const reported = new Set<string>();

/** Sends an error of drawing `part` to the server's error tracker, the same one once. */
export function reportError(
    page: ReportedPage,
    part: string,
    error: unknown,
    componentStack: string | null = null,
): void {
    if (typeof window === 'undefined') {
        return;
    }

    const path = page.path ?? window.location.pathname;
    const message =
        (error instanceof Error
            ? `${error.name}: ${error.message}`
            : String(error)) || 'Unknown error';
    const key = `${path}|${part}|${message}`;

    if (reported.has(key) || reported.size >= MAX_REPORTS) {
        return;
    }

    reported.add(key);

    const stack = error instanceof Error ? error.stack : undefined;

    fetch(store.url(), {
        method: 'POST',
        keepalive: true,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
        },
        body: JSON.stringify({
            part: part.slice(0, MAX_PART),
            message: message.slice(0, MAX_MESSAGE),
            stack: stack?.slice(0, MAX_STACK) ?? null,
            componentStack: componentStack?.slice(0, MAX_STACK) ?? null,
            component: page.component,
            path,
            patch: page.patch,
        }),
    }).catch(() => {
        // Nowhere left to say it: the console has the error already.
    });
}

/** What `fetch` rejects with when there is no connection, as the browsers word it. */
const NO_CONNECTION =
    /failed to fetch|networkerror|load failed|network connection/i;

/**
 * Reports an error the page got over by itself: the visitor sees less, or a message, and
 * nobody would know why. A lost connection or a cancelled request is no fault of the site.
 */
export function reportCaught(part: string, error: unknown): void {
    console.error(error);

    // An abort is a DOMException, not everywhere an Error.
    const { name, message } = isRecord(error)
        ? { name: String(error.name), message: String(error.message) }
        : { name: '', message: '' };

    if (name === 'AbortError' || NO_CONNECTION.test(message)) {
        return;
    }

    reportError({ component: null, path: null, patch: null }, part, error);
}
