<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * The passives of an allocation that let an off hand beside a two-handed weapon, by
 * tree-core's rule names: the server-side mirror of `equipmentOptions(...).offHandRules`,
 * a variant node counting as its pick, and a jewel in the tree that gives one of them.
 */
final readonly class OffHandRules
{
    public function __construct(private TreeIndex $tree, private AllocatedGrants $grants) {}

    /**
     * @return list<string>
     */
    public function of(TreeAllocation $allocation): array
    {
        return array_keys(array_filter(
            $this->tree->offHandRuleGrants(),
            fn (array $grants): bool => $this->grants->includes($grants, $allocation) || $this->isGivenByJewel($grants, $allocation),
        ));
    }

    /**
     * Whether a jewel in an allocated socket gives one of the passives by its name, as
     * Flesh Crucible gives Giant's Blood.
     *
     * @param  array<int, true|list<int>>  $grants
     */
    private function isGivenByJewel(array $grants, TreeAllocation $allocation): bool
    {
        $names = array_column(array_intersect_key($this->tree->nodes(), $grants), 'name');

        return array_any(
            array_intersect_key($allocation->jewels, array_flip($allocation->allocated)),
            static fn (mixed $jewel): bool => is_array($jewel) && is_array($jewel['mods'] ?? null)
                && array_intersect($names, explode("\n", implode("\n", array_filter($jewel['mods'], is_string(...))))) !== [],
        );
    }
}
