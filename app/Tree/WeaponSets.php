<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * Whether an allocation gives a third weapon set, the server-side mirror of
 * tree-core's `weaponSetCount`: a node granting "Gain an additional Weapon Set" is
 * allocated, a variant node counting as its pick (its first effect until one is
 * picked). Lets a page offer the third set's gear before the tree itself loads.
 */
final readonly class WeaponSets
{
    public function __construct(private TreeIndex $tree, private AllocatedGrants $grants) {}

    public function hasThirdSet(TreeAllocation $allocation): bool
    {
        return $this->grants->includes($this->tree->weaponSetGrants(), $allocation);
    }
}
