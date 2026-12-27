<?php

declare(strict_types=1);

namespace App\Tree;

use App\Support\Planner\PlanItemSchema;

/**
 * The stored shape of the jewels in a passive tree, by socket node id. Each is what the
 * renderer shows (tree-core's `JewelInfo`: name, rarity, base, mod lines, radius) and,
 * where the jewel can be edited, the item it was made as (`item`, the planner's item
 * shape). A jewel saved before the editor existed, or imported, has the text alone.
 *
 * @phpstan-type TreeJewel array{name?: string, rarity?: string, baseType?: string, mods?: list<string>, icon?: ?string, radius?: string, item?: array<string, mixed>}
 */
final class TreeJewels
{
    /** Most jewels a tree carries: past the sockets the tree has (68 in 1.0). */
    public const int MAX_JEWELS = 100;

    /** Most mod lines a jewel shows. */
    public const int MAX_MODS = 40;

    /** Longest mod line, its line breaks included. */
    public const int MAX_MOD_LENGTH = 1000;

    /** @var array<string, int> each text a jewel shows => its most characters */
    public const array TEXTS = ['name' => 200, 'rarity' => 20, 'baseType' => 120, 'radius' => 40];

    /** An icon is a file of this site: a path from its root, never another host's. */
    private const string ICON_PATTERN = '#^/[^/\\\\]\S{0,298}$#';

    /**
     * Coerce any jewels blob: unknown keys, values of a wrong type and entries that are no
     * jewel go, everything else stays as it is.
     *
     * @return array<int, TreeJewel>
     */
    public static function canonical(mixed $jewels): array
    {
        $canonical = [];

        foreach (is_array($jewels) ? $jewels : [] as $socket => $jewel) {
            $jewel = is_array($jewel) ? self::canonicalJewel($jewel) : [];

            if ($jewel !== [] && count($canonical) < self::MAX_JEWELS) {
                $canonical[(int) $socket] = $jewel;
            }
        }

        return $canonical;
    }

    /**
     * @param  array<array-key, mixed>  $jewel
     * @return TreeJewel
     */
    private static function canonicalJewel(array $jewel): array
    {
        $canonical = [];

        foreach (self::TEXTS as $key => $length) {
            if (is_string($jewel[$key] ?? null)) {
                $canonical[$key] = mb_substr($jewel[$key], 0, $length);
            }
        }

        if (is_array($jewel['mods'] ?? null)) {
            $canonical['mods'] = array_map(
                static fn (string $line): string => mb_substr($line, 0, self::MAX_MOD_LENGTH),
                array_slice(array_values(array_filter($jewel['mods'], is_string(...))), 0, self::MAX_MODS),
            );
        }

        if (is_string($jewel['icon'] ?? null) && preg_match(self::ICON_PATTERN, $jewel['icon']) === 1) {
            $canonical['icon'] = $jewel['icon'];
        }

        $item = is_array($jewel['item'] ?? null) ? PlanItemSchema::canonicalItem($jewel['item']) : null;

        return $item === null ? $canonical : [...$canonical, 'item' => $item];
    }
}
