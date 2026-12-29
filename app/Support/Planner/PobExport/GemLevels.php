<?php

declare(strict_types=1);

namespace App\Support\Planner\PobExport;

use App\Pob\IconResolver;

/**
 * The level Path of Building gets of a skill whose level the plan does not say: it cannot
 * load a gem without one.
 */
final readonly class GemLevels
{
    public function __construct(private IconResolver $icons) {}

    /** The highest level of a gem a character of the level can use, the gem's own highest where that is not known. */
    public function usable(string $gemId, ?int $characterLevel): int
    {
        $limits = $this->icons->gemLimits($gemId);
        [$least, $most] = [$limits['minLevel'] ?? 1, $limits['level'] ?? 1];

        if ($characterLevel === null) {
            return $most;
        }

        $usable = array_filter(
            $this->icons->gemRequirementsByLevel($gemId),
            static fn (array $requirement, int $level): bool => $level <= $most && $requirement['requiredLevel'] <= $characterLevel,
            ARRAY_FILTER_USE_BOTH,
        );

        return max([$least, ...array_keys($usable)]);
    }

    /** The same of the skill an item's "Grants Skill" line names; null for one of a single level. */
    public function ofGranted(string $skillName, ?int $characterLevel): ?int
    {
        $gemId = $this->icons->skillGemKey($skillName);

        $limits = $gemId === null ? null : $this->icons->gemLimits($gemId);

        return $limits === null || $limits['minLevel'] === $limits['level'] ? null : $this->usable($gemId, $characterLevel);
    }
}
