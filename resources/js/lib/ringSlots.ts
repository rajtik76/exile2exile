import { effectiveStatLines } from '@poe2-toolkit/tree-core';
import type { TreeData, VariantChoices } from '@poe2-toolkit/tree-core';

/** PoB's `AdditionalRingSlot` flag (the Ritualist's Unfurled Finger). */
const ADDITIONAL_RING_SLOT = /^\+1 ring slot$/i;

/**
 * Whether `allocated` gives a third ring slot, read off the nodes' stat lines as PoB's
 * ModParser does. A variant node speaks through its pick, so pass the build's
 * `variantChoices`.
 */
export function hasThirdRingSlot(
    data: TreeData,
    allocated: Iterable<number>,
    variantChoices?: VariantChoices,
): boolean {
    return effectiveStatLines(data, allocated, variantChoices).some((line) =>
        ADDITIONAL_RING_SLOT.test(line),
    );
}
