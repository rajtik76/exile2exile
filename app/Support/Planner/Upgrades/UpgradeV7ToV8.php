<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

use App\Support\Planner\GrantedSkills;
use App\Support\Planner\SkillSource;

/**
 * Adds the weapon sets, source and minion of a skill. An older plan never stored them: a
 * source is filled in only for a skill that is no gem and that one thing in the phase grants,
 * with the weapon set of a weapon; any other skill stays one of every set.
 *
 * @phpstan-import-type Source from SkillSource
 */
final readonly class UpgradeV7ToV8 implements PlanUpgrade
{
    /**
     * @param  ?GrantedSkills  $granted  what the plan's own game era grants; null for the live one
     */
    public function __construct(private ?GrantedSkills $granted = null) {}

    public function from(): int
    {
        return 7;
    }

    public function upgrade(array $data): array
    {
        $granted = $this->granted ?? app(GrantedSkills::class);
        // What grants a skill is told by the game's ids.
        $data = new UpgradeV8ToV9($granted->icons)->upgrade($data);
        $build = is_array($data['build'] ?? null) ? $data['build'] : [];

        foreach (is_array($data['sections'] ?? null) ? $data['sections'] : [] as $key => $section) {
            if (is_array($section['gems']['groups'] ?? null) && $section['gems']['groups'] !== []) {
                $data['sections'][$key]['gems']['groups'] = $granted->withCertain($section['gems']['groups'], $build, $section);
            }
        }

        return $data;
    }
}
