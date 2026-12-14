import { iconFile } from '@poe2-toolkit/ggpk/icon-file';
import type { TooltipData } from '@poe2-toolkit/tooltip-core';
import { useEffect, useState } from 'react';
import { withAssetVersion } from '@/lib/assetVersion';
import { TREE_BASE } from '@/lib/tree-scene';

/**
 * The passive tree's tooltip data (tooltip-extractor's `tooltips.json`): the game's
 * text colours, keyword popups, header art and anointment items. Always the live
 * patch's, also under an archived tree: its colours and popups still apply, and its
 * art is the only one on disk.
 */
let tooltipData: TooltipData | null = null;
let tooltipDataPromise: Promise<TooltipData> | null = null;

/** Fetch `tooltips.json` once; every caller shares the same request. */
export function loadTooltipData(): Promise<TooltipData> {
    tooltipDataPromise ??= fetch(withAssetVersion(`${TREE_BASE}/tooltips.json`))
        .then((response) => {
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            return response.json() as Promise<TooltipData>;
        })
        .then((loaded) => (tooltipData = loaded))
        .catch((error: unknown) => {
            tooltipDataPromise = null;

            throw error;
        });

    return tooltipDataPromise;
}

/** How many times a failed load is tried again, and the wait before the first retry (doubling). */
const RETRIES = 5;
const RETRY_DELAY_MS = 2000;

/**
 * The tooltip data, null until loaded (and while a load failed). Nothing is fetched
 * while `enabled` is false, so a page whose tooltips are not open yet (a build
 * guide's reference chips) does not download it up front. A failed load is tried
 * again a few times, waiting longer each time.
 */
export function useTooltipData(enabled = true): TooltipData | null {
    const [data, setData] = useState(tooltipData);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        if (data !== null || !enabled) {
            return;
        }

        let cancelled = false;
        let retry: ReturnType<typeof setTimeout> | undefined;

        loadTooltipData()
            .then((loaded) => {
                if (!cancelled) {
                    setData(loaded);
                }
            })
            .catch(() => {
                if (!cancelled && attempt < RETRIES) {
                    retry = setTimeout(
                        () => setAttempt(attempt + 1),
                        RETRY_DELAY_MS * 2 ** attempt,
                    );
                }
            });

        return () => {
            cancelled = true;
            clearTimeout(retry);
        };
    }, [data, enabled, attempt]);

    return data;
}

/**
 * The URL of a tooltip image's PNG, given a UI sprite name or a DDS path, or the
 * web path the server already resolved (a gem's art, an era's own icons included).
 */
export function tooltipArtUrl(reference: string): string {
    return withAssetVersion(
        reference.startsWith('/')
            ? reference
            : `/icons/poe2/${iconFile(reference)}`,
    );
}
