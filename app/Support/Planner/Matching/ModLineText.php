<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

use App\Pob\ModCatalogue;

/**
 * Text helpers for rendered mod lines: collapsing a line to its number-free template
 * and pulling the rolled numbers back out, shared by the affix matcher and the
 * aggregate splitter.
 */
final class ModLineText
{
    /**
     * Collapse a stat line to a stable, number-free template: ranged rolls "(46-50)"
     * first, then any remaining bare number, both to "#". Mirrors
     * {@see ModCatalogue::previewLine} so a rendered line and an affix template compare
     * equal.
     */
    public static function template(string $stat): string
    {
        $line = (string) preg_replace('/\(-?\d+(?:\.\d+)?--?\d+(?:\.\d+)?\)/', '#', $stat);

        return (string) preg_replace('/-?\d+(?:\.\d+)?/', '#', $line);
    }

    /**
     * The numbers in a rendered mod line, in order, as ints where whole.
     *
     * @return list<int|float>
     */
    public static function numbers(string $line): array
    {
        preg_match_all('/-?\d+(?:\.\d+)?/', $line, $matches);

        return array_map(
            static fn (string $number): int|float => str_contains($number, '.') ? (float) $number : (int) $number,
            $matches[0],
        );
    }

    /**
     * The numbers of a mod's own line as it writes them, a range ("(46-50)") as one.
     *
     * @return list<string>
     */
    public static function tokens(string $stat): array
    {
        preg_match_all('/\((-?\d+(?:\.\d+)?)--?\d+(?:\.\d+)?\)|-?\d+(?:\.\d+)?/', $stat, $tokens);

        return $tokens[0];
    }

    /**
     * The numbers of a mod's shown lines that stand for its rolls: without those its wording
     * has itself ("for 4 seconds"), where it is plain which they are, every number that is no
     * range.
     *
     * @param  list<string>  $stats  the mod's own lines, in the order of the shown ones
     * @return list<int|float>
     */
    public static function rolledNumbers(string $shown, array $stats, int $rolls): array
    {
        $numbers = self::numbers($shown);
        $tokens = self::tokens(implode("\n", $stats));
        $worded = array_filter($tokens, static fn (string $token): bool => ! str_starts_with($token, '('));

        if (count($numbers) <= $rolls || count($tokens) !== count($numbers) || count($numbers) - count($worded) !== $rolls) {
            return $numbers;
        }

        return array_values(array_diff_key($numbers, $worded));
    }

    /** A float that is a whole number as int (15.0 becomes 15), anything else unchanged. */
    public static function asWhole(int|float $value): int|float
    {
        return is_float($value) && floor($value) === $value ? (int) $value : $value;
    }

    /**
     * Render a set of number-free templates back into display text by substituting each
     * "#" placeholder with the corresponding value in order, magnitude only (the
     * template's own wording already carries the sign, e.g. "reduced"). Best effort: used
     * to reconstruct a readable line for a modifier with no single literal source line -
     * an aggregate-split synthetic stat, or a stored plan being backfilled with no
     * original text - unlike a real matched line, which keeps its exact literal wording
     * instead of going through this.
     *
     * @param  list<string>  $templates
     * @param  list<int|float>  $values
     */
    public static function render(array $templates, array $values): string
    {
        $lines = [];
        $index = 0;

        foreach ($templates as $template) {
            $line = $template;

            while (str_contains($line, '#') && array_key_exists($index, $values)) {
                $line = preg_replace('/#/', (string) self::asWhole(abs($values[$index])), $line, 1) ?? $line;
                $index++;
            }

            $lines[] = $line;
        }

        return implode("\n", $lines);
    }
}
