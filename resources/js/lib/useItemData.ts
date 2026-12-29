import { useCallback, useEffect, useState } from 'react';
import { useRequestOnce } from '@/hooks/use-request-once';
import { xsrfToken } from '@/lib/csrf';
import type { ModInfo, ModMap } from '@/lib/modLines';
import { namedByItems, treeItems } from '@/lib/planItems';
import { refKey } from '@/lib/planReferences';
import type {
    PlanReference,
    ReferenceMap,
    RefType,
} from '@/lib/planReferences';
import { resolve as resolveModsRoute } from '@/routes/planner/mods';
import { resolve as resolveReferencesRoute } from '@/routes/planner/references';
import type { TreeAllocation } from '@/types/tree';

/** A JSON answer to a JSON request; rejects for any but a successful one. */
async function postJson<T>(url: string, body: unknown): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    return response.json() as Promise<T>;
}

/**
 * What the item editor shows its items by: the references (a base's icon, a gem's tooltip)
 * and the mods (tier line, ranges, type) by id. Display-only data, never persisted: a
 * stored item holds the ids and the rolled values alone. The maps start from what the
 * server resolved for the page; a picker adds what it picks, and what a draft brings is
 * asked for once by the `resolve` functions.
 */
export function useItemData(
    references: ReferenceMap = {},
    mods: ModMap = {},
): {
    refMap: ReferenceMap;
    modMap: ModMap;
    addReference: (reference: PlanReference) => void;
    addMod: (mod: ModInfo) => void;
    /** Ask for the references not in the map yet. A new function once it changed, for effects. */
    resolveReferences: (
        tokens: readonly { type: RefType; id: string }[],
    ) => void;
    /** The same for mods. */
    resolveMods: (ids: readonly string[]) => void;
    /** Start again from another page's maps. */
    reset: (references: ReferenceMap, mods: ModMap) => void;
} {
    const [refMap, setRefMap] = useState<ReferenceMap>(() => ({
        ...references,
    }));
    const [modMap, setModMap] = useState<ModMap>(() => ({ ...mods }));
    const { request: requestReferences, forget: forgetReferences } =
        useRequestOnce();
    const { request: requestMods, forget: forgetMods } = useRequestOnce();

    const addReference = useCallback((reference: PlanReference): void => {
        setRefMap((previous) => {
            const key = refKey(reference.type, reference.id);

            return previous[key] ? previous : { ...previous, [key]: reference };
        });
    }, []);

    const addMod = useCallback((mod: ModInfo): void => {
        setModMap((previous) =>
            previous[mod.id] ? previous : { ...previous, [mod.id]: mod },
        );
    }, []);

    const resolveReferences = useCallback(
        (tokens: readonly { type: RefType; id: string }[]): void => {
            const missing = new Map(
                tokens
                    .map(
                        (token) =>
                            [refKey(token.type, token.id), token] as const,
                    )
                    .filter(([key]) => !refMap[key]),
            );

            requestReferences([...missing.keys()], async (keys) => {
                const { references: resolved } = await postJson<{
                    references?: ReferenceMap;
                }>(resolveReferencesRoute.url(), {
                    refs: keys.map((key) => missing.get(key)),
                });

                if (resolved && Object.keys(resolved).length > 0) {
                    setRefMap((previous) => ({ ...previous, ...resolved }));
                }
            });
        },
        [refMap, requestReferences],
    );

    const resolveMods = useCallback(
        (ids: readonly string[]): void => {
            requestMods(
                ids.filter((id) => !modMap[id]),
                async (missing) => {
                    const { mods: resolved } = await postJson<{
                        mods?: ModMap;
                    }>(resolveModsRoute.url(), { ids: missing });

                    if (resolved && Object.keys(resolved).length > 0) {
                        setModMap((previous) => ({ ...previous, ...resolved }));
                    }
                },
            );
        },
        [modMap, requestMods],
    );

    const reset = useCallback(
        (nextReferences: ReferenceMap, nextMods: ModMap): void => {
            setRefMap({ ...nextReferences });
            setModMap({ ...nextMods });
            forgetReferences();
            forgetMods();
        },
        [forgetReferences, forgetMods],
    );

    return {
        refMap,
        modMap,
        addReference,
        addMod,
        resolveReferences,
        resolveMods,
        reset,
    };
}

/**
 * {@link useItemData} for the jewels of one tree: they name bases and mods, which a saved
 * tree or a draft holds by id alone.
 */
export function useJewelItemData(
    jewels: TreeAllocation['jewels'] | undefined,
): ReturnType<typeof useItemData> {
    const itemData = useItemData();
    const { resolveReferences, resolveMods } = itemData;

    useEffect(() => {
        const { references, modIds } = namedByItems(treeItems(jewels));

        resolveReferences(references);
        resolveMods(modIds);
    }, [jewels, resolveReferences, resolveMods]);

    return itemData;
}
