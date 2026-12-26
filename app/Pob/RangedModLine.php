<?php

declare(strict_types=1);

namespace App\Pob;

use App\Pob\GameData\StatLineFormats;
use App\Pob\Uniques\UniqueModLine;

/**
 * An item line PoB exports as a range and the roll's place in it, e.g.
 * `{range:0.7}+(20-30) to Evasion Rating`, written out as the rolled line
 * ("+27 to Evasion Rating"). `{corruptedRange:1.2}` multiplies the line's numbers, as a
 * corruption does. Mirrors `itemLib.applyRange` in PathOfBuilding-PoE2's
 * src/Modules/ItemTools.lua; only a line the game's descriptions lack is rounded by the
 * decimals its bounds are written with.
 *
 * @phpstan-import-type NumberFormat from StatLineFormats
 */
final readonly class RangedModLine
{
    /** Where PoB places a roll it has no position for. */
    private const float DEFAULT_POSITION = 0.5;

    private const string TOKEN = '/([+-]?)\(('.StatLineFormats::NUMBER.')-('.StatLineFormats::NUMBER.')\)|'.StatLineFormats::NUMBER.'/';

    public function __construct(private StatLineFormats $formats) {}

    /** The line without its tags, its numbers rolled; one that needs no rolling keeps its tags. */
    public function resolve(string $line): string
    {
        $positions = self::tag($line, 'range');
        $multiplier = self::tag($line, 'corruptedRange')[0] ?? 1.0;

        if ($positions === [] && $multiplier === 1.0) {
            return $line;
        }

        $text = trim((string) preg_replace('/\{[^}]*\}/', '', $line));
        [$template, $numbers] = $this->numbers($text, $positions);
        $formats = $this->formats->of(vsprintf($template, array_fill(0, count($numbers), '0')));
        $hasRange = array_any($numbers, static fn (array $number): bool => $number['ranged']);
        $shown = [];

        foreach ($numbers as $i => $number) {
            $format = $formats[$i] ?? null;
            // Of a line the descriptions lack, PoB takes its ranges for the stat's numbers, or
            // the first number where it has none.
            $isStat = $number['ranged'] || ($formats === null && ! $hasRange && $i === 0);

            $shown[] = ($number['plus'] && $number['value'] > 0 ? '+' : '').match (true) {
                $format !== null => self::write($number['value'], $format, $multiplier),
                $isStat => (string) round(round($number['value'], $number['decimals']) * $multiplier, $number['decimals']),
                default => $number['text'],
            };
        }

        return vsprintf($template, $shown);
    }

    /**
     * The line as a sprintf template of its numbers, a negative percentage already worded as
     * its opposite: "-6% reduced" is "6% increased".
     *
     * @param  list<float>  $positions
     * @return array{string, list<array{value: float, text: string, plus: bool, ranged: bool, decimals: int}>}
     */
    private function numbers(string $text, array $positions): array
    {
        $numbers = [];
        $index = 0;
        $shared = count($positions) === 1 ? $positions[0] : self::DEFAULT_POSITION;

        $template = (string) preg_replace_callback(
            self::TOKEN,
            static function (array $match) use (&$numbers, &$index, $positions, $shared): string {
                if (! isset($match[2])) {
                    $numbers[] = ['value' => (float) $match[0], 'text' => $match[0], 'plus' => false, 'ranged' => false, 'decimals' => self::decimals($match[0])];

                    return '%s';
                }

                [, $sign, $from, $to] = $match;
                $value = (float) $from + ($positions[$index++] ?? $shared) * ((float) $to - (float) $from);
                $numbers[] = [
                    'value' => $sign === '-' ? 0.0 - $value : $value,
                    'text' => '',
                    'plus' => $sign === '+',
                    'ranged' => true,
                    'decimals' => max(self::decimals($from), self::decimals($to)),
                ];

                return '%s';
            },
            str_replace('%', '%%', $text),
        );

        $number = 0;
        $template = (string) preg_replace_callback(
            '/%s(?:(%%) (increased|reduced|more|less)\b)?/',
            static function (array $match) use (&$numbers, &$number): string {
                $i = $number++;

                if (! isset($match[2]) || $numbers[$i]['value'] >= 0) {
                    return $match[0];
                }

                $numbers[$i]['value'] = abs($numbers[$i]['value']);
                $numbers[$i]['text'] = ltrim($numbers[$i]['text'], '-');

                return '%s%% '.UniqueModLine::ANTONYMS[$match[2]];
            },
            $template,
        );

        return [$template, $numbers];
    }

    /**
     * PoB's `itemLib.formatValue`: rounded in the stat's own units, then in the shown ones.
     *
     * @param  NumberFormat  $format
     */
    private static function write(float $value, array $format, float $multiplier): string
    {
        // PoB passes the roll on as text, which holds 14 digits: 0.325, not 0.32499999999999996.
        $units = round((float) sprintf('%.14G', $value) * $format['units']);

        if ($multiplier !== 1.0) {
            $units = (float) (int) ($units * $multiplier + 0.5);
        }

        $shown = $units / $format['units'];

        if ($format['decimals'] !== null && ! $format['ifRequired']) {
            return sprintf('%.'.$format['decimals'].'f', round($shown, $format['decimals']));
        }

        return (string) round($shown, $format['decimals'] ?? min(2, (int) floor(log10($format['units']) + 0.001)));
    }

    /**
     * @return list<float>
     */
    private static function tag(string $line, string $name): array
    {
        return preg_match('/\{'.$name.':([^}]+)\}/', $line, $match) === 1
            ? array_map(floatval(...), explode(',', $match[1]))
            : [];
    }

    private static function decimals(string $number): int
    {
        return strlen(explode('.', $number)[1] ?? '');
    }
}
