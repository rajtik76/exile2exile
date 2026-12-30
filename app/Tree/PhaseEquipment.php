<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * What a phase's allocation and quest rewards let its gear use, so a page draws it right
 * before the lazily loaded tree arrives: the charm slots they add, the off hand rules and
 * whether the body takes runes
 * (the server-side mirror of tree-core's `equipmentOptions`).
 */
final readonly class PhaseEquipment
{
    private AllocatedGrants $grants;

    private OffHandRules $offHandRules;

    public function __construct(private TreeIndex $tree)
    {
        $this->grants = new AllocatedGrants($tree);
        $this->offHandRules = new OffHandRules($tree, $this->grants);
    }

    /**
     * @param  list<int>  $questRewards
     * @return array{charmSlots: int, offHandRules: list<string>, tattoos: bool}
     */
    public function of(TreeAllocation $allocation, array $questRewards): array
    {
        return [
            'charmSlots' => $this->charmSlots($allocation, $questRewards),
            'offHandRules' => $this->offHandRules->of($allocation),
            'tattoos' => $this->grants->includes($this->tree->tattooGrants(), $allocation),
        ];
    }

    /**
     * @param  list<int>  $questRewards
     */
    private function charmSlots(TreeAllocation $allocation, array $questRewards): int
    {
        $grants = $this->tree->charmSlotGrants();
        $slots = 0;

        foreach (array_unique([...$allocation->allocated, ...$questRewards]) as $id) {
            $grant = $grants[$id] ?? 0;
            $slots += is_array($grant) ? ($grant[$this->grants->pickOf($id, $allocation)] ?? 0) : $grant;
        }

        return $slots;
    }
}
