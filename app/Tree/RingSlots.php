<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * Whether an allocation gives a third ring slot: a node granting "+1 Ring Slot" (the
 * Ritualist's Unfurled Finger) is allocated, as PoB's `AdditionalRingSlot` flag. Lets a
 * page offer the slot before the tree itself loads.
 */
final readonly class RingSlots
{
    public function __construct(private TreeIndex $tree, private AllocatedGrants $grants) {}

    public function hasThirdRing(TreeAllocation $allocation): bool
    {
        return $this->grants->includes($this->tree->ringSlotGrants(), $allocation);
    }
}
