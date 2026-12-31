import type {
    GemLink,
    TooltipData,
    TooltipGemData,
} from '@poe2-toolkit/tooltip-core';
import type { GemPopup } from '@poe2-toolkit/tooltip-react';
import { useCallback, useEffect, useState } from 'react';
import { drawTooltip } from '@/lib/drawTooltip';
import { reportCaught } from '@/lib/errorReport';
import { refKey } from '@/lib/planReferences';
import type { PlanReference } from '@/lib/planReferences';
import { fetchReferences } from '@/lib/resolveReferences';
import { tooltipArtUrl } from '@/lib/tooltipData';

/**
 * The gems an item's "Grants Skill" line links to, by gem-extractor's key: resolved
 * once through the reference endpoint and shared by every tooltip. `null` is a key
 * the server does not know.
 */
const gems = new Map<string, PlanReference | null>();
const requested = new Set<string>();
const listeners = new Set<() => void>();
let batch: string[] = [];

/** A gem's reference as the data tooltip-core looks the gem up in. */
export function gemDataOf(
    { id, scaling, requirement }: PlanReference,
    gem: NonNullable<PlanReference['gem']>,
): TooltipGemData {
    return {
        gems: { [id]: gem },
        ...(scaling ? { scaling: { [id]: scaling } } : {}),
        ...(requirement ? { requirements: { [id]: requirement } } : {}),
    };
}

/** Fetch the gems asked for in one tick together, then tell every tooltip. */
function request(key: string): void {
    if (requested.has(key)) {
        return;
    }

    requested.add(key);
    batch.push(key);

    if (batch.length > 1) {
        return;
    }

    queueMicrotask(() => {
        const keys = batch;
        batch = [];

        void fetchReferences(keys.map((id) => ({ type: 'gem', id }))).then(
            (references) => {
                for (const id of keys) {
                    if (references) {
                        gems.set(id, references[refKey('gem', id)] ?? null);
                    } else {
                        // A failed request: the next hover asks again.
                        requested.delete(id);
                    }
                }

                listeners.forEach((listener) => listener());
            },
        );
    });
}

/**
 * tooltip-react's `gemTooltip`: the tooltip of the gem a "Grants Skill" line names,
 * at the item's level of it when the item gives one. Null until the gem has loaded
 * (the callback changes then, so the open popup draws it) and for a gem the data
 * cannot build.
 */
export function useGemTooltip(
    data: TooltipData | null,
): (gem: GemLink) => GemPopup | null {
    const [version, setVersion] = useState(0);

    useEffect(() => {
        const listener = () => setVersion((current) => current + 1);
        listeners.add(listener);

        return () => {
            listeners.delete(listener);
        };
    }, []);

    return useCallback(
        (gem: GemLink): GemPopup | null => {
            const reference = gems.get(gem.key);

            if (reference === undefined) {
                request(gem.key);

                return null;
            }

            if (!data || !reference?.gem) {
                return null;
            }

            try {
                return {
                    tooltip: drawTooltip(
                        {
                            kind: 'gem',
                            id: reference.id,
                            gemData: gemDataOf(reference, reference.gem),
                            level: gem.level,
                        },
                        data,
                        reference.name,
                    ),
                    artUrl: tooltipArtUrl,
                };
            } catch (error) {
                reportCaught(`tooltip of the gem ${gem.key}`, error);

                return null;
            }
        },
        // `version` changes when gems land, so tooltip-react asks again.
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [data, version],
    );
}
