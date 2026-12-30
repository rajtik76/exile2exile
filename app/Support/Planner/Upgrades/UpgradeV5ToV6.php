<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

/**
 * Adds the `characterLevel` of a phase's gems.
 */
final class UpgradeV5ToV6 extends AdditiveUpgrade
{
    public function from(): int
    {
        return 5;
    }
}
