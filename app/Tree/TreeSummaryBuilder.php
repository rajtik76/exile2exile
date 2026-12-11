<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * Turns a stored tree snapshot into a {@see TreeSummary}: resolves node ids
 * to names (applying the class and ascendancy overrides and variant picks exactly
 * as the renderer does), classifies notables and keystones, and breaks the
 * attribute nodes down by STR/DEX/INT. Unknown node ids (a tree shared against a since-changed tree
 * export) are skipped rather than guessed at.
 */
final readonly class TreeSummaryBuilder
{
    public function __construct(private TreeIndex $tree) {}

    public function build(TreeSnapshot $snapshot): TreeSummary
    {
        $className = $snapshot->className;
        $allocated = $snapshot->allocation->allocated;
        $attributeChoices = $snapshot->allocation->attributeChoices;

        $nodes = $this->tree->nodes();
        $class = $this->tree->classes()[$className] ?? null;
        $ascendancy = $this->resolveAscendancy($class, $snapshot->ascendId);
        // Class overrides touch main-tree nodes, ascendancy overrides only the
        // ascendancy disc, so the two never collide.
        $overrides = ($class['overrides'] ?? []) + ($class['ascendancyOverrides'][$ascendancy ?? ''] ?? []);

        $notables = [];
        $keystones = [];
        $attributeNodeIds = [];

        foreach ($allocated as $id) {
            $node = $nodes[$id] ?? null;

            if ($node === null) {
                continue;
            }

            $name = $this->variantName($node['variants'] ?? [], $snapshot->allocation->variantChoices[$id] ?? null)
                ?? $this->resolveName($id, $node['name'], $overrides, $nodes);

            match ($node['kind']) {
                'notable' => $notables[] = ['id' => $id, 'name' => $name],
                'keystone' => $keystones[] = ['id' => $id, 'name' => $name],
                'attribute' => $attributeNodeIds[] = $id,
                default => null,
            };
        }

        return new TreeSummary(
            class: $className,
            ascendancy: $ascendancy,
            treeVersion: $snapshot->allocation->treeVersion,
            pointsAllocated: count($allocated),
            attributes: $this->attributeBreakdown($attributeNodeIds, $attributeChoices),
            notables: $notables,
            keystones: $keystones,
        );
    }

    /**
     * The name an allocated variant node shows: its pick, else its first effect (PoB
     * picks that on allocation). Null for any other node.
     *
     * @param  array<int, string>  $variants
     */
    private function variantName(array $variants, ?int $pick): ?string
    {
        if ($pick !== null && isset($variants[$pick])) {
            return $variants[$pick];
        }

        return $variants === [] ? null : reset($variants);
    }

    /**
     * The label a class actually shows at a node: the override target's name when
     * the class remaps it, otherwise the base node's own name.
     *
     * @param  array<int, int>  $overrides
     * @param  array<int, array{name: string, kind: string, variants: array<int, string>}>  $nodes
     */
    private function resolveName(int $id, string $baseName, array $overrides, array $nodes): string
    {
        $target = $overrides[$id] ?? null;

        if ($target === null) {
            return $baseName;
        }

        return $nodes[$target]['name'] ?? $baseName;
    }

    /**
     * The ascendancy's display name. A share stores whatever the importer had -
     * usually the name itself (the PoB enum value, e.g. "Blood Mage"), but an id
     * like "Witch2" for tree-native shares - so we map an id to its name and pass
     * an already-named value straight through, exactly as the viewer does.
     *
     * @param  array{overrides: array<int, int>, ascendancies: array<string, string>, ascendancyOverrides: array<string, array<int, int>>}|null  $class
     */
    private function resolveAscendancy(?array $class, ?string $ascendId): ?string
    {
        if ($class === null || $ascendId === null) {
            return null;
        }

        return $class['ascendancies'][$ascendId] ?? $ascendId;
    }

    /**
     * Break the allocated generic-attribute nodes down by the player's STR/DEX/INT
     * choice. Nodes whose choice was never recorded count as `unspecified`.
     *
     * @param  list<int>  $attributeNodeIds
     * @param  array<int|string, string>  $attributeChoices
     * @return array{str: int, dex: int, int: int, unspecified: int}
     */
    private function attributeBreakdown(array $attributeNodeIds, array $attributeChoices): array
    {
        $breakdown = ['str' => 0, 'dex' => 0, 'int' => 0, 'unspecified' => 0];

        foreach ($attributeNodeIds as $id) {
            $choice = $attributeChoices[$id] ?? null;

            if (is_string($choice) && isset($breakdown[$choice])) {
                $breakdown[$choice]++;
            } else {
                $breakdown['unspecified']++;
            }
        }

        return $breakdown;
    }
}
