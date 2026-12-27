<?php

declare(strict_types=1);

namespace App\Support\Planner;

/**
 * The level, quality and corruption an author may give a planned gem: each stored only
 * where given, so "not given" is never mistaken for 0. `level` is the gem's own, what
 * corruption adds or takes is apart in `levelFromCorruption`, as gem-core's
 * `SkillInstance` has them.
 *
 * @phpstan-type Values array{level?: int, quality?: int, corrupted?: true, levelFromCorruption?: int}
 * @phpstan-type Limits array{minLevel: int, level: int, corruptible: bool, levelFromCorruption: int, quality: int}
 */
final class GemValues
{
    /**
     * @param  array<array-key, mixed>  $gem
     * @return Values
     */
    public static function canonical(array $gem): array
    {
        $int = static fn (string $key): ?int => is_numeric($gem[$key] ?? null) ? (int) $gem[$key] : null;
        $level = $int('level');
        $quality = $int('quality');
        $change = $int('levelFromCorruption');
        $values = [];

        if ($level !== null && $level > 0) {
            $values['level'] = $level;
        }

        if ($quality !== null && $quality >= 0) {
            $values['quality'] = $quality;
        }

        if (($gem['corrupted'] ?? false) === true) {
            $values['corrupted'] = true;

            // A change of no known level says nothing.
            if ($change !== null && $change !== 0 && isset($values['level'])) {
                $values['levelFromCorruption'] = $change;
            }
        }

        return $values;
    }

    /**
     * The values as a reader sees them, the level the one the gem works at: "level 21 with
     * +1 from corruption, 23% quality, corrupted". Empty for a gem without any.
     *
     * @param  Values  $values
     */
    public static function text(array $values): string
    {
        $change = $values['levelFromCorruption'] ?? 0;

        return implode(', ', array_filter([
            isset($values['level']) ? 'level '.($values['level'] + $change).($change === 0 ? '' : sprintf(' with %+d from corruption', $change)) : null,
            isset($values['quality']) ? "{$values['quality']}% quality" : null,
            isset($values['corrupted']) ? 'corrupted' : null,
        ]));
    }

    /**
     * The values of a gem an export does not say is corrupted, though only corruption
     * reaches them: a level 21 becomes 20 and 1 from corruption, a quality of 21-23% stays
     * on a corrupted gem. Values no corruption reaches are left as they are.
     *
     * @param  Values  $values
     * @param  Limits|null  $plain  the gem's limits uncorrupted
     * @param  Limits|null  $corrupted  and corrupted
     * @return Values
     */
    public static function withImpliedCorruption(array $values, ?array $plain, ?array $corrupted): array
    {
        if ($plain === null || $corrupted === null) {
            return $values;
        }

        $over = ($values['level'] ?? 0) - $plain['level'];

        if ($over > 0 && $over <= $corrupted['levelFromCorruption'] && ! isset($values['levelFromCorruption'])) {
            $values = [...$values, 'level' => $plain['level'], 'corrupted' => true, 'levelFromCorruption' => $over];
        }

        $quality = $values['quality'] ?? 0;

        if ($quality > $plain['quality'] && $quality <= $corrupted['quality']) {
            $values['corrupted'] = true;
        }

        return self::canonical($values);
    }

    /**
     * What of the values the gem cannot have, by the key of each.
     *
     * @param  Values  $values
     * @param  Limits|null  $limits  the gem's, corrupted or not as the values say (GemCatalog::limits); null checks nothing
     * @return array<string, string>
     */
    public static function problems(array $values, ?array $limits): array
    {
        if ($limits === null) {
            return [];
        }

        $problems = [];
        $level = $values['level'] ?? null;
        $quality = $values['quality'] ?? 0;
        $change = $values['levelFromCorruption'] ?? 0;

        if ($level !== null && $level > $limits['level']) {
            $problems['level'] = "level {$level} is over its highest, {$limits['level']}";
        }

        if ($level !== null && $level < $limits['minLevel']) {
            $problems['level'] = "level {$level} is under its lowest, {$limits['minLevel']}";
        }

        if ($quality > $limits['quality']) {
            $problems['quality'] = "quality {$quality}% is over its highest, {$limits['quality']}%";
        }

        if (isset($values['corrupted']) && ! $limits['corruptible']) {
            $problems['corrupted'] = 'it cannot be corrupted';
        }

        if (abs($change) > $limits['levelFromCorruption'] || ($level !== null && $level + $change < 1)) {
            $problems['levelFromCorruption'] = "corruption cannot change its level by {$change}";
        }

        return $problems;
    }
}
