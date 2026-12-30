<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

/**
 * Adds an item's `itemLevel`, which gates the affix tiers the mod picker offers.
 */
final class UpgradeV2ToV3 extends AdditiveUpgrade
{
    public function from(): int
    {
        return 2;
    }
}
