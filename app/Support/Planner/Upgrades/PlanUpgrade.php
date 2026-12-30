<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

/**
 * One step of a stored plan to the next version of its schema.
 */
interface PlanUpgrade
{
    /** The version of the plans it takes; it gives the one after. */
    public function from(): int;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function upgrade(array $data): array;
}
