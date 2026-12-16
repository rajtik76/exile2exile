import { xsrfToken } from '@/lib/csrf';
import type { ReferenceMap } from '@/lib/planReferences';
import { resolve as resolveReferencesRoute } from '@/routes/planner/references';

/**
 * Resolve references (type + id) to their display data through the GGPK-backed
 * reference endpoint, the same source the reference picker uses. An unknown id is
 * missing from the map; a failed request gives an empty one.
 */
export function fetchReferences(
    refs: Array<{ type: string; id: string }>,
): Promise<ReferenceMap> {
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
                : { references: {} },
        )
        .then((body) => body.references ?? {})
        .catch(() => ({}));
}
