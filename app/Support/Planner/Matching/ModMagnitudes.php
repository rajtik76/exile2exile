<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

use App\Pob\Uniques\UniqueModLine;

/**
 * What raises the modifiers of an item above their rolls, to show a roll as the
 * item does and to find the roll behind a line that shows it: its modifiers of modifiers ("29% increased Explicit Resistance Modifier
 * magnitudes", by the `raises` mod-extractor gives their rolls) and its Catalyst. The rule is
 * tooltip-core's ("A mod that raises other mods" in its README): the percents add up and
 * the raw value is rounded towards zero before the line's unit applies ({@see RollUnit}).
 *
 * @phpstan-type Raise array{tags: list<string>, implicits: bool, explicits: bool, generationType?: string, percent: int, isCatalyst?: true, ...}
 */
final readonly class ModMagnitudes
{
    /** Rounding error allowed under a whole number. */
    private const float EPSILON = 0.001;

    /** A stat's tokens: a range or a placeholder for a roll, a bare number for a fixed one. */
    private const string TOKEN = '/\((-?\d+(?:\.\d+)?)-(-?\d+(?:\.\d+)?)\)|#|\d+(?:\.\d+)?/';

    private const string NUMBER = '/\d+(?:\.(\d+))?/';

    /**
     * @param  list<Raise>  $raises
     * @param  list<string>  $taggedLines
     */
    private function __construct(private array $raises, private array $taggedLines = [], private bool $areRolled = false) {}

    /**
     * @param  list<string>  $lines  the item's lines
     * @param  iterable<array<string, mixed>>  $mods  the mods it may have that raise others
     * @param  array{tags: list<string>, implicits: bool, explicits: bool, ...}|null  $qualityType  what its Catalyst raises (item-extractor's `qualityTypes`)
     * @param  list<string>  $taggedLines  the lines without its quality in them, which Path of Building adds by their tags
     * @param  bool  $areRolled  whether those lines are without what its modifiers raise too
     */
    public static function of(array $lines, iterable $mods, ?array $qualityType = null, int $quality = 0, array $taggedLines = [], bool $areRolled = false): self
    {
        $byTemplate = [];

        foreach ($mods as $mod) {
            $roll = self::raisingRoll($mod);

            if ($roll !== null) {
                $byTemplate[ModLineText::template(implode("\n", $mod['stats'] ?? []))] ??= $roll;
            }
        }

        $raises = $qualityType === null || $quality === 0 ? [] : [[...$qualityType, 'percent' => $quality, 'isCatalyst' => true]];

        foreach ($lines as $line) {
            $roll = $byTemplate[ModLineText::template($line)] ?? null;

            if ($roll !== null) {
                // One worded without its number ("are doubled") has a fixed value.
                $raises[] = [...$roll['raises'], 'percent' => (int) (ModLineText::numbers($line)[0] ?? $roll['min'])];
            }
        }

        return new self($raises, $taggedLines, $areRolled);
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * The roll of a mod that raises other mods, null for one without.
     *
     * @param  array<string, mixed>  $mod
     * @return array{raises: array{tags: list<string>, implicits: bool, explicits: bool, generationType?: string}, min: int|float, ...}|null
     */
    public static function raisingRoll(array $mod): ?array
    {
        return array_find($mod['rawRolls'] ?? $mod['rolls'] ?? [], static fn (array $roll): bool => isset($roll['raises']));
    }

    /**
     * How many times its roll a modifier shows.
     *
     * @param  array{tagIds?: list<string>, type?: string, generationType?: ?string, rawRolls?: list<array{scalable?: bool, ...}>|null, rolls?: list<array{scalable?: bool, ...}>|null, ...}  $mod
     * @param  bool  $isTagged  whether its lines are without the Catalyst's quality (see {@see isTagged})
     */
    public function scaleOf(array $mod, bool $isTagged = false, bool $isImplicit = false): float
    {
        $rolls = $mod['rawRolls'] ?? $mod['rolls'] ?? [];

        // A part the game does not scale is a hidden stat or a number of the wording.
        if ($this->isNone() || ($rolls !== [] && array_all($rolls, static fn (array $roll): bool => ($roll['scalable'] ?? true) === false))) {
            return 1.0;
        }

        $type = $mod['generationType'] ?? ucfirst($mod['type'] ?? '');
        $applied = array_filter($this->raises, fn (array $raise): bool => $raise[$isImplicit ? 'implicits' : 'explicits']
            && ! ($isTagged && ($this->areRolled || isset($raise['isCatalyst'])))
            && ($raise['generationType'] ?? $type) === $type
            && ($raise['tags'] === [] || array_intersect($raise['tags'], $mod['tagIds'] ?? []) !== []));

        return 1 + array_sum(array_column($applied, 'percent')) / 100;
    }

    /** Whether a line is without the Catalyst's quality. */
    public function isTagged(string $line): bool
    {
        return in_array($line, $this->taggedLines, true);
    }

    public function isNone(): bool
    {
        return $this->raises === [];
    }

    /**
     * A line as rolled, by the mod among the records it is worded as; as shown where none
     * explains it.
     *
     * @param  array<string, array<string, mixed>>  $records  by mod id
     * @param  list<string>  $implicits  the ids of those that are implicits
     */
    public function rolledLine(string $line, array $records, array $implicits = []): string
    {
        if ($this->isNone()) {
            return $line;
        }

        foreach ($records as $id => $record) {
            $stat = self::statOf($line, $record);
            $rolled = $stat === null ? null : self::unscaled($line, $this->scaleOf($record, $this->isTagged($line), in_array($id, $implicits, true)), $stat, $record['rolls'] ?? []);

            if ($rolled !== null) {
                return $rolled;
            }
        }

        return $line;
    }

    /**
     * A mod's line at its rolls as the item shows it. One still in its range stays.
     *
     * @param  array<string, mixed>  $mod
     */
    public function raisedLine(string $line, array $mod, bool $isImplicit = false): string
    {
        $scale = $this->scaleOf($mod, isImplicit: $isImplicit);
        $stat = self::statOf($line, $mod) ?? '';

        if ($scale === 1.0 || preg_match('/\(-?[\d.]+-[\d.]+\)/', $line) === 1) {
            return $line;
        }

        $numbers = self::numbersOf($line, $stat, $mod['rolls'] ?? []);
        $index = 0;

        return (string) preg_replace_callback(self::NUMBER, static function (array $match) use ($scale, $numbers, &$index): string {
            $number = $numbers[$index++] ?? ['unit' => RollUnit::ofDecimals(strlen($match[1] ?? '')), 'roll' => null, 'isRaised' => true];

            return $number['isRaised'] ? (string) self::raised((float) $match[0], $scale, $number['unit']) : $match[0];
        }, $line);
    }

    /**
     * What each number of a line stands for by its mod's wording and rolls, in order: one of
     * the wording itself ("per 100 maximum Mana") or of a roll the game does not scale is not
     * raised. None where line and wording do not match up.
     *
     * @param  list<array<string, mixed>>  $rolls
     * @return list<array{unit: RollUnit, roll: array<string, mixed>|null, isRaised: bool}>
     */
    private static function numbersOf(string $line, string $stat, array $rolls): array
    {
        preg_match_all(self::TOKEN, $stat, $tokens, PREG_SET_ORDER);

        if (count($tokens) !== preg_match_all(self::NUMBER, $line)) {
            return [];
        }

        return array_map(static function (array $token) use ($rolls): array {
            $isRange = isset($token[1], $token[2]);
            [$low, $high] = isset($token[1], $token[2]) ? [$token[1], $token[2]] : [$token[0], $token[0]];
            $ends = array_map(floatval(...), RollUnit::unsigned((float) $low, (float) $high));
            $roll = $token[0] === '#' ? null : array_find($rolls, static fn (array $roll): bool => array_map(floatval(...), RollUnit::bounds($roll)) === $ends);

            return [
                'unit' => $roll !== null ? RollUnit::of($roll) : RollUnit::ofDecimals(max(self::decimalsOf($low), self::decimalsOf($high))),
                'roll' => $roll,
                'isRaised' => ($roll !== null || $isRange || $token[0] === '#') && ($roll['scalable'] ?? true) !== false,
            ];
        }, $tokens);
    }

    private static function decimalsOf(string $number): int
    {
        return strlen(explode('.', $number)[1] ?? '');
    }

    /** A raw value raised, rounded towards zero as the game does before the line's unit applies. */
    public static function raisedRaw(int|float $raw, float $scale): int
    {
        return ($raw < 0 ? -1 : 1) * (int) floor(abs($raw) * $scale + self::EPSILON);
    }

    /**
     * The stat line of the mod a shown line is worded as. A roll below zero turns the word
     * around: "20% reduced" is -20 of a "(-30-30)% increased".
     *
     * @param  array<string, mixed>  $mod
     */
    private static function statOf(string $line, array $mod): ?string
    {
        $templates = [ModLineText::template($line), strtr(ModLineText::template($line), UniqueModLine::ANTONYMS)];

        return array_find($mod['stats'] ?? [], static fn (string $stat): bool => in_array(ModLineText::template($stat), $templates, true));
    }

    /** What a shown roll shows as at the scale. */
    public static function raised(int|float $roll, float $scale, RollUnit $unit): int|float
    {
        return $scale === 1.0 ? $roll : $unit->shown(self::raisedRaw($unit->raw($roll), $scale));
    }

    /**
     * The roll, as its line shows it, that shows as the value at the scale; null where none
     * does. Of several, as a line that rounds leaves, the middle one, in the range if any is.
     *
     * @param  array<string, mixed>|null  $range  the roll it is of
     */
    public static function roll(int|float $shown, float $scale, RollUnit $unit, ?array $range = null): int|float|null
    {
        if ($scale === 1.0) {
            return $shown;
        }

        if ($scale <= 0) {
            return null;
        }

        $near = (int) round($unit->raw($shown) / $scale);
        $reach = (int) ceil($unit->rawPerStep() / $scale) + 1;
        $rolls = array_values(array_filter(
            range($near - $reach, $near + $reach),
            static fn (int $raw): bool => abs($unit->shown(self::raisedRaw($raw, $scale)) - $shown) < self::EPSILON,
        ));

        if ($range !== null) {
            [$min, $max] = RollUnit::bounds($range);
            $within = array_values(array_filter($rolls, static fn (int $raw): bool => abs($unit->shown($raw)) >= $min && abs($unit->shown($raw)) <= $max));
            $rolls = $within === [] ? $rolls : $within;
        }

        return $rolls === [] ? null : $unit->shown($rolls[intdiv(count($rolls) - 1, 2)]);
    }

    /**
     * The line as rolled, null where no roll shows as it does at the scale.
     *
     * @param  list<array<string, mixed>>  $rolls  the mod's
     */
    public static function unscaled(string $line, float $scale, string $stat = '', array $rolls = []): ?string
    {
        $numbers = self::numbersOf($line, $stat, $rolls);
        $isReachable = true;
        $index = 0;

        $rolled = (string) preg_replace_callback(self::NUMBER, static function (array $match) use ($scale, $numbers, &$isReachable, &$index): string {
            $number = $numbers[$index++] ?? ['unit' => RollUnit::ofDecimals(strlen($match[1] ?? '')), 'roll' => null, 'isRaised' => true];

            if (! $number['isRaised']) {
                return $match[0];
            }

            $roll = self::roll(ModLineText::asWhole((float) $match[0]), $scale, $number['unit'], $number['roll']);
            [$least, $most] = $number['roll'] === null ? [null, null] : RollUnit::bounds($number['roll']);
            // A roll of one value can be no other.
            $isReachable = $isReachable && $roll !== null && ($least === null || $least !== $most || $roll == $least);

            return (string) $roll;
        }, $line);

        return $isReachable ? $rolled : null;
    }
}
