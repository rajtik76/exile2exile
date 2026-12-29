import { questPassives, toggleQuestReward } from '@poe2-toolkit/tree-core';
import type { TreeData } from '@poe2-toolkit/tree-core';

/**
 * The quest rewards after a click on one: a reward by its id is taken or given back, an
 * option by its own is picked. `taken` and the result name each reward by the option picked
 * where it offers some, the form builds and trees store.
 */
export function toggledQuestRewards(
    data: TreeData,
    taken: readonly number[],
    skill: number,
): number[] {
    return questPassives(
        data,
        toggleQuestReward(data, { allocated: [...taken] }, skill),
    )
        .filter((passive) => passive.taken)
        .map(({ skill: reward, picked }) => picked?.skill ?? reward);
}

/** The quest rewards the tree still has, and those it does not. */
export function knownQuestRewards(
    data: TreeData,
    taken: readonly number[],
): { known: number[]; unknown: number[] } {
    const rewards = new Set(data.questRewards?.map(({ skill }) => skill));

    return {
        known: taken.filter((id) => rewards.has(id)),
        unknown: taken.filter((id) => !rewards.has(id)),
    };
}
