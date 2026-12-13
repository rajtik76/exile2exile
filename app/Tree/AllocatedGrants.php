<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * Whether an allocation holds one of the nodes a {@see TreeIndex} grant map lists, a
 * variant node counting as its pick (its first effect until one is picked).
 */
final readonly class AllocatedGrants
{
    public function __construct(private TreeIndex $tree) {}

    /**
     * @param  array<int, true|list<int>>  $grants
     */
    public function includes(array $grants, TreeAllocation $allocation): bool
    {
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
