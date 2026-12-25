<?php

declare(strict_types=1);

namespace App\Support\Markdown;

use App\Tree\TreeAllocation;
use App\Tree\TreeIndex;
use App\Tree\TreeSummary;

/**
 * An allocated passive tree as Markdown: points, attributes, keystones, notables and jewels.
 */
final class PassiveTreeMarkdown
{
    /**
     * @param  array<int, array{ascendancy: bool, ...}>  $index  the tree's nodes, see {@see TreeIndex::nodes()}
     * @param  list<int>|null  $priority  node ids in the order the author takes them; null for a tree without one
     */
    public static function render(TreeSummary $summary, TreeAllocation $allocation, array $index, ?array $priority = null): string
    {
        if ($allocation->allocated === []) {
            return 'No passives allocated.';
        }

        [$keystones, $notables] = [self::marked($summary->keystones, $index), self::marked($summary->notables, $index)];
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

        foreach (['Keystones' => $keystones, 'Notables' => $notables] as $label => $nodes) {
            if ($nodes !== []) {
                $blocks[] = "{$label}:\n\n".implode("\n", EquipmentMarkdown::bullets(self::nodes($nodes, $allocation)));
            }
        }

        $order = $priority === null ? [] : self::ordered([...$keystones, ...$notables], $priority, $allocation->allocated);

        if ($order !== []) {
            $blocks[] = "Order to take them in:\n\n".implode("\n", array_map(
                static fn (int $index, string $name): string => ($index + 1).". {$name}",
                array_keys($order),
                $order,
            ));
        }

        $jewels = self::jewels(array_intersect_key($allocation->jewels, array_flip($allocation->allocated)));

        if ($jewels !== []) {
            $blocks[] = "Jewels:\n\n".implode("\n", EquipmentMarkdown::bullets($jewels));
        }

        return implode("\n\n", $blocks);
    }

    /**
     * The nodes with those of the ascendancy's own tree named as such.
     *
     * @param  list<array{id: int, name: string}>  $nodes
     * @param  array<int, array{ascendancy: bool, ...}>  $index
     * @return list<array{id: int, name: string}>
     */
    private static function marked(array $nodes, array $index): array
    {
        return array_map(static fn (array $node): array => [
            'id' => $node['id'],
            'name' => $node['name'].(($index[$node['id']]['ascendancy'] ?? false) ? ' (ascendancy)' : ''),
        ], $nodes);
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
     * The author's order, the landmarks they gave no place after it as they were allocated:
     * the guide page's `reconcileNotablePriority`.
     *
     * @param  list<array{id: int, name: string}>  $nodes
     * @param  list<int>  $priority
     * @param  list<int>  $allocated
     * @return list<string>
     */
    private static function ordered(array $nodes, array $priority, array $allocated): array
    {
        $names = array_column($nodes, 'name', 'id');
        $ids = array_filter(array_unique([...$priority, ...$allocated]), static fn (int $id): bool => isset($names[$id]));

        return array_values(array_map(static fn (int $id): string => $names[$id], $ids));
    }

    /**
     * The jewels in the sockets the build takes; one in any other does nothing.
     *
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
