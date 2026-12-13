<?php

declare(strict_types=1);

namespace App\Tree;

/**
 * Read access to the current league's passive tree, resolved to the pieces a
 * build summary needs: each node's display name and kind, and each class's
 * per-node overrides and ascendancy names. Backed by the same GGPK-derived
 * {@see public/tree/current/data.json} the renderer draws from.
 */
interface TreeIndex
{
    /**
     * Every passive node keyed by id, as `{name, kind, variants}`. `kind` is one of
     * `keystone`, `notable`, `mastery`, `jewel`, `attribute` or `small`. `variants`
     * names a 1.0 variant node's effects by effect id in game order (the first is
     * what an allocated node without a pick counts as); empty for any other node.
     *
     * @return array<int, array{name: string, kind: string, variants: array<int, string>}>
     */
    public function nodes(): array;

    /**
     * Every class keyed by its display name (e.g. `Witch`), carrying the
     * per-node overrides (base node id -> the node whose name/stats a class
     * shows in its place), its ascendancy names keyed by ascendancy id, and the
     * overrides an ascendancy applies to the nodes it plays on, keyed by
     * ascendancy name (the Abyssal Lich shows some of the Lich's nodes as other
     * passives).
     *
     * @return array<string, array{overrides: array<int, int>, ascendancies: array<string, string>, ascendancyOverrides: array<string, array<int, int>>}>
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
     * The display name of a build's stored ascendancy within its class, or null
     * when either is unset or the class carries no such ascendancy.
     *
     * Two key formats reach us: a PoB import stores GGG's internal id (e.g.
     * `Mercenary2`), the planner's class gallery stores the display name itself
     * (`Witchhunter`). Both resolve here, so a page can label a build without
     * the frontend downloading the multi-MB tree just to look the name up.
     */
    public function ascendancyName(?string $className, ?string $ascendId): ?string;
}
