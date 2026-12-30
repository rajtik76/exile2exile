<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

/**
 * Drops an item's `req`, the "item level" the author typed: it tracked nothing real and showed
 * as a mislabelled line of the tooltip.
 */
final class UpgradeV1ToV2 extends ItemUpgrade
{
    public function from(): int
    {
        return 1;
    }

    protected function item(array $item): array
    {
        unset($item['req']);

        return $item;
    }
}
