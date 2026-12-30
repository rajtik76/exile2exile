<?php

declare(strict_types=1);

namespace App\Pob\Data;

/**
 * A socket / link group: one or more active skills plus their support gems.
 */
final readonly class GemGroup
{
    /**
     * @param  list<Gem>  $gems
     * @param  list<int>  $weaponSets  The weapon sets the skill is used with.
     * @param  ?string  $source  What grants the skill, as PoB has it: `Item:<id>:<name>`, `Tree:<node>` or `Default Attack`; null for a gem.
     * @param  ?string  $slot  PoB's slot of the item that grants it.
     * @param  int  $mainSkill  Which of its active skills PoB shows the numbers of, from 1.
     * @param  int  $calcsMainSkill  And in PoB's Calcs tab.
     * @param  bool  $isMain  Whether it is the group PoB shows the numbers of.
     */
    public function __construct(
        public string $label,
        public array $gems,
        public array $weaponSets = [1, 2, 3],
        public ?string $source = null,
        public ?string $slot = null,
        public int $mainSkill = 1,
        public int $calcsMainSkill = 1,
        public bool $isMain = false,
    ) {}

    /**
     * @return array{label: string, gems: list<array<string, mixed>>, weaponSets: list<int>, source: ?string, slot: ?string, mainSkill: int, calcsMainSkill: int, isMain: bool}
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'gems' => array_map(static fn (Gem $gem): array => $gem->toArray(), $this->gems),
            'weaponSets' => $this->weaponSets,
            'source' => $this->source,
            'slot' => $this->slot,
            'mainSkill' => $this->mainSkill,
            'calcsMainSkill' => $this->calcsMainSkill,
            'isMain' => $this->isMain,
        ];
    }
}
