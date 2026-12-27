import type { ItemPlan, PlanSection } from '@/types/planner';

/** Every item a phase holds: its equipment's, then the jewels made in its passive tree. */
export function phaseItems(section: PlanSection): ItemPlan[] {
    return [
        ...Object.values(section.items?.slots ?? {}),
        ...Object.values(section.tree?.allocation?.jewels ?? {}).flatMap(
            (jewel) => (jewel.item ? [jewel.item] : []),
        ),
    ];
}
