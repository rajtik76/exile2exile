import type { TreeData } from '@poe2-toolkit/tree-core';
import { normalizeGggTree } from '@poe2-toolkit/tree-core/ggg';
import type { GggTreeJson } from '@poe2-toolkit/tree-core/ggg';
import type { RenderResources } from '@poe2-toolkit/tree-react';
import { useEffect, useState } from 'react';
import { withAssetVersion } from '@/lib/assetVersion';
import { reportCaught } from '@/lib/errorReport';
import { isRecord } from '@/lib/guards';
import { loadTreeAtlases } from '@/lib/tree-atlases';
import { TREE_BASE, TREE_VERSION } from '@/lib/tree-scene';

/** The passive tree of the Atlas, published beside the character's. */
const ATLAS_BASE = `${TREE_BASE}/atlas-tree`;

const ATLASES = ['skills', 'frame', 'ui', 'lines'];

/** The background of one of the Atlas' trees, or the stone behind them all (`tile`). */
export function atlasBackgroundUrl(name: string): string {
    return withAssetVersion(`${ATLAS_BASE}/backgrounds/${name}.webp`);
}

/** Shares one load between its callers; a failed one is forgotten, so the next caller starts afresh. */
function shared<T>(load: () => Promise<T>): () => Promise<T> {
    let pending: Promise<T> | null = null;

    return () => {
        pending ??= load().catch((error: unknown) => {
            pending = null;

            throw error;
        });

        return pending;
    };
}

const loadAtlasData = shared(async (): Promise<TreeData> => {
    const response = await fetch(withAssetVersion(`${ATLAS_BASE}/data.json`));

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    const raw: unknown = await response.json();

    if (
        !isRecord(raw) ||
        !isRecord(raw.nodes) ||
        !Array.isArray(raw.atlasTrees)
    ) {
        throw new Error('Malformed Atlas tree data: missing nodes/atlasTrees');
    }

    return normalizeGggTree(raw as unknown as GggTreeJson, TREE_VERSION);
});

const loadAtlasResources = shared(() =>
    loadTreeAtlases(ATLAS_BASE, withAssetVersion, ATLASES),
);

/** The Atlas tree and its art; without the art the renderer draws plain shapes. */
export function useAtlasTree(): {
    data: TreeData | null;
    resources: RenderResources | null;
    error: string | null;
} {
    const [data, setData] = useState<TreeData | null>(null);
    const [resources, setResources] = useState<RenderResources | null>(null);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        let cancelled = false;

        loadAtlasData()
            .then((loaded) => !cancelled && setData(loaded))
            .catch((err: unknown) => {
                reportCaught('loading the Atlas tree', err);

                if (!cancelled) {
                    setError(
                        err instanceof Error
                            ? err.message
                            : 'Failed to load the Atlas tree',
                    );
                }
            });
        loadAtlasResources()
            .then((loaded) => !cancelled && setResources(loaded))
            .catch((err: unknown) =>
                reportCaught('loading the art of the Atlas tree', err),
            );

        return () => {
            cancelled = true;
        };
    }, []);

    return { data, resources, error };
}
