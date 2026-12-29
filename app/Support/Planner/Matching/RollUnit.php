<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

/**
 * How a mod's line shows a roll the game keeps in finer steps: a leech in hundredths of a
 * percent, a regeneration per minute (mod-extractor's `ModRoll.unit`). The shown number is
 * the raw one over the divisor, rounded to the decimals; -1 divides a "reduced" one.
 */
final readonly class RollUnit
{
    private const int SIGNIFICANT_DIGITS = 6;

    private function __construct(private int|float $divisor = 1, private ?int $decimals = null, private string $rounding = 'nearest') {}

    /**
     * @param  array<string, mixed>  $roll
     */
    public static function of(array $roll): self
    {
        $unit = $roll['unit'] ?? null;

        return $unit === null ? new self : new self($unit['divisor'], $unit['decimals'] ?? null, $unit['rounding'] ?? 'nearest');
    }

    /** The unit of a number no roll is known of, by the decimals it is written with. */
    public static function ofDecimals(int $decimals): self
    {
        return new self(10 ** $decimals);
    }

    /**
     * The ends of a roll's range as its line shows them, without their signs.
     *
     * @param  array<string, mixed>  $roll
     * @return array{int|float, int|float}
     */
    public static function bounds(array $roll): array
    {
        $unit = self::of($roll);

        return self::unsigned($roll['displayMin'] ?? $unit->shown($roll['min']), $roll['displayMax'] ?? $unit->shown($roll['max']));
    }

    /**
     * A range without signs, low to high: one across zero starts at it.
     *
     * @return array{int|float, int|float}
     */
    public static function unsigned(int|float $from, int|float $to): array
    {
        return [$from * $to < 0 ? 0 : min(abs($from), abs($to)), max(abs($from), abs($to))];
    }

    public function shown(int|float $raw): int|float
    {
        $divided = $raw / $this->divisor;

        if ($this->decimals === null) {
            return ModLineText::asWhole((float) sprintf('%.'.self::SIGNIFICANT_DIGITS.'G', $divided));
        }

        $units = round($divided * 10 ** $this->decimals, self::SIGNIFICANT_DIGITS);

        return ModLineText::asWhole(floor($this->rounding === 'down' ? $units : $units + 0.5) / 10 ** $this->decimals);
    }

    public function raw(int|float $shown): int
    {
        return (int) round($shown * $this->divisor);
    }

    /** The least two shown numbers are apart. */
    public function step(): float
    {
        return $this->decimals === null ? 1 / max(1, abs($this->divisor)) : 1 / 10 ** $this->decimals;
    }

    /** How many raw values one step of the shown number is, at least one. */
    public function rawPerStep(): int
    {
        return max(1, (int) ceil($this->step() * abs($this->divisor)));
    }
}
