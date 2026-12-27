import { equipmentOptions } from '@poe2-toolkit/tree-core';
import type { EquipmentOptions, TreeData } from '@poe2-toolkit/tree-core';
import type { PlanGroup } from '@/types/planner';

/** What the server says of a phase's stored tree and rewards, for before the tree has loaded. */
export type StoredPhaseEquipment = Record<
    string,
    Pick<EquipmentOptions, 'charmSlots' | 'offHandRules'>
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
