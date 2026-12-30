<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

/**
 * Adds a unique's `variant`, its Path of Building variant pick.
 */
final class UpgradeV3ToV4 extends AdditiveUpgrade
{
    public function from(): int
    {
        return 3;
    }
}
