import { xsrfToken } from '@/lib/csrf';

/** What to export: a saved build by its address, or what an editor holds as the body. */
export interface PobExportSource {
    url: string;
    body?: unknown;
}

export interface PobExport {
    code: string;
    /** What Path of Building gets otherwise than it is here, each a sentence. */
    leftOut: string[];
}

const UNREACHABLE = 'The export could not be reached. Try again.';
const FAILED = 'The export did not work. Try again.';

/** The first message of a refused request (Laravel's 422), which says what to mend. */
async function refusal(response: Response): Promise<string> {
    const body = (await response.json().catch(() => ({}))) as {
        errors?: Record<string, string[]>;
    };

    return Object.values(body.errors ?? {})[0]?.[0] ?? FAILED;
}

/**
 * Asks the server for the Path of Building code.
 *
 * @throws Error with a message for the reader
 */
export async function requestPobExport(
    { url, body }: PobExportSource,
    signal: AbortSignal,
): Promise<PobExport> {
    const response = await fetch(url, {
        method: body === undefined ? 'GET' : 'POST',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(body !== undefined && {
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            }),
        },
        credentials: 'same-origin',
        signal,
        body: body === undefined ? undefined : JSON.stringify(body),
    }).catch(() => {
        throw new Error(UNREACHABLE);
    });

    if (response.status === 422) {
        throw new Error(await refusal(response));
    }

    if (!response.ok) {
        throw new Error(FAILED);
    }

    return (await response.json()) as PobExport;
}
