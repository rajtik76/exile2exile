<?php

declare(strict_types=1);

namespace App\Support\Markdown;

use App\Pob\GameData\UniqueCatalog;
use App\Pob\IconResolver;

/**
 * The lines of a plan's unique mods, implicits and enchantments at the values it stores, or in the range their unique
 * narrows them to, worded for the whole plan at once: each request to the renderer starts a
 * process.
 *
 * @phpstan-type Roll array{int|float, int|float}
 */
final readonly class RolledMods
{
    /**
     * @param  array<string, list<string>>  $lines
     */
    private function __construct(private array $lines) {}

    /**
     * @param  array<array-key, array<string, array<string, mixed>>>  $equipment  each phase's slots
     */
    public static function of(array $equipment, IconResolver $icons): self
    {
        $mods = [];

        foreach (array_merge([], ...array_map(array_values(...), array_values($equipment))) as $item) {
            [$lines, $known] = self::modsOf($item, $icons);
            $enchants = array_column($item['enchants'], 'id');
            $lines = [...$lines, ...array_map(static fn (string $id): array => ['id' => $id], $enchants)];
            $known += array_filter(array_combine($enchants, array_map($icons->enchants()->record(...), $enchants)));

            foreach ($lines as $line) {
                $mod = $known[$line['id'] ?? ''] ?? [];
                $rolls = self::rolls($line, $mod, $item);

                if ($rolls !== null) {
                    $mods[self::key($line, $rolls)] = ['stats' => array_column($mod['rolls'], 'stat'), 'rolls' => $rolls];
                }
            }
        }

        return new self($icons->rolledStatLines($mods));
    }

    /**
     * The mods whose rolls an item stores, a unique's own or a base's implicits: the lines
     * that name them and their records.
     *
     * @param  array<string, mixed>  $item
     * @return array{list<array<string, mixed>>, array<string, array<string, mixed>>}
     */
    private static function modsOf(array $item, IconResolver $icons): array
    {
        if (($item['base']['type'] ?? null) === 'base') {
            $implicits = $icons->baseImplicits($item['base']['id'], $item['baseVariant']);

            return [array_map(static fn (string $id): array => ['id' => $id], $implicits['ids']), $implicits['records']];
        }

        if (($item['base']['type'] ?? null) !== 'unique') {
            return [[], []];
        }

        $unique = $icons->resolveReference('unique', $item['base']['id']);
        $definition = $icons->uniqueDefinition($item['base']['id'], $item['wornAs'] ?? null) ?? [];

        return [
            [...UniqueCatalog::activeLines($definition, 'implicits', $item['picks']), ...UniqueCatalog::activeLines($definition, 'explicits', $item['picks'])],
            $unique['uniqueMods'] ?? [],
        ];
    }

    /**
     * The lines of a mod an item names, with the mod's own ranges where the
     * item's rolls are not known.
     *
     * @param  array<string, mixed>  $line  the definition's
     * @param  array<string, mixed>  $mod
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    public function lines(array $line, array $mod, array $item): array
    {
        $rolls = self::rolls($line, $mod, $item);

        $worded = $rolls === null ? null : $this->lines[self::key($line, $rolls)] ?? null;

        return $worded === null ? $mod['stats'] ?? [] : self::withRadius($worded, $mod);
    }

    /**
     * A jewel's lines about the passives in its radius with the words that say so, which the
     * stat itself does not have.
     *
     * @param  list<string>  $lines
     * @param  array<string, mixed>  $mod
     * @return list<string>
     */
    private static function withRadius(array $lines, array $mod): array
    {
        $isInRadius = isset($mod['radiusPassives']) && preg_match('/^\w+ Passive Skills in Radius also grant /', $mod['stats'][0] ?? '', $prefix) === 1;

        return ! $isInRadius ? $lines : array_map(
            static fn (string $line): string => str_starts_with($line, $prefix[0]) ? $line : $prefix[0].$line,
            $lines,
        );
    }

    /**
     * What each of the mod's stats rolled: the value the item stores, else the range its
     * unique gives it. Null where neither says more than the mod itself, or does not fit it
     * (another version's of the mod).
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $mod
     * @param  array<string, mixed>  $item
     * @return list<Roll>|null
     */
    private static function rolls(array $line, array $mod, array $item): ?array
    {
        $count = count($mod['rolls'] ?? []);
        $values = array_column([...$item['uniqueMods'], ...$item['implicits'], ...$item['enchants']], 'values', 'id')[$line['id'] ?? ''] ?? [];

        if ($count === 0) {
            return null;
        }

        if (count($values) === $count) {
            return array_map(static fn (int|float $value): array => [$value, $value], array_values($values));
        }

        return count($line['rolls'] ?? []) === $count ? $line['rolls'] : null;
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  list<Roll>  $rolls
     */
    private static function key(array $line, array $rolls): string
    {
        return $line['id'].':'.json_encode($rolls);
    }
}
