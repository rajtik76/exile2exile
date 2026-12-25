<?php

declare(strict_types=1);

namespace App\Support\Markdown;

use App\Tree\TreeAllocation;
use App\Tree\TreeSummary;

/**
 * An allocated passive tree as Markdown: points, attributes, keystones, notables and jewels.
 */
final class PassiveTreeMarkdown
{
    /**
     * @param  list<int>  $priority  node ids in the order the author takes them
     */
    public static function render(TreeSummary $summary, TreeAllocation $allocation, array $priority = []): string
    {
        if ($allocation->allocated === []) {
            return 'No passives allocated.';
        }

        $facts = ["Passive points allocated: {$summary->pointsAllocated}"];
        $attributes = array_filter($summary->attributes);

        if ($attributes !== []) {
            $labels = ['str' => 'Strength', 'dex' => 'Dexterity', 'int' => 'Intelligence', 'unspecified' => 'not chosen'];
            $facts[] = 'Attribute passives: '.implode(', ', array_map(
                static fn (string $key, int $count): string => "{$labels[$key]} {$count}",
                array_keys($attributes),
                $attributes,
            ));
        }

        $blocks = [implode("\n", EquipmentMarkdown::bullets($facts))];

        foreach (['Keystones' => $summary->keystones, 'Notables' => $summary->notables] as $label => $nodes) {
            if ($nodes !== []) {
                $blocks[] = "{$label}:\n\n".implode("\n", EquipmentMarkdown::bullets(self::nodes($nodes, $allocation)));
            }
        }

        $order = self::prioritised([...$summary->keystones, ...$summary->notables], $priority);

        if ($order !== []) {
            $blocks[] = "Order to take them in:\n\n".implode("\n", array_map(
                static fn (int $index, string $name): string => ($index + 1).". {$name}",
                array_keys($order),
                $order,
            ));
        }

        $jewels = self::jewels($allocation->jewels);

        if ($jewels !== []) {
            $blocks[] = "Jewels:\n\n".implode("\n", EquipmentMarkdown::bullets($jewels));
        }

        return implode("\n\n", $blocks);
    }

    /**
     * @param  list<array{id: int, name: string}>  $nodes
     * @return list<string>
     */
    private static function nodes(array $nodes, TreeAllocation $allocation): array
    {
        return array_map(static function (array $node) use ($allocation): string {
            $set = $allocation->weaponSets[$node['id']] ?? null;

            return $node['name'].($set === null ? '' : " (weapon set {$set} only)");
        }, $nodes);
    }

    /**
     * @param  list<array{id: int, name: string}>  $nodes
     * @param  list<int>  $priority
     * @return list<string>
     */
    private static function prioritised(array $nodes, array $priority): array
    {
        $names = array_column($nodes, 'name', 'id');

        return array_values(array_filter(array_map(static fn (int $id): ?string => $names[$id] ?? null, $priority)));
    }

    /**
     * @param  array<int|string, mixed>  $jewels
     * @return list<string>
     */
    private static function jewels(array $jewels): array
    {
        $lines = [];

        foreach ($jewels as $jewel) {
            if (! is_array($jewel)) {
                continue;
            }

            $text = static fn (string $key): string => is_string($jewel[$key] ?? null) ? $jewel[$key] : '';
            $name = implode(', ', array_unique(array_filter([$text('name'), $text('baseType')])));
            $mods = array_filter(is_array($jewel['mods'] ?? null) ? $jewel['mods'] : [], is_string(...));
            $lines[] = implode(': ', array_filter([$name === '' ? 'Jewel' : $name, implode('; ', $mods)]));
        }

        return $lines;
    }
}
