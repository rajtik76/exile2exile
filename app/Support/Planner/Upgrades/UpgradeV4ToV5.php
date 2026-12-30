<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

use App\Pob\Uniques\UniquePicks;

/**
 * Stores a unique's mods by GGPK mod id at raw values (`{id, values}`) in place of Path of
 * Building's text lines (`{key, values}`), and the options picked (`picks`) in place of its
 * `variant`. A text line has no id to keep: it goes, and the mod shows the top of its range.
 * {@see LegacyUniqueMods} reads the lines of a live era's plan off their text first.
 */
final class UpgradeV4ToV5 extends ItemUpgrade
{
    public function from(): int
    {
        return 4;
    }

    protected function item(array $item): array
    {
        $item['uniqueMods'] = array_values(array_filter(
            is_array($item['uniqueMods'] ?? null) ? $item['uniqueMods'] : [],
            static fn (mixed $mod): bool => is_array($mod) && isset($mod['id']),
        ));
        $item['picks'] ??= UniquePicks::fromStoredVariant($item['variant'] ?? null);
        unset($item['variant']);

        return $item;
    }
}
