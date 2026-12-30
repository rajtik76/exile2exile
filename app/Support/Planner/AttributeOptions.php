<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Tree\TreeAllocation;

/**
 * The attribute passives a Pathfinder's Traveller's Wisdom has set to something else than an
 * attribute, each with the name of what it grants ("Damage"), as Path of Building has them.
 * Beside the allocation, whose choices are the three attributes alone.
 */
final class AttributeOptions
{
    private const int MAX_NAME_LENGTH = 60;

    /**
     * @return array<int, string> by the passive's skill id
     */
    public static function canonical(mixed $options): array
    {
        $kept = [];

        foreach (array_slice(is_array($options) ? $options : [], 0, TreeAllocation::MAX_NODES, true) as $node => $name) {
            if (is_numeric($node) && (int) $node > 0 && is_string($name) && $name !== '' && mb_strlen($name) <= self::MAX_NAME_LENGTH) {
                $kept[(int) $node] = $name;
            }
        }

        return $kept;
    }
}
