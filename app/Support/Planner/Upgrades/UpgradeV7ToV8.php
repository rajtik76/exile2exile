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
final class UpgradeV7ToV8 implements PlanUpgrade
{
    public function from(): int
    {
        return 7;
    }

    public function upgrade(array $data): array
    {
        $build = is_array($data['build'] ?? null) ? $data['build'] : [];

        foreach (is_array($data['sections'] ?? null) ? $data['sections'] : [] as $key => $section) {
            if (is_array($section['gems']['groups'] ?? null) && $section['gems']['groups'] !== []) {
                $data['sections'][$key]['gems']['groups'] = $this->withSources($section['gems']['groups'], app(GrantedSkills::class)->certain($build, $section));
            }
        }

        return $data;
    }

    /**
     * @param  array<array-key, mixed>  $groups
     * @param  array<string, Source>  $sources  by the gem of the skill
     * @return array<array-key, mixed>
     */
    private function withSources(array $groups, array $sources): array
    {
        $skills = array_map(static fn (mixed $group): ?string => $group['gems'][0]['id'] ?? null, $groups);

        foreach ($skills as $index => $skill) {
            $source = $sources[$skill ?? ''] ?? null;

            // Of two copies of a skill, which one is the granted is not known.
            if ($source !== null && count(array_keys($skills, $skill, true)) === 1) {
                $set = SkillSource::weaponSet($source);
                $groups[$index] = [...$groups[$index], 'source' => $source, ...($set === null ? [] : ['weaponSets' => [$set]])];
            }
        }

        return $groups;
    }
}
