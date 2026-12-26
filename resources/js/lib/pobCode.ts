/**
 * A Path of Building export as a visitor pastes it, and its way from the landing to
 * the build planner. Only the shape is checked here; the server decides whether a
 * code decodes.
 */
const POBBIN_LINK = /^https?:\/\/(?:www\.)?pobb\.in\/[\w-]+\/?$/i;
// PoB codes are URL-safe base64; anything shorter than this can't be a real build.
const PLAUSIBLE_CODE = /^[A-Za-z0-9\-_+/=\s]{40,}$/;

const HANDOFF_KEY = 'pob-import';

export function isPobbinLink(value: string): boolean {
    return POBBIN_LINK.test(value.trim());
}

export function looksImportable(value: string): boolean {
    return isPobbinLink(value) || PLAUSIBLE_CODE.test(value.trim());
}

/** Leave a code for the build planner to import once it opens. */
export function handOffPobCode(code: string): void {
    try {
        window.sessionStorage.setItem(HANDOFF_KEY, code.trim());
    } catch {
        // Storage may be blocked: the planner then opens without the code.
    }
}

/** The code left for the planner, removed as it is read, or null. */
export function takePobCode(): string | null {
    try {
        const code = window.sessionStorage.getItem(HANDOFF_KEY);
        window.sessionStorage.removeItem(HANDOFF_KEY);

        return code;
    } catch {
        return null;
    }
}
