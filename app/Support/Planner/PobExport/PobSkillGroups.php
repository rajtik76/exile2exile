<?php

declare(strict_types=1);

namespace App\Support\Planner\PobExport;

use App\Pob\IconResolver;
use App\Support\Markdown\ReferenceText;

/**
 * A phase's gem groups as Path of Building saves them.
 *
 * @phpstan-import-type PobGroup from PobBuildXml
 *
 * @phpstan-type PlannedGem array{type: string, id: string, level?: int, quality?: int, corrupted?: true, levelFromCorruption?: int}
 * @phpstan-type GemSection array{characterLevel: ?int, groups: list<array{gems: list<PlannedGem>, ...}>, ...}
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
     * @param  SkillSources  $sources  what grants skills in the phase, each taken by the group it is for
     * @return list<PobGroup>
     */
    public function of(array $section, SkillSources $sources): array
    {
        $references = new ReferenceText($this->icons);
        $groups = [];

        foreach ($section['groups'] as $group) {
            $gems = [];

            foreach ($group['gems'] as $gem) {
                $gems[] = [
                    'name' => $references->name($gem),
                    'itemId' => $this->icons->gemItemId($gem['id']) ?? self::GEM_PATH.$gem['id'],
                    'level' => $gem['level'] ?? ($this->isSupport($gem['id']) ? 1 : $this->levels->usable($gem['id'], $section['characterLevel'])),
                    'quality' => $gem['quality'] ?? 0,
                    'corrupted' => $gem['corrupted'] ?? false,
                    'levelFromCorruption' => $gem['levelFromCorruption'] ?? 0,
                ];
            }

            $source = isset($group['gems'][0]) ? $sources->take($group['gems'][0]['id']) : null;
            $groups[] = ['gems' => $gems, 'source' => $source['source'] ?? null, 'slot' => $source['slot'] ?? null];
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
