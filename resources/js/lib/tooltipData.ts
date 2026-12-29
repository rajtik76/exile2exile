import { iconFile } from '@poe2-toolkit/ggpk/icon-file';
import type { StatDescriptions } from '@poe2-toolkit/ggpk/stat-descriptions';
import type { Bone, RollMod } from '@poe2-toolkit/mod-extractor/rolls';
import type { DollLayout } from '@poe2-toolkit/paperdoll-scene';
import type { PanelLayout } from '@poe2-toolkit/skillpanel-scene';
import type { TooltipData, TooltipModRung } from '@poe2-toolkit/tooltip-core';
import type { AscendancySkill } from '@poe2-toolkit/tree-core';
import { useEffect, useState } from 'react';
import { withAssetVersion } from '@/lib/assetVersion';
import { reportCaught } from '@/lib/errorReport';
import type { QualityTypes } from '@/lib/itemTooltip';
import type { UniqueModRecord } from '@/lib/planReferences';
import type { GrantedSkillSockets, KalguuranLimits } from '@/lib/skillSlots';
import { TREE_BASE } from '@/lib/tree-scene';

/** How many times a failed load is tried again, and the wait before the first retry (doubling). */
const RETRIES = 5;
const RETRY_DELAY_MS = 2000;

/** A file being loaded: `missed` once a try has failed, `failed` once the last one has too. */
interface LoadState<T> {
    data: T | null;
    missed: boolean;
    failed: boolean;
}

/** A corruption's mod: its lines and rolls, and what it goes on. */
export type CorruptionMod = UniqueModRecord & RollMod;

/** A passive a quest grants, as the tree extract lists it. */
export interface QuestReward {
    skill: number;
    name: string;
    stats: string[];
}

/**
 * A JSON file the tooltips read beside the tree's data: fetched once on first use,
 * every caller sharing the same request, and a React hook over it. Always the live
 * patch's, also under an archived tree.
 */
function sharedTreeJson<T>(file: string): {
    load: () => Promise<T>;
    use: (enabled?: boolean) => T | null;
    useState: (enabled?: boolean) => LoadState<T>;
} {
    let loaded: T | null = null;
    let pending: Promise<T> | null = null;

    function load(): Promise<T> {
        pending ??= fetch(withAssetVersion(`${TREE_BASE}/${file}`))
            .then((response) => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                return response.json() as Promise<T>;
            })
            .then((value) => (loaded = value))
            .catch((error: unknown) => {
                pending = null;
                reportCaught(`loading ${file}`, error);

                throw error;
            });

        return pending;
    }

    /**
     * The file's data, null until loaded (and while a load failed). Nothing is fetched
     * while `enabled` is false, so a page whose tooltips are not open yet does not
     * download it up front. A failed load is tried again a few times, waiting longer
     * each time.
     */
    function useLoadState(enabled = true): LoadState<T> {
        const [data, setData] = useState(loaded);
        const [attempt, setAttempt] = useState(0);
        const [missed, setMissed] = useState(false);
        const [failed, setFailed] = useState(false);

        useEffect(() => {
            if (data !== null || !enabled) {
                return;
            }

            let cancelled = false;
            let retry: ReturnType<typeof setTimeout> | undefined;

            load()
                .then((value) => {
                    if (!cancelled) {
                        setData(value);
                    }
                })
                .catch(() => {
                    if (cancelled) {
                        return;
                    }

                    setMissed(true);

                    if (attempt < RETRIES) {
                        retry = setTimeout(
                            () => setAttempt(attempt + 1),
                            RETRY_DELAY_MS * 2 ** attempt,
                        );
                    } else {
                        setFailed(true);
                    }
                });

            return () => {
                cancelled = true;
                clearTimeout(retry);
            };
        }, [data, enabled, attempt]);

        return { data, missed, failed };
    }

    function use(enabled = true): T | null {
        return useLoadState(enabled).data;
    }

    return { load, use, useState: useLoadState };
}

/**
 * The tooltip data (tooltip-extractor's `tooltips.json`): the game's text colours,
 * keyword popups, frames and art.
 */
const tooltipData = sharedTreeJson<TooltipData>('tooltips.json');

/**
 * The stat descriptions an item's rolled mods and socketed augments are written
 * through: mod-extractor's of the mods an item can carry, rune-extractor's of the
 * augments (tooltip-core's `[mods, runes]`).
 */
const statDescriptions = sharedTreeJson<readonly StatDescriptions[]>(
    'stat-descriptions.json',
);

/** The rungs of every tier ladder (mod-extractor's): what the advanced (Alt) item view counts a mod's tier over. */
const modLadders =
    sharedTreeJson<Readonly<Record<string, TooltipModRung>>>(
        'mod-ladders.json',
    );

/**
 * The Abyssal bones (mod-extractor's): which desecrated mods go on an item, and the tag
 * they give it, which the advanced view counts such a mod's tier with.
 */
const bones = sharedTreeJson<readonly Bone[]>('bones.json');

/** The kinds of quality a Catalyst gives (item-extractor's `qualityTypes`). */
const qualityTypes = sharedTreeJson<QualityTypes>('quality-types.json');

/** The mods a corruption puts on an item over its own (mod-extractor's), by id. */
const corruptions =
    sharedTreeJson<Readonly<Record<string, CorruptionMod>>>('corruptions.json');

/** A passive an amulet can be instilled with. */
export interface InstilledPassive {
    skill: number;
    name: string;
    stats: string[];
}

const instilledPassives = sharedTreeJson<readonly InstilledPassive[]>(
    'instilled-passives.json',
);

/** The equipment panel the paper doll is drawn on (paperdoll-extractor's `paperdoll.json`). */
const paperdollLayout = sharedTreeJson<DollLayout>('paperdoll.json');

/** The skills window (skillpanel-extractor's `skillpanel.json`). */
const skillPanelLayout = sharedTreeJson<PanelLayout>('skillpanel.json');

/** How many Kalguuran supports a character may socket, by level (gem-extractor's). */
const kalguuranLimits = sharedTreeJson<KalguuranLimits>(
    'kalguuran-support-limits.json',
);

/** How many support sockets a skill an item or an ascendancy grants has, by the skill's level (gem-extractor's). */
const grantedSkillSockets = sharedTreeJson<GrantedSkillSockets>(
    'granted-skill-sockets.json',
);

/** The skills the ascendancies' passives grant, by passive (tree-extractor's). */
const ascendancySkills = sharedTreeJson<readonly AscendancySkill[]>(
    'ascendancy-skills.json',
);

/** The passives quests grant (tree-extractor's), which are not on the tree. */
const questRewards =
    sharedTreeJson<readonly QuestReward[]>('quest-rewards.json');

export const loadTooltipData = tooltipData.load;
export const loadCorruptions = corruptions.load;
export const loadInstilledPassives = instilledPassives.load;
export const usePaperdollLayout = paperdollLayout.useState;
export const useSkillPanelLayout = skillPanelLayout.useState;
export const useKalguuranLimits = kalguuranLimits.use;
export const useGrantedSkillSockets = grantedSkillSockets.use;
export const useAscendancySkills = ascendancySkills.use;
export const useAscendancySkillsLoad = ascendancySkills.useState;
export const useQuestRewards = questRewards.use;
export const useTooltipData = tooltipData.use;
export const useStatDescriptions = statDescriptions.use;
export const useModLadders = modLadders.use;
export const useBones = bones.use;
export const useQualityTypes = qualityTypes.use;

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
