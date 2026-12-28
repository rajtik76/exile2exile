import { useSyncExternalStore } from 'react';
import { readStored, writeStored } from '@/lib/browserStorage';
import { NEWS } from '@/lib/news';
import type { NewsEntry } from '@/lib/news';

const CLOSED_KEY = 'news-closed';
const ANNOUNCED_FOR_MS = 30 * 24 * 60 * 60 * 1000;

const listeners = new Set<() => void>();
// Holds for the visit where the browser refuses to store it.
let closedNow: string | null = null;

/** The newest entry as long as it is news to this browser: 30 days, or until it is closed. */
function announced(): NewsEntry | null {
    const [newest] = NEWS;

    if (
        !newest?.notice ||
        Date.now() >= Date.parse(newest.date) + ANNOUNCED_FOR_MS ||
        closedNow === newest.id ||
        readStored(CLOSED_KEY) === newest.id
    ) {
        return null;
    }

    return newest;
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

/** The entry to announce. Null on the server, which cannot know what a browser has closed. */
export function useNewsNotice(): NewsEntry | null {
    return useSyncExternalStore(subscribe, announced, () => null);
}

/** Closes the notice of the newest entry in this browser for good. */
export function closeNewsNotice(): void {
    const entry = announced();

    if (entry === null) {
        return;
    }

    closedNow = entry.id;
    writeStored(CLOSED_KEY, entry.id);
    listeners.forEach((listener) => listener());
}
