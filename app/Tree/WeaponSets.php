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
    public function __construct(private TreeIndex $tree) {}

    public function hasThirdSet(TreeAllocation $allocation): bool
    {
        $grants = $this->tree->weaponSetGrants();

        foreach ($allocation->allocated as $id) {
            $grant = $grants[$id] ?? null;

            if ($grant === true || (is_array($grant) && in_array($this->pickOf($id, $allocation), $grant, true))) {
                return true;
            }
        }

        return false;
    }

    /** The effect a variant node counts as: its pick, else its first effect. */
    private function pickOf(int $id, TreeAllocation $allocation): ?int
    {
        return $allocation->variantChoices[$id]
            ?? array_key_first($this->tree->nodes()[$id]['variants'] ?? []);
    }
}
