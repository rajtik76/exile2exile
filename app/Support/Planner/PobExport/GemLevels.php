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

    /**
     * The level of the skill an item's "Grants Skill" line names: the item's own, else the
     * highest usable or its gem's in the plan if that is higher (a gem is held to the
     * character's level, which may be below the item's); null for one of a single level.
     *
     * @param  array<string, int>  $own  the item's, by gem
     * @param  array<string, int>  $planned  the plan's skills', by gem
     */
    public function ofGranted(string $skillName, ?int $characterLevel, array $own = [], array $planned = []): ?int
    {
        $gemId = $this->icons->skillGemKey($skillName, array_keys($own));

        if (isset($own[$gemId ?? ''])) {
            return $own[$gemId];
        }

        $limits = $gemId === null ? null : $this->icons->gemLimits($gemId);

        return $limits === null || $limits['minLevel'] === $limits['level'] ? null : max($this->usable($gemId, $characterLevel), $planned[$gemId] ?? 0);
    }
}
