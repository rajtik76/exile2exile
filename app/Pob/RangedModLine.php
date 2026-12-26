<?php

declare(strict_types=1);

namespace App\Pob;

use App\Pob\Uniques\UniqueModLine;

/**
 * An item line PoB exports as a range and the roll's place in it, e.g.
 * `{range:0.7}+(20-30) to Evasion Rating`, written out as the rolled line
 * ("+27 to Evasion Rating"). Mirrors `itemLib.applyRange` in PathOfBuilding-PoE2's
 * src/Modules/ItemTools.lua; a roll keeps as many decimals as its bounds are written with.
 */
final class RangedModLine
{
    /** Where PoB places a roll it has no position for. */
    private const float DEFAULT_POSITION = 0.5;

    private const string RANGE = '/([+-]?)\((-?\d+(?:\.\d+)?)-(-?\d+(?:\.\d+)?)\)(?:% (increased|reduced|more|less)\b)?/';

    /** The line with its ranges rolled; one without a `{range:}` tag is returned as it is. */
    public static function resolve(string $line): string
    {
        if (preg_match('/\{range:([^}]*)\}/', $line, $tag) !== 1) {
            return $line;
        }

        $positions = array_map(floatval(...), explode(',', $tag[1]));
        $shared = count($positions) === 1 ? $positions[0] : self::DEFAULT_POSITION;
        $index = 0;

        return preg_replace_callback(
            self::RANGE,
            static function (array $match) use ($positions, $shared, &$index): string {
                return self::roll($match, $positions[$index++] ?? $shared);
            },
            $line,
        ) ?? $line;
    }

    /**
     * @param  array<int, string>  $match  sign, both bounds and the word after the percentage, if any
     */
    private static function roll(array $match, float $position): string
    {
        [, $sign, $from, $to] = $match;
        $word = $match[4] ?? null;

        $value = round(
            (float) $from + $position * ((float) $to - (float) $from),
            max(self::decimals($from), self::decimals($to)),
        );

        if ($sign === '-') {
            $value = 0.0 - $value;
        }

        if ($word === null) {
            return ($sign === '+' && $value > 0 ? '+' : '').$value;
        }

        // A negative percentage is worded as its opposite: "-6% reduced" is "6% increased".
        return $value < 0
            ? abs($value).'% '.UniqueModLine::ANTONYMS[$word]
            : ($sign === '+' && $value > 0 ? '+' : '').$value.'% '.$word;
    }

    private static function decimals(string $number): int
    {
        return strlen(explode('.', $number)[1] ?? '');
    }
}
