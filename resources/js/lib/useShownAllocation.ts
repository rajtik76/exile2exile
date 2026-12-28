import type { BuildAllocation, TreeData } from '@poe2-toolkit/tree-core';
import { useMemo } from 'react';
import { resolveAscendancyName, resolveClassId } from '@/lib/classCatalog';
import type { PlanBuild } from '@/types/planner';

/**
 * What tree-core's `shownNode` reads a node by: the build's class and ascendancy, whose
 * overrides rename nodes, with the allocation and its variant picks.
 */
export function useShownAllocation(
    data: TreeData | null,
    build: PlanBuild | undefined,
    allocated: number[],
    variantChoices?: Record<number, number>,
): BuildAllocation {
    const className = build?.className ?? null;
    const ascendId = build?.ascendId ?? null;

    return useMemo<BuildAllocation>(
        () => ({
            classId:
                (data && className ? resolveClassId(data, className) : null) ??
                undefined,
            ascendId:
                (data
                    ? resolveAscendancyName(data, className, ascendId)
                    : null) ?? undefined,
            allocated,
            variantChoices,
        }),
        [data, className, ascendId, allocated, variantChoices],
    );
}
