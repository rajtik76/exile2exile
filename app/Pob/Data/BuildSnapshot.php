<?php

declare(strict_types=1);

namespace App\Pob\Data;

use App\Pob\Decoding\CachingBuildDecoder;
use App\Pob\PobConfig;
use App\Tree\ClassCatalog;

/**
 * Canonical, source-agnostic representation of a character build.
 *
 * Produced from a PoB export and mapped into a build plan.
 *
 * @phpstan-import-type Config from PobConfig
 */
final readonly class BuildSnapshot
{
    /**
     * Version of this snapshot's shape. Bump it whenever the structure changes
     * (a field added/removed/retyped) so any cache keyed on it (see
     * {@see CachingBuildDecoder}) is invalidated and stale,
     * differently-shaped entries are never read back.
     */
    public const int SCHEMA_VERSION = 26;

    /**
     * @param  string  $class  The class name, as the {@see ClassCatalog} spells it.
     * @param  ?string  $ascendancy  The ascendancy's display name, as the {@see ClassCatalog} spells it.
     * @param  list<int>  $passiveNodes  Allocated passive skill node IDs.
     * @param  list<GemGroup>  $skillGroups
     * @param  list<EquippedItem>  $items
     * @param  array{str: int, dex: int, int: int}  $attributes  Total Strength/Dexterity/Intelligence of the character (tree + gear + base).
     * @param  array{str: list<int>, dex: list<int>, int: list<int>}  $attributeNodes  Chosen attribute per generic +attribute node.
     * @param  array<int, array{name: string, rarity: string, base?: string, baseType: string, mods: list<string>, icon: ?string, radius?: string}>  $jewels  Socketed tree jewels, keyed by socket node id.
     * @param  array<int, int>  $weaponSets  Weapon set (1, 2 or 3) per set-specific passive node id.
     * @param  array<int, int>  $variantChoices  Picked effect skill id per variant passive node id.
     * @param  array<int, EquippedItem>  $jewelItems  The same tree jewels as the items they are, by socket node id.
     * @param  list<int>  $questRewards  The passives quests granted, each the option picked where it offers some.
     * @param  list<Loadout>  $loadouts  Every loadout of an export with more than one, this build's among them; empty otherwise.
     * @param  list<string>  $leftOut  The trees and loadouts of the export left out, each with the reason.
     * @param  array<string, string>  $sets  The item and skill set the build is of, by key.
     * @param  array<string, string>  $spareSets  The sets of the export not named in $leftOut by their loadout.
     * @param  array<int, string>  $otherAttributeNodes  What each +attribute node set to no attribute grants (a Pathfinder's "Damage").
     * @param  array<string, string>  $bodyRunes  The runes tattooed on the character (Runic Meridians), by PoB's name of the socket.
     * @param  list<string>  $spectres  The monsters picked as spectres, by GGG's id.
     * @param  list<string>  $beastCompanions  And those tamed.
     * @param  Config|null  $config  What PoB counts its numbers for.
     * @param  int  $weaponSetInHand  The weapon set the character has in hand.
     */
    public function __construct(
        public int $level,
        public string $class,
        public ?string $ascendancy,
        public int $classId,
        public string $treeVersion,
        public array $passiveNodes,
        public array $skillGroups,
        public array $items,
        public array $attributes = ['str' => 0, 'dex' => 0, 'int' => 0],
        public array $attributeNodes = ['str' => [], 'dex' => [], 'int' => []],
        public array $jewels = [],
        public array $weaponSets = [],
        public array $variantChoices = [],
        public array $questRewards = [],
        public array $jewelItems = [],
        public array $loadouts = [],
        public array $leftOut = [],
        public array $sets = [],
        public array $spareSets = [],
        public array $otherAttributeNodes = [],
        public array $bodyRunes = [],
        public array $spectres = [],
        public array $beastCompanions = [],
        public ?array $config = null,
        public int $weaponSetInHand = 1,
    ) {}

    /**
     * The same build with the loadouts of its export; a single one is the build itself.
     *
     * @param  list<Loadout>  $loadouts  the active one among them
     * @param  list<string>  $leftOut
     * @param  array<string, string>  $spareSets
     */
    public function withLoadouts(array $loadouts, array $leftOut, array $spareSets): self
    {
        return new self(...[
            ...get_object_vars($this),
            'loadouts' => count($loadouts) > 1 ? $loadouts : [],
            'leftOut' => $leftOut,
            'spareSets' => $spareSets,
        ]);
    }

    /**
     * What of the export did not come in, each with the reason, for the author to read.
     *
     * @return list<string>
     */
    public function notImported(): array
    {
        $builds = $this->loadouts === [] ? [$this] : array_column($this->loadouts, 'build');
        $unused = array_diff_key($this->spareSets, ...array_column($builds, 'sets'));

        return [
            ...$this->leftOut,
            ...array_map(static fn (string $set): string => "{$set}: no imported tree belongs to it", array_values($unused)),
        ];
    }

    /**
     * The same build with the passives quests grant told apart from those on the tree, which
     * PoB exports in one list.
     *
     * @param  array<int, true>  $nodeIds  every passive a quest grants
     */
    public function withQuestRewards(array $nodeIds): self
    {
        $granted = array_filter($this->passiveNodes, static fn (int $id): bool => isset($nodeIds[$id]));

        return new self(...[
            ...get_object_vars($this),
            'questRewards' => array_values(array_map(fn (int $id): int => isset($nodeIds[$this->variantChoices[$id] ?? 0]) ? $this->variantChoices[$id] : $id, $granted)),
            'passiveNodes' => array_values(array_filter(
                $this->passiveNodes,
                static fn (int $id): bool => ! isset($nodeIds[$id]),
            )),
            'weaponSets' => array_diff_key($this->weaponSets, $nodeIds),
            'variantChoices' => array_diff_key($this->variantChoices, $nodeIds),
        ]);
    }

    /**
     * @return array{
     *     level: int,
     *     className: string,
     *     ascendancy: ?string,
     *     classId: int,
     *     treeVersion: string,
     *     passiveNodeCount: int,
     *     passiveNodes: list<int>,
     *     attributes: array{str: int, dex: int, int: int},
     *     attributeNodes: array{str: list<int>, dex: list<int>, int: list<int>},
     *     jewels: array<int, array{name: string, rarity: string, base?: string, baseType: string, mods: list<string>, icon: ?string, radius?: string}>,
     *     weaponSets: array<int, int>,
     *     variantChoices: array<int, int>,
     *     questRewards: list<int>,
     *     skillGroups: list<array<string, mixed>>,
     *     items: list<array<string, mixed>>,
     * }
     */
    public function toArray(): array
    {
        return [
            'level' => $this->level,
            'className' => $this->class,
            'ascendancy' => $this->ascendancy,
            'classId' => $this->classId,
            'treeVersion' => $this->treeVersion,
            'passiveNodeCount' => count($this->passiveNodes),
            'passiveNodes' => $this->passiveNodes,
            'attributes' => $this->attributes,
            'attributeNodes' => $this->attributeNodes,
            'jewels' => $this->jewels,
            'weaponSets' => $this->weaponSets,
            'variantChoices' => $this->variantChoices,
            'questRewards' => $this->questRewards,
            'skillGroups' => array_map(static fn (GemGroup $group): array => $group->toArray(), $this->skillGroups),
            'items' => array_map(static fn (EquippedItem $item): array => $item->toArray(), $this->items),
        ];
    }
}
