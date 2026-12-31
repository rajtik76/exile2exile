<?php

declare(strict_types=1);

namespace App\Support\Planner\PobExport;

use App\Pob\IconResolver;
use App\Pob\PobName;
use App\Support\Markdown\ReferenceText;
use App\Support\Planner\GemGroupSchema;
use App\Support\Planner\SkillSource;
use App\Tree\TreeAllocation;

/**
 * A phase's gem groups as Path of Building saves them.
 *
 * @phpstan-import-type PobGroup from PobBuildXml
 * @phpstan-import-type PlannedGroup from GemGroupSchema
 *
 * @phpstan-type GemSection array{characterLevel: ?int, groups: list<PlannedGroup>, ...}
 */
final readonly class PobSkillGroups
{
    /** The path most gems are under, for one the data no longer has: PoB then finds it by its name. */
    private const string GEM_PATH = 'Metadata/Items/Gems/';

    public function __construct(
        private IconResolver $icons,
        private GemLevels $levels,
    ) {}

    /**
     * @param  GemSection  $section
     * @param  array<string, string>  $items  the items of the export by the planner's slot, each as `<id>:<name>`
     * @param  list<int>  $passives  the passives allocated
     * @return list<PobGroup>
     */
    public function of(array $section, array $items, array $passives): array
    {
        $references = new ReferenceText($this->icons);
        $groups = [];

        foreach ($section['groups'] as $group) {
            $source = isset($group['source']) ? SkillSource::toPob($group['source'], $items, $passives) : null;
            $gems = [];

            foreach ($group['gems'] as $gem) {
                $gems[] = [
                    'name' => PobName::of($references->name($gem)),
                    'itemId' => str_contains($gem['id'], '/') ? $gem['id'] : self::GEM_PATH.$gem['id'],
                    'level' => $gem['level'] ?? ($this->isSupport($gem['id']) ? 1 : $this->levels->usable($gem['id'], $section['characterLevel'])),
                    'quality' => $gem['quality'] ?? 0,
                    'corrupted' => $gem['corrupted'] ?? false,
                    'levelFromCorruption' => $gem['levelFromCorruption'] ?? 0,
                    'minion' => $gem['minion'] ?? [],
                    'parts' => $gem['parts'] ?? [],
                    'calcsParts' => $gem['calcsParts'] ?? [],
                ];
            }

            $groups[] = [
                'gems' => $gems,
                'weaponSets' => $group['weaponSets'] ?? TreeAllocation::WEAPON_SETS,
                'source' => $source['source'] ?? null,
                'slot' => $source['slot'] ?? null,
                'isMain' => isset($group['main']),
                'mainSkill' => $group['mainSkill'] ?? 1,
                'calcsMainSkill' => $group['calcsMainSkill'] ?? 1,
            ];
        }

        return $groups;
    }

    /**
     * How many skills of the phase have no level in the plan.
     *
     * @param  GemSection  $section
     */
    public function withoutLevel(array $section): int
    {
        return count(array_filter(
            array_merge([], ...array_column($section['groups'], 'gems')),
            fn (array $gem): bool => ! isset($gem['level']) && ! $this->isSupport($gem['id']),
        ));
    }

    private function isSupport(string $gemId): bool
    {
        return ! ($this->icons->gemLimits($gemId)['corruptible'] ?? true);
    }
}
