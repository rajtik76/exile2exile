import { removeStored } from '@/lib/browserStorage';

/**
 * The draft a first save is made of has to go once it is saved. The page that sent the save
 * may not live to see it: after a deploy the server answers with a full reload, which runs
 * none of its callbacks. So the draft's key is noted for the page that comes after it. Per
 * tab, as another one may be saving a build of its own.
 */
const NOTE = 'saving-draft';

/** Notes the draft about to be saved, or that what is being saved has none. */
export function noteSavingDraft(draftKey: string | null): void {
    try {
        if (draftKey === null) {
            window.sessionStorage.removeItem(NOTE);
        } else {
            window.sessionStorage.setItem(NOTE, draftKey);
        }
    } catch {
        // Without the storage the page that sent the save still drops the draft itself.
    }
}

/** Drops the noted draft; for the page a first save has led to. */
export function dropSavedDraft(): void {
    try {
        const draftKey = window.sessionStorage.getItem(NOTE);

        if (draftKey !== null) {
            window.sessionStorage.removeItem(NOTE);
            removeStored(draftKey);
        }
    } catch {
        // As above.
    }
}
