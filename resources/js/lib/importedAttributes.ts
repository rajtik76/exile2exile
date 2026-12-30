import type { ItemPlan, PlanGroup } from '@/types/planner';

/**
 * The gems group without the character's attributes. They are those of the gear and the tree
 * an import brought, and nothing counts them anew after a change of either.
 */
export function withoutAttributes(gems: PlanGroup): PlanGroup {
    return gems.attributes ? { ...gems, attributes: undefined } : gems;
}

/** Whether the slots hold the same items, whatever the order to get them in. */
export function isSameGear(
    before: Readonly<Record<string, ItemPlan>>,
    after: Readonly<Record<string, ItemPlan>>,
): boolean {
    const items = (slots: Readonly<Record<string, ItemPlan>>): string =>
        JSON.stringify(
            Object.keys(slots)
                .sort()
                .map((slot) => [slot, { ...slots[slot], priority: null }]),
        );

    return items(before) === items(after);
}
