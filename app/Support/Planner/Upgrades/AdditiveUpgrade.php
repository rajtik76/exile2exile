<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

/**
 * An upgrade to a version that only added optional fields: a plan without them says nothing of
 * them, so nothing is filled in.
 */
abstract class AdditiveUpgrade implements PlanUpgrade
{
    public function upgrade(array $data): array
    {
        return $data;
    }
}
