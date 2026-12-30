<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * Read access to the current league's passive tree, resolved to the pieces a
 * build summary needs: each node's display name and kind, and each class's
 * per-node overrides. Backed by the same GGPK-derived
 * {@see public/tree/current/data.json} the renderer draws from.
 */
interface TreeIndex
{
    /** A jewel socket of the tree. */
    public const string ANY_JEWEL = 'any';

    /** A Sinister Jewel Socket. */
    public const string NON_UNIQUE_JEWELS = 'nonUnique';

    /** A passive that holds one (the Lich's Crystalline Phylactery): "a non-Unique Basic Jewel". */
    public const string BASIC_JEWELS = 'basic';

    /**
     * Every passive node keyed by id, as
     * `{name, kind, ascendancy, costsPoint, jewelSocket, variants}`. `kind` is one of
     * `keystone`, `notable`, `mastery`, `jewel`, `attribute`, `start` (an ascendancy's) or
     * `small`. `variants`
     * names a 1.0 variant node's effects by effect id in game order (the first is
     * what an allocated node without a pick counts as); empty for any other node.
     * `ascendancy` says whether the node sits on an ascendancy's own tree,
     * `costsPoint` whether taking it spends a point (tree-core's `pointUsage`): a start, a
     * free node and an option of a multiple choice do not. `jewelSocket` says which
     * jewels it takes: one of the constants above, null for a node that takes none.
     *
     * @return array<int, array{name: string, kind: string, ascendancy: bool, costsPoint: bool, jewelSocket: ?string, variants: array<int, string>}>
     */
    public function nodes(): array;

    /**
     * Every class keyed by its display name (e.g. `Witch`), carrying the
     * per-node overrides (base node id -> the node whose name/stats a class
     * shows in its place) and the overrides an ascendancy applies to the nodes
     * it plays on, keyed by ascendancy name (the Abyssal Lich shows some of the
     * Lich's nodes as other passives). Class and ascendancy names themselves
     * come from the {@see ClassCatalog}.
     *
     * @return array<string, array{overrides: array<int, int>, ascendancyOverrides: array<string, array<int, int>>}>
     */
    public function classes(): array;

    /**
     * The nodes that grant an additional weapon set ("Gain an additional Weapon Set",
     * Master at Arms' Manifold Master): `true` for a node whose own stats say so, or
     * the effect ids that do for a 1.0 variant node (it speaks through its pick).
     *
     * @return array<int, true|list<int>>
     */
    public function weaponSetGrants(): array;

    /**
     * The nodes that grant a third ring slot ("+1 Ring Slot", the Ritualist's Unfurled
     * Finger), in the shape of {@see weaponSetGrants}.
     *
     * @return array<int, true|list<int>>
     */
    public function ringSlotGrants(): array;

    /**
     * The charm slots a node or a quest reward adds ("+1 Charm Slot"), by its id: their
     * number, or for a 1.0 variant node the number by effect id.
     *
     * @return array<int, int|array<int, int>>
     */
    public function charmSlotGrants(): array;

    /**
     * The passives quests grant and the options some offer, by id, in the game's order.
     *
     * @return array<int, array{name: string, stats: list<string>}>
     */
    public function questRewards(): array;

    /**
     * What an attribute passive may grant in place of an attribute while a passive opens it
     * (Traveller's Wisdom): the options' names by skill id. None in data from before them.
     *
     * @return array<int, string>
     */
    public function attributeOptions(): array;

    /**
     * The nodes that let an off hand beside a two-handed weapon, by tree-core's rule name
     * (`giantsBlood`, `lordOfTheWilds`, `instrumentsOfPower`, `arcaneArchery`), each in the
     * shape of {@see weaponSetGrants}: read by the stat the game gives them with.
     *
     * @return array<string, array<int, true|list<int>>>
     */
    public function offHandRuleGrants(): array;

    /**
     * The nodes that give the sockets for runes tattooed on the body (Runic Meridians), in the
     * shape of {@see weaponSetGrants}.
     *
     * @return array<int, true|list<int>>
     */
    public function tattooGrants(): array;

    /**
     * The passives that add levels to skills ("+1 to Level of all Cold Skills"), for the
     * planner to sum them without the whole tree: a node's own stats, or all the effects of
     * a 1.0 variant node, in game order (the first counts until one is picked).
     *
     * @return list<array{skill: int, name: string, stats: list<string>, options: list<array{effect: int, stats: list<string>}>}>
     */
    public function skillLevelPassives(): array;
}
