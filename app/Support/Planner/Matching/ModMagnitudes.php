<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

/**
 * What an item's own "29% increased Explicit Resistance Modifier magnitudes" and its Catalyst
 * add to its modifiers, to find the roll behind a line that shows it. Mirrors Path of Building's
 * `ItemClass:ParseRaw` (Classes/Item.lua): a modifier with every tag named is scaled, several
 * add up and the result is rounded down.
 */
final readonly class ModMagnitudes
{
    private const string PATTERN = '/^(\d+)% (increased|reduced) Explicit ([A-Za-z ]+) Modifier magnitudes$/';

    /** Rounding error allowed under a whole number. */
    private const float EPSILON = 0.001;

    /** A stat's tokens: a range or a placeholder for a roll, a bare number for a fixed one. */
    private const string TOKEN = '/\(-?\d+(?:\.\d+)?--?\d+(?:\.\d+)?\)|#|\d+(?:\.\d+)?/';

    /**
     * @param  list<array{tags: list<string>, percent: int}>  $scales
     * @param  list<string>  $catalystTags
     * @param  list<string>  $taggedLines
     */
    private function __construct(private array $scales, private array $catalystTags = [], private int $catalystQuality = 0, private array $taggedLines = []) {}

    /**
     * @param  list<string>  $lines  an item's explicit lines
     * @param  list<string>  $catalystTags  what the Catalyst on it raises, by any of the tags
     * @param  list<string>  $taggedLines  the lines without its quality in them, which Path of Building adds by their tags
     */
    public static function of(array $lines, array $catalystTags = [], int $catalystQuality = 0, array $taggedLines = []): self
    {
        $scales = [];

        foreach ($lines as $line) {
            if (preg_match(self::PATTERN, $line, $match) === 1) {
                $scales[] = ['tags' => explode(' ', strtolower($match[3])), 'percent' => $match[2] === 'increased' ? (int) $match[1] : -(int) $match[1]];
            }
        }

        return new self($scales, $catalystTags, $catalystQuality, $taggedLines);
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * How many times its roll a modifier shows. A Catalyst adds to the same sum.
     *
     * @param  array{tagIds?: list<string>, rawRolls?: list<array{scalable?: bool, ...}>|null, rolls?: list<array{scalable?: bool, ...}>|null, ...}  $mod
     * @param  bool  $isTagged  whether its lines are without the Catalyst's quality (see {@see isTagged})
     */
    public function scaleOf(array $mod, bool $isTagged = false): float
    {
        $tags = $mod['tagIds'] ?? [];

        $rolls = $mod['rawRolls'] ?? $mod['rolls'] ?? [];

        // A part the game does not scale is a hidden stat or a number of the wording.
        if ($this->isNone() || ($rolls !== [] && array_all($rolls, static fn (array $roll): bool => ($roll['scalable'] ?? true) === false))) {
            return 1.0;
        }

        $applied = array_filter($this->scales, static fn (array $scale): bool => array_diff($scale['tags'], $tags) === []);
        $catalyst = $isTagged || array_intersect($this->catalystTags, $tags) === [] ? 0 : $this->catalystQuality;

        return 1 + (array_sum(array_column($applied, 'percent')) + $catalyst) / 100;
    }

    /** Whether a line is without the Catalyst's quality. */
    public function isTagged(string $line): bool
    {
        return in_array($line, $this->taggedLines, true);
    }

    public function isNone(): bool
    {
        return $this->scales === [] && ($this->catalystTags === [] || $this->catalystQuality === 0);
    }

    /** What raises an implicit: the modifiers of modifiers name explicit ones alone. */
    public function ofImplicits(): self
    {
        return new self([], $this->catalystTags, $this->catalystQuality, $this->taggedLines);
    }

    /**
     * A line as rolled, by the mod among the records it is worded as; as shown where none
     * explains it.
     *
     * @param  array<string, array<string, mixed>>  $records
     */
    public function rolledLine(string $line, array $records): string
    {
        if ($this->isNone()) {
            return $line;
        }

        $template = ModLineText::template($line);

        foreach ($records as $record) {
            $stat = array_find($record['stats'] ?? [], static fn (string $stat): bool => ModLineText::template($stat) === $template);
            $rolled = $stat === null ? null : self::unscaled($line, $this->scaleOf($record, $this->isTagged($line)), $stat, self::decimalsOf($record['rolls'] ?? [], $stat));

            if ($rolled !== null) {
                return $rolled;
            }
        }

        return $line;
    }

    /** What a roll shows as at the scale, to the decimals it is shown with. */
    public static function raised(int|float $roll, float $scale, int $decimals = 0): int|float
    {
        if ($scale === 1.0) {
            return $roll;
        }

        $units = 10 ** $decimals;

        return ModLineText::asWhole(($roll < 0 ? -1 : 1) * floor(abs($roll) * $units * $scale + self::EPSILON) / $units);
    }

    /**
     * The roll that shows as the value at the scale, null where none does. One with decimals
     * is kept by the game in finer steps than shown, so the nearest stands for it.
     */
    public static function roll(int|float $shown, float $scale, int $decimals = 0): int|float|null
    {
        if ($scale === 1.0) {
            return $shown;
        }

        if ($scale <= 0) {
            return null;
        }

        $units = 10 ** $decimals;
        $roll = ModLineText::asWhole(ceil(round($shown * $units, 4) / $scale - self::EPSILON) / $units);

        if (abs(self::raised($roll, $scale, $decimals) - $shown) < self::EPSILON) {
            return $roll;
        }

        return $decimals === 0 ? null : ModLineText::asWhole(round($shown / $scale, $decimals));
    }

    /**
     * The decimals a roll is shown with: a per-minute one is worded per second.
     *
     * @param  array{stat?: string, min: int|float, max: int|float, ...}  $roll
     */
    public static function decimals(array $roll): int
    {
        return max(
            preg_match('/(?:per|every)_minute/', $roll['stat'] ?? '') === 1 ? 1 : 0,
            strlen(explode('.', (string) $roll['min'])[1] ?? ''),
            strlen(explode('.', (string) $roll['max'])[1] ?? ''),
        );
    }

    /**
     * The decimals a stat line of a mod shows its rolls with.
     *
     * @param  list<array<string, mixed>>  $rolls
     */
    public static function decimalsOf(array $rolls, string $stat): int
    {
        preg_match_all('/\((-?\d+(?:\.\d+)?)-(-?\d+(?:\.\d+)?)\)/', $stat, $ranges);
        $isPerSecond = stripos($stat, 'per second') !== false && array_any($rolls, static fn (array $roll): bool => self::decimals(['stat' => $roll['stat'] ?? '', 'min' => 0, 'max' => 0]) === 1);

        return max([$isPerSecond ? 1 : 0, ...array_map(static fn (string $bound): int => strlen(explode('.', $bound)[1] ?? ''), [...$ranges[1], ...$ranges[2]])]);
    }

    /**
     * The line as rolled, null where no roll shows as it does at the scale. A number the
     * modifier's own wording has ("per 100 maximum Mana") stays.
     */
    public static function unscaled(string $line, float $scale, string $stat = '', int $decimals = 0): ?string
    {
        preg_match_all(self::TOKEN, $stat, $tokens);
        $fixed = array_map(static fn (string $token): ?float => is_numeric($token) ? (float) $token : null, $tokens[0]);
        $fixed = count($fixed) === preg_match_all('/\d+(?:\.\d+)?/', $line) ? $fixed : [];
        $isReachable = true;
        $index = 0;

        $rolled = (string) preg_replace_callback('/\d+(?:\.(\d+))?/', static function (array $match) use ($scale, $fixed, $decimals, &$isReachable, &$index): string {
            $wording = $fixed[$index++] ?? null;

            if ($wording === (float) $match[0]) {
                return $match[0];
            }

            $roll = self::roll((float) $match[0], $scale, max($decimals, strlen($match[1] ?? '')));
            $isReachable = $isReachable && $roll !== null && ($wording === null || $wording === (float) $roll);

            return (string) $roll;
        }, $line);

        return $isReachable ? $rolled : null;
    }
}
