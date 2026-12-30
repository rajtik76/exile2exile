<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * The options a passive opens for the attribute passives (a Pathfinder's Traveller's Wisdom:
 * Damage, Defences, Cost Efficiency). An allocation holds them among its variant picks, by
 * the option's skill id; Path of Building names them.
 */
final readonly class AttributePicks
{
    public function __construct(private TreeIndex $tree) {}

    /**
     * Options given by name as picks, those of a name the tree does not know apart.
     *
     * @param  array<int, string>  $names  by the passive's skill id
     * @return array{picks: array<int, int>, unknown: array<int, string>}
     */
    public function ofNames(array $names): array
    {
        $ids = array_flip($this->tree->attributeOptions());
        $known = array_filter($names, static fn (string $name): bool => isset($ids[$name]));

        return [
            'picks' => array_map(static fn (string $name): int => $ids[$name], $known),
            'unknown' => array_diff_key($names, $known),
        ];
    }

    /**
     * The options picked for the allocated attribute passives, by name.
     *
     * @return array<int, string>
     */
    public function names(TreeAllocation $allocation): array
    {
        $options = $this->tree->attributeOptions();
        $nodes = $this->tree->nodes();
        $names = [];

        foreach (array_intersect_key($allocation->variantChoices, array_flip($allocation->allocated)) as $node => $pick) {
            if (isset($options[$pick]) && ($nodes[$node]['kind'] ?? null) === 'attribute') {
                $names[$node] = $options[$pick];
            }
        }

        return $names;
    }

    /**
     * A stored plan with the options it has by name, as plans had them before the tree data
     * did, among the picks of its trees.
     *
     * @param  array<string, mixed>  $plan  a canonical plan
     * @return array<string, mixed>
     */
    public function withPicks(array $plan): array
    {
        foreach ($plan['sections'] as $key => $section) {
            if (! isset($section['tree']['attributeOptions'])) {
                continue;
            }

            $tree = $section['tree'];
            ['picks' => $picks, 'unknown' => $unknown] = $this->ofNames($tree['attributeOptions']);
            // An attribute given since is the later choice.
            $tree['allocation']['variantChoices'] += array_diff_key($picks, $tree['allocation']['attributeChoices']);
            unset($tree['attributeOptions']);
            $plan['sections'][$key]['tree'] = $tree + array_filter(['attributeOptions' => $unknown]);
        }

        return $plan;
    }
}
