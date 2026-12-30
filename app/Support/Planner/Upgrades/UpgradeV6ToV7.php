<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

use App\Support\Planner\PlanItemSchema;

/**
 * Adds a gem's level, quality and corruption, which a plan without them stays without, and a
 * socketed jewel's `corrupted`: true for one with an affix only corruption gives.
 */
final class UpgradeV6ToV7 extends ItemUpgrade
{
    public function from(): int
    {
        return 6;
    }

    protected function item(array $item): array
    {
        foreach (is_array($item['jewels'] ?? null) ? $item['jewels'] : [] as $index => $jewel) {
            if (is_array($jewel) && PlanItemSchema::isJewelOverPlainLimits($jewel)) {
                $item['jewels'][$index]['corrupted'] = true;
            }
        }

        return $item;
    }
}
