import { equipmentOptions } from '@poe2-toolkit/tree-core';
import type { EquipmentOptions, TreeData } from '@poe2-toolkit/tree-core';
import { useMemo } from 'react';
import { attempt } from '@/lib/brokenParts';
import type { PlanGroup } from '@/types/planner';

/** What the server says of a phase's stored tree and rewards, for before the tree has loaded. */
export type StoredPhaseEquipment = Record<
    string,
    Pick<EquipmentOptions, 'charmSlots' | 'offHandRules' | 'tattoos'>
>;

/**
 * What a phase's tree and quest rewards let its gear use (tree-core's `equipmentOptions`).
 * The plan keeps the rewards beside the allocation, tree-core reads them among it.
 */
export function phaseEquipment(
    treeData: TreeData,
    {
        allocation,
        questRewards,
    }: Pick<PlanGroup, 'allocation' | 'questRewards'>,
): EquipmentOptions {
    return equipmentOptions(treeData, {
        allocated: [...(allocation?.allocated ?? []), ...(questRewards ?? [])],
        variantChoices: allocation?.variantChoices,
        jewels: allocation?.jewels,
    });
}

/**
 * The same from the loaded tree, or `stored` before it loads and where the tree cannot be
 * read. It stays the same object until one of them changes: the paper doll is drawn anew
 * with every new one.
 */
export function usePhaseEquipment<T>(
    treeData: TreeData | null,
    {
        allocation,
        questRewards,
    }: Pick<PlanGroup, 'allocation' | 'questRewards'>,
    stored: T,
): EquipmentOptions | T {
    return useMemo(
        () =>
            treeData === null
                ? stored
                : attempt<EquipmentOptions | T>(
                      () =>
                          phaseEquipment(treeData, {
                              allocation,
                              questRewards,
                          }),
                      stored,
                  ),
        [treeData, allocation, questRewards, stored],
    );
}
