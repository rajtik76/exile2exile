<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

/**
 * Every upgrade of a stored plan, in order. The one place that knows of older versions: the
 * rest of the code reads the current one alone.
 *
 * A new version of the schema adds a class here. An existing one is never rewritten, since the
 * oldest plans still go through all of them.
 */
final class PlanUpgrades
{
    /**
     * The data of a plan of the version, brought to the current one.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function apply(array $data, int $version): array
    {
        foreach (self::all() as $upgrade) {
            if ($upgrade->from() >= $version) {
                $data = $upgrade->upgrade($data);
            }
        }

        return $data;
    }

    /**
     * @return list<PlanUpgrade>
     */
    public static function all(): array
    {
        return [
            new UpgradeV1ToV2,
            new UpgradeV2ToV3,
            new UpgradeV3ToV4,
            new UpgradeV4ToV5,
            new UpgradeV5ToV6,
            new UpgradeV6ToV7,
            new UpgradeV7ToV8,
        ];
    }
}
