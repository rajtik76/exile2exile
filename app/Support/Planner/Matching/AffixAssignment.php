<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

use Closure;

/**
 * The set of affixes that explains the most of an item's lines, for an item the matcher's one
 * pass leaves lines of: a hybrid's lines need not be next to each other ("32% increased
 * Armour" and, four lines on, "+58 to Stun Threshold"), and the first affix a line fits may
 * take the place another line needs.
 *
 * @phpstan-import-type AffixCandidate from AffixMatcher
 *
 * @phpstan-type Option array{covers: list<int>, type: string, cost: int, id: string, values: list<int|float>, families: list<string>, text: string, shown: string}
 */
final class AffixAssignment
{
    /** How many sets are tried at most: an item has few that fit, a broken one must not take forever. */
    private const int MAX_STEPS = 20000;

    /** Of how many places one affix is tried at most: lines worded alike multiply them. */
    private const int MAX_WINDOWS = 200;

    /** @var array{left: int, cost: int, chosen: list<Option>}|null */
    private ?array $best = null;

    private int $steps = 0;

    /**
     * @param  list<string>  $lines
     * @param  list<list<Option>>  $optionsOf  the options that explain each line
     * @param  array{prefix: int, suffix: int, total?: int}  $limits
     */
    private function __construct(private readonly array $lines, private readonly array $optionsOf, private readonly array $limits) {}

    /**
     * The affixes placed beside those of `$placed`, and the lines none explains.
     *
     * @param  list<string>  $lines
     * @param  list<AffixCandidate>  $candidates
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes the item takes
     * @param  Closure(list<string>, AffixCandidate): (array{id: string, values: list<int|float>, families: list<string>, text: string, shown: string}|null)  $read  the affix read off just those lines
     * @param  Closure(string, AffixCandidate): bool  $isOdd  whether the affix is one the line is not said to be of
     * @return array{MatchContext, list<string>}
     */
    public static function of(array $lines, array $candidates, array $limits, MatchContext $placed, Closure $read, Closure $isOdd): array
    {
        $templates = array_map(ModLineText::template(...), $lines);
        $optionsOf = array_fill(0, count($lines), []);

        foreach ($candidates as $candidate) {
            foreach (self::windows($candidate['statTemplates'], $templates) as $covers) {
                $affix = $read(array_map(static fn (int $line): string => $lines[$line], $covers), $candidate);

                if ($affix === null) {
                    continue;
                }

                $odd = count(array_filter($covers, static fn (int $line): bool => $isOdd($lines[$line], $candidate)));

                foreach ($covers as $line) {
                    $optionsOf[$line][] = [...$affix, 'covers' => $covers, 'type' => $candidate['type'], 'cost' => $odd];
                }
            }
        }

        $search = new self($lines, $optionsOf, $limits);
        $search->from(0, [], $placed->counts, $placed->families, [], 0, 0);
        $context = clone $placed;
        $covered = [];

        foreach ($search->best['chosen'] ?? [] as $option) {
            $context->counts[$option['type']]++;
            $context->families = [...$context->families, ...$option['families']];
            $context->stats[] = ['modId' => $option['id'], 'values' => $option['values'], 'text' => $option['text'], 'shown' => $option['shown']];
            $covered = [...$covered, ...$option['covers']];
        }

        return [$context, array_values(array_diff_key($lines, array_flip($covered)))];
    }

    /**
     * The lines, by their places, a candidate's stats may be: one for each, in the order of its
     * stats.
     *
     * @param  list<string>  $statTemplates
     * @param  list<string>  $templates
     * @return list<list<int>>
     */
    private static function windows(array $statTemplates, array $templates): array
    {
        $windows = [[]];

        foreach ($statTemplates as $statTemplate) {
            $places = array_keys($templates, $statTemplate, true);
            $longer = [];

            foreach ($windows as $window) {
                foreach (array_diff($places, $window) as $place) {
                    $longer[] = [...$window, $place];
                }

                if (count($longer) >= self::MAX_WINDOWS) {
                    break;
                }
            }

            $windows = array_slice($longer, 0, self::MAX_WINDOWS);
        }

        return $windows;
    }

    /**
     * Every way to explain the lines from the given one on, the best kept: the fewest lines
     * left, then the fewest affixes a line is not said to be of, then the fewest affixes.
     *
     * @param  array<int, true>  $covered
     * @param  array<string, int>  $counts
     * @param  list<string>  $families
     * @param  list<Option>  $chosen
     */
    private function from(int $line, array $covered, array $counts, array $families, array $chosen, int $left, int $cost): void
    {
        if (++$this->steps > self::MAX_STEPS || ($this->best !== null && $left > $this->best['left'])) {
            return;
        }

        while (isset($covered[$line])) {
            $line++;
        }

        if ($line >= count($this->lines)) {
            if ($this->best === null || [$left, $cost, count($chosen)] < [$this->best['left'], $this->best['cost'], count($this->best['chosen'])]) {
                $this->best = ['left' => $left, 'cost' => $cost, 'chosen' => $chosen];
            }

            return;
        }

        foreach ($this->optionsOf[$line] as $option) {
            $taken = [...$counts, $option['type'] => $counts[$option['type']] + 1];

            if (! MatchContext::fits($taken, $this->limits)
                || array_intersect($option['families'], $families) !== []
                || array_any($option['covers'], static fn (int $other): bool => isset($covered[$other]))) {
                continue;
            }

            $this->from($line + 1, $covered + array_fill_keys($option['covers'], true), $taken, [...$families, ...$option['families']], [...$chosen, $option], $left, $cost + $option['cost']);
        }

        $this->from($line + 1, $covered + [$line => true], $counts, $families, $chosen, $left + 1, $cost);
    }
}
