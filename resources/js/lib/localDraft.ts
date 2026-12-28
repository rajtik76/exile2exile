/**
 * An editor's autosaved draft in localStorage. Every failure is swallowed: a draft
 * is a convenience, so a full quota, private mode or a hand-edited value never
 * breaks the editor - a value that won't parse reads back as no draft.
 */

/**
 * What opening an editor does with the draft it finds: puts it back, asks the author
 * which version to keep, or drops it for holding nothing the saved copy lacks.
 */
export type DraftStanding = 'restore' | 'ask' | 'drop';

/**
 * A draft made from an older saved version is never put back without asking. One written
 * before drafts carried their version (`basedOn` undefined) may be such a draft, so it
 * asks too. Nothing is saved yet on a new build (`savedVersion` null): its draft is all
 * there is.
 */
export function draftStanding(
    basedOn: string | null | undefined,
    savedVersion: string | null,
    sameAsSaved: boolean,
): DraftStanding {
    if (sameAsSaved) {
        return 'drop';
    }

    return savedVersion === null || basedOn === savedVersion
        ? 'restore'
        : 'ask';
}

/** The shape of a draft's `basedOn`, absent in drafts written before it existed. */
export function isBasedOn(value: unknown): value is string | null | undefined {
    return value === undefined || value === null || typeof value === 'string';
}

/** Whether two values are the same JSON, which is what a draft and a save keep of them. */
export function sameJson(a: unknown, b: unknown): boolean {
    return a === b || JSON.stringify(a) === JSON.stringify(b);
}

/** The editor page a save leads to. */
export interface SavedPage {
    props: Record<string, unknown>;
}

/** The version a save has just stored, as the page it led to names it. */
export function savedVersionOf({ props }: SavedPage): string | null {
    return typeof props.savedVersion === 'string' ? props.savedVersion : null;
}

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
