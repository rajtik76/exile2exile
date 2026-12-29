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
     */
    private function __construct(private array $scales, private array $catalystTags = [], private int $catalystQuality = 0) {}

    /**
     * @param  list<string>  $lines  an item's explicit lines
     * @param  list<string>  $catalystTags  what the Catalyst on it raises, by any of the tags
     */
    public static function of(array $lines, array $catalystTags = [], int $catalystQuality = 0): self
    {
        $scales = [];

        foreach ($lines as $line) {
            if (preg_match(self::PATTERN, $line, $match) === 1) {
                $scales[] = ['tags' => explode(' ', strtolower($match[3])), 'percent' => $match[2] === 'increased' ? (int) $match[1] : -(int) $match[1]];
            }
        }

        return new self($scales, $catalystTags, $catalystQuality);
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * How many times its roll a modifier shows. A Catalyst adds to the same sum.
     *
     * @param  array{tagIds?: list<string>, rawRolls?: list<array{scalable?: bool, ...}>|null, ...}  $mod
     */
    public function scaleOf(array $mod): float
    {
        $tags = $mod['tagIds'] ?? [];

        if ($this->isNone() || array_any($mod['rawRolls'] ?? [], static fn (array $roll): bool => ($roll['scalable'] ?? true) === false)) {
            return 1.0;
        }

        $applied = array_filter($this->scales, static fn (array $scale): bool => array_diff($scale['tags'], $tags) === []);
        $catalyst = array_intersect($this->catalystTags, $tags) === [] ? 0 : $this->catalystQuality;

        return 1 + (array_sum(array_column($applied, 'percent')) + $catalyst) / 100;
    }

    public function isNone(): bool
    {
        return $this->scales === [] && ($this->catalystTags === [] || $this->catalystQuality === 0);
    }

    /** What raises an implicit: the modifiers of modifiers name explicit ones alone. */
    public function ofImplicits(): self
    {
        return new self([], $this->catalystTags, $this->catalystQuality);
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
            $rolled = $stat === null ? null : self::unscaled($line, $this->scaleOf($record), $stat);

            if ($rolled !== null) {
                return $rolled;
            }
        }

        return $line;
    }

    /** What a roll shows as at the scale. */
    public static function raised(int|float $roll, float $scale): int|float
    {
        return $scale === 1.0 ? $roll : ($roll < 0 ? -1 : 1) * (int) floor(abs($roll) * $scale + self::EPSILON);
    }

    /** The whole roll that shows as the value at the scale, null where none does. */
    public static function roll(int|float $shown, float $scale): int|float|null
    {
        if ($scale === 1.0) {
            return $shown;
        }

        if ($scale <= 0) {
            return null;
        }

        $roll = (int) ceil($shown / $scale - self::EPSILON);

        return self::raised($roll, $scale) == $shown ? $roll : null;
    }

    /**
     * The line as rolled, null where no roll shows as it does at the scale. A number the
     * modifier's own wording has ("per 100 maximum Mana") stays.
     */
    public static function unscaled(string $line, float $scale, string $stat = ''): ?string
    {
        preg_match_all(self::TOKEN, $stat, $tokens);
        $fixed = array_map(static fn (string $token): ?float => is_numeric($token) ? (float) $token : null, $tokens[0]);
        $fixed = count($fixed) === preg_match_all('/\d+(?:\.\d+)?/', $line) ? $fixed : [];
        $isReachable = true;
        $index = 0;

        $rolled = (string) preg_replace_callback('/\d+(?:\.(\d+))?/', static function (array $match) use ($scale, $fixed, &$isReachable, &$index): string {
            $wording = $fixed[$index++] ?? null;

            if ($wording === (float) $match[0]) {
                return $match[0];
            }

            $decimals = strlen($match[1] ?? '');
            $units = self::roll((int) round((float) $match[0] * 10 ** $decimals), $scale);
            $roll = $units === null ? null : $units / 10 ** $decimals;
            $isReachable = $isReachable && $roll !== null && ($wording === null || $wording === (float) $roll);

            return number_format((float) $roll, $decimals, '.', '');
        }, $line);

        return $isReachable ? $rolled : null;
    }
}
