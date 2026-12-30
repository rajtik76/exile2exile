<?php

declare(strict_types=1);

namespace App\Support\Planner;

/**
 * The part picked of each skill of a planned gem that has several (Bonestorm's "Projectile"
 * and "Explosion"), as Path of Building has it: by GGG's id of the skill, the first part 1.
 */
final class GemParts
{
    /** Most skills one gem has a part picked of. */
    private const int MAX_SKILLS = 20;

    /**
     * @return array<string, int>
     */
    public static function canonical(mixed $parts): array
    {
        $kept = array_filter(
            is_array($parts) ? $parts : [],
            static fn (mixed $part, int|string $skill): bool => is_numeric($part) && (int) $part > 0 && preg_match('/^[A-Za-z]\w{0,119}$/', (string) $skill) === 1,
            ARRAY_FILTER_USE_BOTH,
        );

        return array_map(intval(...), array_slice($kept, 0, self::MAX_SKILLS, true));
    }
}
