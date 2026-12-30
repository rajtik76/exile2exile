<?php

declare(strict_types=1);

namespace App\Support\Planner\PobExport;

use App\Pob\IconResolver;
use App\Tree\ClassCatalog;
use App\Tree\TreeAllocation;

/**
 * What grants a skill in one loadout, by its gem: Path of Building pairs a group with its
 * item or passive by them.
 */
final class SkillSources
{
    /** @var array<string, list<array{source: string, slot: ?string}>> */
    private array $granted = [];

    public function __construct(
        private readonly IconResolver $icons,
        private readonly ClassCatalog $classes,
    ) {}

    /**
     * @param  array{className: ?string, ascendId: ?string}  $build
     */
    public function addTree(array $build, TreeAllocation $allocation): void
    {
        $ascendancy = $this->classes->ascendancy($build['className'], $build['ascendId'])['id'] ?? null;

        foreach ($this->icons->ascendancySkills($ascendancy, $allocation->allocated, $allocation->variantChoices) as $node => $gemId) {
            $this->granted[$gemId][] = ['source' => "Tree:{$node}", 'slot' => null];
        }
    }

    /**
     * @param  int  $id  the item's in the export
     * @param  string  $text  as Path of Building has it
     * @param  string  $slot  Path of Building's
     */
    public function addItem(int $id, string $text, string $slot): void
    {
        foreach (PobItemText::skillsIn($text) as $skill) {
            $gemId = $this->icons->skillGemKey($skill);

            if ($gemId !== null) {
                $this->granted[$gemId][] = ['source' => "Item:{$id}:".PobItemText::nameIn($text), 'slot' => $slot];
            }
        }
    }

    /**
     * What grants the gem's skill, each of its sources once.
     *
     * @return array{source: string, slot: ?string}|null
     */
    public function take(string $gemId): ?array
    {
        $sources = $this->granted[$gemId] ?? [];
        $source = array_shift($sources);
        $this->granted[$gemId] = $sources;

        return $source;
    }
}
