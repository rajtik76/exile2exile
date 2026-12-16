import { xsrfToken } from '@/lib/csrf';
import type { ReferenceMap } from '@/lib/planReferences';
import { resolve as resolveReferencesRoute } from '@/routes/planner/references';

/**
 * Resolve references (type + id) to their display data through the GGPK-backed
 * reference endpoint, the same source the reference picker uses. An unknown id is
 * missing from the map; a failed request gives null, so a caller can ask again.
 */
export function fetchReferences(
    refs: Array<{ type: string; id: string }>,
): Promise<ReferenceMap | null> {
    return fetch(resolveReferencesRoute.url(), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        credentials: 'same-origin',
        body: JSON.stringify({ refs }),
    })
        .then((response) =>
            response.ok
                ? (response.json() as Promise<{ references?: ReferenceMap }>)
                : null,
        )
        .then((body) => (body ? (body.references ?? {}) : null))
        .catch(() => null);
}
