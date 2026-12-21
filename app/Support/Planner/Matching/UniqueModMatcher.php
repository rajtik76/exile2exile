<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

use App\Pob\GameData\UniqueCatalog;
use App\Pob\IconResolver;
use App\Pob\Uniques\UniqueModLine;

/**
 * Reads a unique's rolled mods off its text lines (a Path of Building item, a stored line):
 * each mod its definition brings at the options picked, by GGPK mod id, at the raw values
 * its lines show. A mod no line shows keeps the top of its range, as a new unique has it.
 *
 * A mod's lines are mod-extractor's `stats` ("+(30-40)% to Lightning Resistance"); the
 * ranges in them stand for the mod's rolls that roll, in order, and a shown number goes
 * back to its raw value along the roll's display range (7-12 per second is 420-720 per
 * minute).
 */
final readonly class UniqueModMatcher
{
    public function __construct(private IconResolver $icons) {}

    /**
     * @param  array<string, string>  $picks  the unique's options picked
     * @param  list<string>  $rawLines
     * @param  bool  $clamp  whether a value outside its roll is kept within it (a build's older
     *                       item) or kept as shown (an item pasted from the game, checked after)
     * @return array{mods: list<array{id: string, values: list<int|float>}>, unmatched: list<string>}
     */
    public function match(string $unique, array $picks, array $rawLines, bool $clamp = true): array
    {
        $definition = $this->icons->uniqueDefinition($unique);

        if ($definition === null) {
            return ['mods' => [], 'unmatched' => []];
        }

        // A socketed rune's "Bonded: ..." lines are the rune's, never the unique's; a
        // "Grants Skill: ..." line is the skill its mod grants, which the item draws apart.
        $lines = array_values(array_filter($rawLines, static fn (string $line): bool => ! str_starts_with($line, 'Bonded:') && ! str_starts_with($line, 'Grants Skill:')));
        $records = $this->icons->uniqueModRecords($definition);
        $mods = [];

        foreach ([...UniqueCatalog::activeLines($definition, 'implicits', $picks), ...UniqueCatalog::activeLines($definition, 'explicits', $picks)] as $line) {
            // A text line no mod has: its own line is the unique's, nothing to keep of it.
            if (isset($line['text'])) {
                $lines = self::withoutLine($lines, UniqueModLine::parse((string) $line['text']));

                continue;
            }

            $record = $records[$line['id'] ?? ''] ?? null;

            if ($record === null) {
                continue;
            }

            $rolls = self::rolls($record, $line['rolls'] ?? null);
            $values = array_map(static fn (array $roll): int|float => $roll['max'], $rolls);
            $ranged = array_keys(array_filter($rolls, static fn (array $roll): bool => $roll['min'] !== $roll['max']));
            $token = 0;

            foreach ($record['stats'] ?? [] as $stat) {
                $template = UniqueModLine::parse((string) $stat);
                $count = count($template->rolls);

                foreach ($lines as $index => $text) {
                    $shown = $template->matchConcrete($text);

                    if ($shown === null) {
                        continue;
                    }

                    foreach ($shown as $offset => $number) {
                        $roll = $ranged[$token + $offset] ?? null;

                        if ($roll !== null) {
                            $values[$roll] = self::raw($rolls[$roll], $number, $clamp);
                        }
                    }

                    unset($lines[$index]);
                    break;
                }

                $token += $count;
            }

            $mods[] = ['id' => (string) $line['id'], 'values' => array_values($values)];
        }

        return ['mods' => $mods, 'unmatched' => array_values($lines)];
    }

    /**
     * The options a unique's lines show, for the choices `$picks` leaves open (a PoB item
     * exported without its variant pick): each choice the option whose lines match the most
     * lines no choice before it took (Mageblood's legacies, one per choice), the choice left
     * to its default where no option's line shows.
     *
     * @param  array<string, string>  $picks
     * @param  list<string>  $rawLines
     * @return array<string, string>
     */
    public function inferPicks(string $unique, array $picks, array $rawLines): array
    {
        $definition = $this->icons->uniqueDefinition($unique);

        if ($definition === null) {
            return $picks;
        }

        $records = $this->icons->uniqueModRecords($definition);
        $definitionLines = [...$definition['implicits'] ?? [], ...$definition['explicits']];
        $taken = [];

        foreach ($definition['choices'] ?? [] as $choice) {
            if (isset($picks[$choice['id']])) {
                continue;
            }

            $best = null;

            foreach ($choice['options'] as $option) {
                $shown = [];

                foreach ($definitionLines as $line) {
                    if (! in_array($option['id'], $line['when'][$choice['id']] ?? [], true)) {
                        continue;
                    }

                    foreach (self::templates($line, $records) as $template) {
                        foreach ($rawLines as $index => $text) {
                            if (! isset($taken[$index]) && ! isset($shown[$index]) && $template->matchConcrete($text) !== null) {
                                $shown[$index] = true;
                                break;
                            }
                        }
                    }
                }

                if ($shown !== [] && ($best === null || count($shown) > count($best['shown']))) {
                    $best = ['option' => (string) $option['id'], 'shown' => $shown];
                }
            }

            if ($best !== null) {
                $picks[$choice['id']] = $best['option'];
                $taken += $best['shown'];
            }
        }

        return $picks;
    }

    /**
     * A definition line's templates: its text, or its mod's lines.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, array<string, mixed>>  $records
     * @return list<UniqueModLine>
     */
    private static function templates(array $line, array $records): array
    {
        if (isset($line['text'])) {
            return [UniqueModLine::parse((string) $line['text'])];
        }

        return array_values(array_map(static fn (mixed $stat): UniqueModLine => UniqueModLine::parse((string) $stat), $records[$line['id'] ?? '']['stats'] ?? []));
    }

    /**
     * The lines without the first one the template matches.
     *
     * @param  array<int, string>  $lines
     * @return array<int, string>
     */
    private static function withoutLine(array $lines, UniqueModLine $template): array
    {
        foreach ($lines as $index => $text) {
            if ($template->matchConcrete($text) !== null) {
                unset($lines[$index]);

                break;
            }
        }

        return $lines;
    }

    /**
     * The mod's rolls, each with the range its definition line gives in place of its own.
     *
     * @param  array<string, mixed>  $record
     * @param  list<array{0: int|float, 1: int|float}>|null  $override
     * @return list<array{min: int|float, max: int|float, displayMin: int|float|null, displayMax: int|float|null}>
     */
    private static function rolls(array $record, ?array $override): array
    {
        return array_map(static function (array $roll, int $index) use ($override): array {
            $range = $override[$index] ?? null;

            return [
                'min' => $range[0] ?? $roll['min'],
                'max' => $range[1] ?? $roll['max'],
                'displayMin' => $range === null ? ($roll['displayMin'] ?? null) : null,
                'displayMax' => $range === null ? ($roll['displayMax'] ?? null) : null,
            ];
        }, array_values($record['rolls'] ?? []), array_keys(array_values($record['rolls'] ?? [])));
    }

    /**
     * A shown number's raw value along the roll's display range, kept within the roll where
     * `$clamp`; the number itself where the roll shows its raw value.
     *
     * @param  array{min: int|float, max: int|float, displayMin: int|float|null, displayMax: int|float|null}  $roll
     */
    private static function raw(array $roll, float $shown, bool $clamp): int|float
    {
        $low = min($roll['min'], $roll['max']);
        $high = max($roll['min'], $roll['max']);
        $displayMin = $roll['displayMin'];
        $displayMax = $roll['displayMax'];

        $raw = $displayMin === null || $displayMax === null || $displayMin === $displayMax
            ? $shown
            : $roll['min'] + ($shown - $displayMin) * ($roll['max'] - $roll['min']) / ($displayMax - $displayMin);

        $raw = $clamp ? max($low, min($high, $raw)) : $raw;

        return is_int($roll['min']) && is_int($roll['max']) ? (int) round($raw) : $raw;
    }
}
