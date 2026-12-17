<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * The passives of an allocation that let an off hand beside a two-handed weapon, by
 * tree-core's rule names: the server-side mirror of `equipmentOptions(...).offHandRules`,
 * a variant node counting as its pick.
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
            fn (array $grants): bool => $this->grants->includes($grants, $allocation),
        ));
    }
}
