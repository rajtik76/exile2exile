<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

use App\Pob\ModCatalogue;
use App\Support\Planner\GrantedSkills;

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
     * @param  ?GrantedSkills  $granted  what the plan's own game era grants; null for the live one
     * @return array<string, mixed>
     */
    public static function apply(array $data, int $version, ?GrantedSkills $granted = null): array
    {
        foreach (self::all($granted) as $upgrade) {
            if ($upgrade->from() >= $version) {
                $data = $upgrade->upgrade($data);
            }
        }

        return $data;
    }

    /**
     * @return list<PlanUpgrade>
     */
    public static function all(?GrantedSkills $granted = null): array
    {
        return [
            new UpgradeV1ToV2,
            new UpgradeV2ToV3,
            new UpgradeV3ToV4,
            new UpgradeV4ToV5,
            new UpgradeV5ToV6,
            new UpgradeV6ToV7,
            new UpgradeV7ToV8($granted),
            new UpgradeV8ToV9($granted?->icons, $granted === null ? app(ModCatalogue::class) : null),
        ];
    }
}
