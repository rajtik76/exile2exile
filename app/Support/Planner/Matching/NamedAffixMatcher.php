<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

use App\Pob\Data\EquippedItem;
use App\Pob\ModCatalogue;
use App\Pob\Sanctified;

/**
 * Places the affixes an item names by id (Path of Building's "Prefix: " and "Suffix: "
 * lines, see {@see EquippedItem::$affixes}) on the lines they show. A hybrid's lines may
 * stand apart, and two affixes may be worded alike: each takes the lines closest to the
 * rolls it is exported with. What it leaves is for {@see AffixMatcher} to explain.
 */
final readonly class NamedAffixMatcher
{
    /** Where PoB places a roll it exports no position for. */
    private const float DEFAULT_POSITION = 0.5;

    /** Most lines worded alike one stat is tried on: real items have two or three. */
    private const int MAX_LINES_PER_STAT = 6;

    /** Most ways an affix's lines are put together. */
    private const int MAX_ARRANGEMENTS = 1000;

    public function __construct(private ModCatalogue $mods) {}

    /**
     * @param  list<string>  $lines
     * @param  list<array{id: string, positions: list<float>}>  $affixes
     * @param  list<string>  $allowed  the ids of the affixes that go on the item
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes it takes
     * @param  bool  $sanctified  whether its values go as far as sanctifying takes them
     * @return array{MatchContext, list<string>} the item with its named affixes on, and the lines left
     */
    public function place(array $lines, array $affixes, array $allowed, array $limits, bool $sanctified = false): array
    {
        $context = new MatchContext;
        $allowed = array_flip($allowed);

        foreach ($affixes as $affix) {
            $mod = isset($allowed[$affix['id']]) ? $this->mods->resolve($affix['id']) : null;

            // An affix the planner's own rules refuse stays a line of text.
            if ($mod === null
                || $mod['stats'] === []
                || ! $context->takes($mod['type'], $limits)
                || array_intersect($mod['families'], $context->families) !== []) {
                continue;
            }

            $match = $this->closest($lines, $mod['stats'], $mod['rolls'], $affix['positions'], $sanctified ? Sanctified::rolls($mod) : null);

            if ($match === null) {
                continue;
            }

            $context->counts[$mod['type']]++;
            $context->families = [...$context->families, ...$mod['families']];
            $context->stats[] = [
                'modId' => $affix['id'],
                'values' => $match['values'],
                'text' => implode("\n", array_intersect_key($lines, array_flip($match['lines']))),
            ];
            $lines = array_diff_key($lines, array_flip($match['lines']));
        }

        return [$context, array_values($lines)];
    }

    /**
     * The lines that show the affix, one per stat, whose values are the nearest to its rolls.
     *
     * @param  array<int, string>  $lines
     * @param  list<string>  $stats
     * @param  list<array{stat: string, min: int, max: int}>  $rolls
     * @param  list<float>  $positions
     * @param  list<array{stat: string, min: int, max: int}>|null  $sanctified  the rolls as far as sanctifying takes them, null where it did not
     * @return array{lines: list<int>, values: list<int|float>}|null
     */
    private function closest(array $lines, array $stats, array $rolls, array $positions, ?array $sanctified): ?array
    {
        $best = null;

        foreach ($this->arrangements($lines, array_map(ModLineText::template(...), $stats)) as $arrangement) {
            $shown = ModLineText::rolledNumbers(implode("\n", array_map(static fn (int $line): string => $lines[$line], $arrangement)), $stats, count($rolls));
            $values = AffixMatcher::canonicalValues($rolls, $shown) ?? ($sanctified === null ? null : AffixMatcher::canonicalValues($sanctified, $shown));

            if ($values === null) {
                continue;
            }

            $distance = self::distance($rolls, $values, $positions);

            if ($best === null || $distance < $best['distance']) {
                $best = ['lines' => $arrangement, 'values' => $values, 'distance' => $distance];
            }
        }

        return $best === null ? null : ['lines' => $best['lines'], 'values' => $best['values']];
    }

    /**
     * Every way to give each template a line of its own.
     *
     * @param  array<int, string>  $lines
     * @param  list<string>  $templates
     * @return list<list<int>>
     */
    private function arrangements(array $lines, array $templates): array
    {
        $arrangements = [[]];

        foreach ($templates as $template) {
            $fits = array_slice(array_keys(array_filter($lines, static fn (string $line): bool => ModLineText::template($line) === $template)), 0, self::MAX_LINES_PER_STAT);
            $extended = [];

            foreach ($arrangements as $arrangement) {
                foreach (array_diff($fits, $arrangement) as $line) {
                    $extended[] = [...$arrangement, $line];
                }
            }

            $arrangements = array_slice($extended, 0, self::MAX_ARRANGEMENTS);
        }

        return $arrangements;
    }

    /**
     * @param  list<array{stat: string, min: int, max: int}>  $rolls
     * @param  list<int|float>  $values
     * @param  list<float>  $positions
     */
    private static function distance(array $rolls, array $values, array $positions): float
    {
        $distance = 0.0;
        $next = 0;

        foreach ($rolls as $i => $roll) {
            if ($roll['min'] === $roll['max']) {
                continue;
            }

            $position = $positions[$next++] ?? self::DEFAULT_POSITION;
            $distance += abs($values[$i] - ($roll['min'] + $position * ($roll['max'] - $roll['min'])));
        }

        return $distance;
    }
}
