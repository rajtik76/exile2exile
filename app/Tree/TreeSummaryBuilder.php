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
    public function __construct(
        private TreeIndex $tree,
        private ClassCatalog $classes,
    ) {}

    public function build(TreeSnapshot $snapshot): TreeSummary
    {
        $className = $snapshot->className;
        $allocated = $snapshot->allocation->allocated;
        $attributeChoices = $snapshot->allocation->attributeChoices;
        $attributeOptions = new AttributePicks($this->tree)->names($snapshot->allocation);

        $nodes = $this->tree->nodes();
        $ascendancy = $this->resolveAscendancy($className, $snapshot->ascendId);
        $overrides = $this->overrides($className, $ascendancy);

        $notables = [];
        $keystones = [];
        $attributeNodeIds = [];

        foreach ($allocated as $id) {
            $node = $nodes[$id] ?? null;

            if ($node === null) {
                continue;
            }

            $name = $this->shownName($id, $snapshot, $overrides);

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
            attributes: $this->attributeBreakdown(array_values(array_diff($attributeNodeIds, array_keys($attributeOptions))), $attributeChoices),
            notables: $notables,
            keystones: $keystones,
            questRewards: $this->questRewards($snapshot->questRewards),
            attributeOptions: array_count_values($attributeOptions),
        );
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, name: string}>
     */
    private function questRewards(array $ids): array
    {
        $taken = array_intersect_key($this->tree->questRewards(), array_flip($ids));

        return array_map(
            static fn (int $id, array $reward): array => ['id' => $id, 'name' => $reward['name']],
            array_keys($taken),
            $taken,
        );
    }

    /**
     * The allocated passives of the ascendancy's own tree, small ones too, in the order they
     * were taken. Its start is no passive.
     *
     * @return list<array{id: int, name: string, notable: bool, costsPoint: bool}>
     */
    public function ascendancyPassives(TreeSnapshot $snapshot): array
    {
        $nodes = $this->tree->nodes();
        $overrides = $this->overrides($snapshot->className, $this->resolveAscendancy($snapshot->className, $snapshot->ascendId));
        $passives = [];

        foreach ($snapshot->allocation->allocated as $id) {
            $node = $nodes[$id] ?? null;

            if ($node !== null && $node['ascendancy'] && $node['kind'] !== 'start') {
                $passives[] = [
                    'id' => $id,
                    'name' => $this->shownName($id, $snapshot, $overrides),
                    'notable' => $node['kind'] === 'notable',
                    'costsPoint' => $node['costsPoint'],
                ];
            }
        }

        return $passives;
    }

    /**
     * The nodes the class and the ascendancy show as others. Class overrides touch main-tree
     * nodes, ascendancy overrides only the ascendancy disc, so the two never collide.
     *
     * @return array<int, int>
     */
    private function overrides(string $className, ?string $ascendancy): array
    {
        $class = $this->tree->classes()[$className] ?? null;

        return ($class['overrides'] ?? []) + ($class['ascendancyOverrides'][$ascendancy ?? ''] ?? []);
    }

    /**
     * @param  array<int, int>  $overrides
     */
    private function shownName(int $id, TreeSnapshot $snapshot, array $overrides): string
    {
        $nodes = $this->tree->nodes();

        return $this->variantName($nodes[$id]['variants'], $snapshot->allocation->variantChoices[$id] ?? null)
            ?? $this->resolveName($id, $nodes[$id]['name'], $overrides, $nodes);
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
     * @param  array<int, array{name: string, kind: string, ascendancy: bool, costsPoint: bool, jewelSocket: ?string, variants: array<int, string>}>  $nodes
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
     * usually the name itself (e.g. "Blood Mage"), but an id like "Witch2" for
     * tree-native shares - so we map an id to its name and pass an unknown value
     * straight through, exactly as the viewer does.
     */
    private function resolveAscendancy(string $className, ?string $ascendId): ?string
    {
        if ($ascendId === null || $this->classes->find($className) === null) {
            return null;
        }

        return $this->classes->ascendancyName($className, $ascendId) ?? $ascendId;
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
