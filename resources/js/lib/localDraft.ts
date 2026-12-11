/**
 * An editor's autosaved draft in localStorage. Every failure is swallowed: a draft
 * is a convenience, so a full quota, private mode or a hand-edited value never
 * breaks the editor - a value that won't parse reads back as no draft.
 */

/** The parsed value under `key`, or null when there is none or it won't parse. */
export function readDraft(key: string): unknown {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const raw = window.localStorage.getItem(key);

        return raw ? (JSON.parse(raw) as unknown) : null;
    } catch {
        return null;
    }
}

export function writeDraft(key: string, value: unknown): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Quota or private-mode failures are non-fatal.
    }
}

export function removeDraft(key: string): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.removeItem(key);
    } catch {
        // Ignore - see writeDraft.
    }
}
