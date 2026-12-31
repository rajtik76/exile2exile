<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

use App\Pob\Data\EquippedItem;
use App\Pob\GameData\PickedRollLines;
use App\Pob\GameData\RolledStatLines;
use App\Pob\GameData\UniqueCatalog;
use App\Pob\GameData\UniqueModCatalog;
use App\Pob\IconResolver;
use App\Pob\Uniques\UniqueModLine;
use App\Support\Planner\ModMarks;
use App\Support\Planner\PlanItemSchema;

/**
 * Reads a unique's rolled mods off its text lines (a Path of Building item, a stored line):
 * each mod its definition brings at the options picked, by GGPK mod id, at the raw values
 * its lines show. A real item's mod may be past its range (rolled before a patch changed
 * it, or changed by a corruption): it keeps the value its line shows. A mod no line shows
 * keeps the top of its range, as a new unique has it.
 *
 * A mod's lines are mod-extractor's `stats` ("+(30-40)% to Lightning Resistance"), each
 * broken where its description breaks, as the game shows it; the ranges in them stand for
 * the mod's rolls that roll, in order, and a shown number goes
 * back to its raw value along the roll's display range (7-12 per second is 420-720 per
 * minute).
 *
 * @phpstan-type ModRoll array{min: int|float, max: int|float, displayMin: int|float|null, displayMax: int|float|null}
 * @phpstan-type VaalMod array{id: string, values: list<int|float>, preceding: list<string>}
 * @phpstan-type MatchedMod array{id: string, record: array<string, mixed>, rolls: list<ModRoll>, values: list<int|float>, shown: list<int>, lines: list<string>}
 */
final readonly class UniqueModMatcher
{
    public function __construct(private IconResolver $icons) {}

    /**
     * @param  array<string, string>  $picks  the unique's options picked
     * @param  list<string>  $rawLines
     * @param  bool  $clamp  whether a value outside its roll is kept within it (a stored line of
     *                       an older version) or kept as shown (a real item's)
     * @param  ?string  $onBase  the base the unique is on in place of its definition's, null for one on that
     * @param  array<string, list<list<string>>>  $marks  the marks the item's text gives its lines (see {@see ModMarks})
     * @param  list<VaalMod>  $vaal  the item's Vaal modifiers, whose lines are not among `$rawLines` (see {@see vaalMods})
     * @param  list<string>  $known  the mods the item has already, whose lines are not among `$rawLines` either
     * @return array{mods: list<array{id: string, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true}>, unmatched: list<string>, absent: list<string>, shown: list<string>} `shown`: the mods a line was read as
     */
    public function match(string $unique, array $picks, array $rawLines, bool $clamp = true, array $marks = [], ?string $onBase = null, array $vaal = [], array $known = []): array
    {
        $definition = $this->icons->uniqueDefinition($unique, $onBase);

        if ($definition === null) {
            return ['mods' => [], 'unmatched' => [], 'absent' => [], 'shown' => []];
        }

        // A socketed rune's "Bonded: ..." lines are the rune's, never the unique's; a
        // "Grants Skill: ..." line is the skill its mod grants, which the item draws apart.
        $lines = array_values(array_filter($rawLines, static fn (string $line): bool => ! str_starts_with($line, 'Bonded:') && ! str_starts_with($line, 'Grants Skill:')));
        $records = $this->icons->uniqueModRecords($definition);
        $active = [...UniqueCatalog::activeLines($definition, 'implicits', $picks), ...UniqueCatalog::activeLines($definition, 'explicits', $picks)];
        $modLines = $this->withOwnWording(array_values(array_filter($active, static fn (array $line): bool => ! in_array($line['id'] ?? null, $known, true))), $records);
        $result = $this->matchLines($modLines, $records, $lines, $clamp);
        // A mod the unique has twice (Death's Harp's arrows) has its values in the definition's
        // lines: a plan keeps values by the mod's id, so one's would be the other's too.
        $times = array_count_values(array_filter(array_column($modLines, 'id'), is_string(...)));

        $own = array_values(array_filter($result['mods'], static fn (array $mod): bool => $times[$mod['id']] === 1));

        return [
            'mods' => self::withVaal(array_map(static function (array $mod) use (&$marks): array {
                return ['id' => $mod['id'], 'values' => $mod['values'], ...ModMarks::takeOfLines($marks, $mod['lines'])];
            }, $own), array_column($own, 'lines'), $vaal),
            'unmatched' => [...$result['unmatched'], ...$result['kept']],
            // An item none of whose lines are the unique's says nothing of which it lacks.
            'absent' => count($result['unmatched']) === count($lines) && $vaal === [] ? [] : $result['absent'],
            'shown' => array_column(array_filter($own, static fn (array $mod): bool => $mod['shown']), 'id'),
        ];
    }

    /**
     * A unique's own mods with its Vaal ones among them, each after the mod whose line is the
     * nearest above its own.
     *
     * @param  list<array{id: string, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true}>  $mods
     * @param  list<list<string>>  $lines  the lines each of them was read off
     * @param  list<VaalMod>  $vaal
     * @return list<array{id: string, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true}>
     */
    private static function withVaal(array $mods, array $lines, array $vaal): array
    {
        foreach ($vaal as ['id' => $id, 'values' => $values, 'preceding' => $preceding]) {
            $places = array_filter(array_map(static fn (array $of): ?int => array_find_key(array_reverse($preceding, true), static fn (string $line): bool => in_array($line, $of, true)), $lines), is_int(...));
            $at = $places === [] ? 0 : array_search(max($places), $places, true) + 1;

            array_splice($mods, $at, 0, [['id' => $id, 'values' => $values]]);
            array_splice($lines, $at, 0, [["vaal:{$id}"]]);
        }

        return $mods;
    }

    /**
     * The modifiers a Vaal Cultivation Orb put on an item, by the lines its text says are
     * theirs, and the item's other lines. Several are worded alike: the one with the ranges
     * the text gives, else the first whose range the line is in. A line none is worded as is
     * left among the others, as is one an option of the unique's own brings.
     *
     * @param  list<string>  $rawLines
     * @param  array<string, string>  $vaalLines  see {@see EquippedItem::$vaalLines}
     * @return array{mods: list<VaalMod>, lines: list<string>}
     */
    public function vaalMods(string $unique, array $rawLines, array $vaalLines, ?string $wornAs = null): array
    {
        $marked = array_filter($rawLines, static fn (string $line): bool => isset($vaalLines[$line]));

        if ($marked === []) {
            return ['mods' => [], 'lines' => $rawLines];
        }

        $records = array_diff_key($this->icons->vaalMods($wornAs !== null), array_flip(UniqueModCatalog::idsOf($this->icons->uniqueDefinition($unique, $wornAs) ?? [])));
        // One of more lines first: a line of it may be all another has.
        uasort($records, static fn (array $a, array $b): int => count(self::statLines($b)) <=> count(self::statLines($a)));
        $found = [];

        foreach (['written', 'inRange', 'worded'] as $by) {
            foreach ($records as $id => $record) {
                if ($marked === [] || isset($found[$id])) {
                    continue;
                }

                // Path of Building may word a roll of either sign the other way around.
                $isWritten = array_all(self::statLines($record), static fn (string $line): bool => array_intersect([$line, strtr($line, UniqueModLine::ANTONYMS)], $vaalLines) !== []);
                $result = $by === 'written' && ! $isWritten ? null : $this->matchLines([['id' => $id]], [$id => $record], $marked, clamp: false);
                $mod = $result['mods'][0] ?? null;

                if ($mod === null || ! $mod['shown'] || count($mod['lines']) !== count(self::statLines($record))
                    || ($by !== 'worded' && ! array_all(self::rolls($record, null), static fn (array $roll, int $index): bool => self::within($roll, $mod['values'][$index])))) {
                    continue;
                }

                $lines = [];

                foreach ($mod['lines'] as $line) {
                    $lines[] = $index = (int) array_search($line, $marked, true);
                    unset($marked[$index]);
                }

                $found[$id] = ['at' => min([PHP_INT_MAX, ...$lines]), 'lines' => $lines, 'values' => $mod['values']];
            }
        }

        uasort($found, static fn (array $a, array $b): int => $a['at'] <=> $b['at']);
        $own = array_diff_key($rawLines, array_flip(array_merge([], ...array_column($found, 'lines'))));
        $mods = [];
        $earlier = [];

        foreach ($found as $id => $mod) {
            // The Vaal ones above it count too, by a name no line has.
            $above = $earlier + array_filter($own, static fn (int $index): bool => $index < $mod['at'], ARRAY_FILTER_USE_KEY);
            ksort($above);
            $mods[] = ['id' => (string) $id, 'values' => $mod['values'], 'preceding' => array_values($above)];
            $earlier[$mod['at']] = "vaal:{$id}";
        }

        return ['mods' => $mods, 'lines' => array_values($own)];
    }

    /**
     * The definition's lines, one that fixes its mod at another value than the mod's own worded
     * at that value ("an additional Arrow" of a mod of 3): a fixed number is part of the wording.
     *
     * @param  list<array<string, mixed>>  $modLines
     * @param  array<string, array<string, mixed>>  $records
     * @return list<array<string, mixed>>
     */
    private function withOwnWording(array $modLines, array $records): array
    {
        $fixed = [];

        foreach ($modLines as $index => $line) {
            $own = array_values($records[$line['id'] ?? '']['rolls'] ?? []);
            $rolls = $line['rolls'] ?? null;

            if ($rolls !== null && ! isset($line['shown']) && count($rolls) === count($own)
                && array_all($rolls, static fn (array $roll): bool => $roll[0] === $roll[1])
                && $rolls != array_map(static fn (array $roll): array => [$roll['min'], $roll['max']], $own)) {
                $fixed["line{$index}"] = RolledStatLines::request($records[$line['id']], $rolls);
            }
        }

        foreach ($this->icons->rolledStatLines($fixed) as $key => $lines) {
            $modLines[(int) substr($key, 4)]['shown'] = implode("\n", $lines);
        }

        return $modLines;
    }

    /**
     * The rolled implicits of a base item, each by its mod id at the raw values its line
     * shows; one no line shows is left out.
     *
     * @param  list<string>  $implicits  the ids of its base's (or its base's row's) implicits
     * @param  array<string, array<string, mixed>>  $records
     * @param  list<string>  $lines
     * @return list<array{id: string, values: list<int|float>}>
     */
    public function implicits(array $implicits, array $records, array $lines): array
    {
        $result = $this->matchLines(
            array_map(static fn (string $id): array => ['id' => $id], $implicits),
            array_map(self::withShownRanges(...), $records),
            $lines,
            clamp: false,
        );

        return array_values(array_map(
            static fn (array $mod): array => ['id' => $mod['id'], 'values' => $mod['values']],
            array_filter($result['mods'], static fn (array $mod): bool => $mod['shown'] && $mod['values'] !== []),
        ));
    }

    /**
     * An implicit's record with the ranges its rolls show, which its data gives only in its
     * lines ("(2-4) Life Regeneration per second" for 120-240 per minute).
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private static function withShownRanges(array $record): array
    {
        $shown = array_merge([], ...array_map(static fn (string $stat): array => UniqueModLine::parse($stat)->rolls, self::statLines($record)));
        $rolls = is_array($record['rolls'] ?? null) ? $record['rolls'] : [];
        $ranged = array_keys(array_filter($rolls, static fn (array $roll): bool => $roll['min'] !== $roll['max']));

        if (count($shown) !== count($ranged)) {
            return $record;
        }

        foreach ($ranged as $index => $roll) {
            $rolls[$roll]['displayMin'] = $shown[$index]['min'];
            $rolls[$roll]['displayMax'] = $shown[$index]['max'];
        }

        return ['rolls' => $rolls] + $record;
    }

    /**
     * @param  list<array<string, mixed>>  $modLines  a definition's lines, each a mod's id or a text
     * @param  array<string, array<string, mixed>>  $records
     * @param  array<int, string>  $lines
     * @return array{mods: list<array{id: string, values: list<int|float>, shown: bool, lines: list<string>}>, unmatched: list<string>, kept: list<string>, absent: list<string>}
     */
    private function matchLines(array $modLines, array $records, array $lines, bool $clamp): array
    {
        $mods = [];
        $absent = [];
        $kept = [];

        foreach ($modLines as $line) {
            // A text line no mod has: its own line is the unique's, nothing to keep of it.
            if (isset($line['text'])) {
                $before = count($lines);
                $all = $lines;

                foreach (self::templates($line, $records) as $template) {
                    $lines = self::withoutLine($lines, $template);
                }

                // One with a range has a roll of the item's, which no mod's values can keep: the
                // item's line stays, as text in place of the definition's.
                if (count($lines) < $before && preg_match('/\(-?[\d.]+-[\d.]+\)/', (string) $line['text']) === 1) {
                    $kept = [...$kept, ...array_diff_key($all, $lines)];
                    $absent[] = (string) $line['text'];

                    continue;
                }

                // Path of Building has its skills and its sockets apart from its lines.
                if (count($lines) === $before && preg_match('/^Grants Skill:|^Has \d+ Augment Sockets?$/', (string) $line['text']) !== 1) {
                    $absent[] = (string) $line['text'];
                }

                continue;
            }

            $record = $records[$line['id'] ?? ''] ?? null;

            if ($record === null) {
                continue;
            }

            $record = self::asShown($line, $record);
            $rolls = self::rolls($record, $line['rolls'] ?? null);
            $mods[] = [
                'id' => (string) $line['id'],
                'record' => $record,
                'rolls' => $rolls,
                'values' => array_map(static fn (array $roll): int|float => $roll['max'], $rolls),
                'shown' => [],
                'lines' => [],
            ];
        }

        // Every mod takes the lines in its range before any takes one past it, so of two mods
        // worded alike neither gets the other's.
        foreach ([true, false] as $inRange) {
            foreach ($mods as $index => $mod) {
                [$mods[$index], $lines] = self::takeLines($mod, $lines, $inRange, $clamp);
            }
        }

        $matched = [];

        foreach ($mods as $mod) {
            $shown = $mod['lines'];

            if ($mod['shown'] === []) {
                $before = $lines;
                [$values, $lines] = self::valuesPastRange($mod['record'], $mod['rolls'], $lines, $clamp);
                $shown = array_values(array_diff_key($before, $lines));
            } else {
                [$values, $taken] = self::otherLinesPastRange($mod, $lines, $clamp);
                $shown = [...$shown, ...array_values($taken)];
                $lines = array_diff_key($lines, $taken);
            }

            // A mod that shows no line, or only that of the skill it grants, is not told by them.
            if ($values === null && array_any(self::statLines($mod['record']), static fn (string $line): bool => ! str_starts_with($line, 'Grants Skill:'))) {
                $absent[] = $mod['id'];
            }

            $matched[] = ['id' => $mod['id'], 'values' => $values ?? $mod['values'], 'shown' => $values !== null, 'lines' => $shown];
        }

        $present = array_column(array_filter($matched, static fn (array $mod): bool => $mod['shown']), 'id');

        return ['mods' => $matched, 'unmatched' => array_values($lines), 'kept' => $kept, 'absent' => array_values(array_diff($absent, $present))];
    }

    /**
     * The item's text lines that are there in place of a line of its unique no mod has.
     *
     * @param  list<string>  $texts
     * @param  list<string>  $absent  see `absentLines` of an item: ids of mods among them
     * @return list<string>
     */
    public static function inPlaceOf(array $texts, array $absent): array
    {
        $templates = array_map(UniqueModLine::parse(...), array_merge([], ...array_map(static fn (string $line): array => explode("\n", $line), $absent)));

        return array_values(array_filter($texts, static fn (string $text): bool => array_any(
            $templates,
            static fn (UniqueModLine $template): bool => $template->matchConcrete($text) !== null,
        )));
    }

    /**
     * A mod with the values of its lines not yet found that are among the item's, and the
     * item's lines without them.
     *
     * @param  MatchedMod  $mod
     * @param  array<int, string>  $lines
     * @param  bool  $inRange  whether only a line within the mod's range is taken
     * @return array{MatchedMod, array<int, string>}
     */
    private static function takeLines(array $mod, array $lines, bool $inRange, bool $clamp): array
    {
        $templates = array_map(UniqueModLine::parse(...), self::statLines($mod['record']));
        $ranged = array_keys(array_filter($mod['rolls'], static fn (array $roll): bool => $roll['min'] !== $roll['max']));

        if (isset($mod['record']['rollOrder'])) {
            $ranged = array_values(array_intersect($mod['record']['rollOrder'], $ranged));
        }

        // The ranges in its lines stand for its rolls that roll, in order: where they count
        // otherwise, no number is read into a roll it may not be.
        $readsValues = array_sum(array_map(static fn (UniqueModLine $template): int => count($template->rolls), $templates)) === count($ranged);
        $token = 0;

        foreach ($templates as $stat => $template) {
            $rolls = array_slice($ranged, $token, count($template->rolls));
            $token += count($template->rolls);

            if (in_array($stat, $mod['shown'], true)) {
                continue;
            }

            foreach ($lines as $index => $text) {
                $shown = $template->matchConcrete($text);

                if ($shown === null) {
                    continue;
                }

                $values = [];

                foreach ($readsValues ? $rolls : [] as $offset => $roll) {
                    $values[$roll] = self::raw($mod['rolls'][$roll], $shown[$offset], clamp: false);
                }

                if ($inRange && array_any($values, static fn (int|float $value, int $roll): bool => ! self::within($mod['rolls'][$roll], $value))) {
                    continue;
                }

                $mod['values'] = array_map(static function (int|float $kept, int $roll) use ($values, $mod, $clamp): int|float {
                    $value = $values[$roll] ?? $kept;

                    return $clamp ? self::clamped($mod['rolls'][$roll], $value) : $value;
                }, $mod['values'], array_keys($mod['values']));

                $mod['shown'][] = $stat;
                $mod['lines'][] = $text;
                unset($lines[$index]);

                break;
            }
        }

        return [$mod, $lines];
    }

    /** @param  array{min: int|float, max: int|float, ...}  $roll */
    private static function within(array $roll, int|float $value): bool
    {
        return self::clamped($roll, $value) === $value;
    }

    /** @param  array{min: int|float, max: int|float, ...}  $roll */
    private static function clamped(array $roll, int|float $value): int|float
    {
        return max(min($roll['min'], $roll['max']), min(max($roll['min'], $roll['max']), $value));
    }

    /**
     * A line's numbers in the order of the mod's rolls, told by the numbers its own line has
     * for them ("for 8 seconds when your Warcry counts at least 20 Power" has the Power's roll
     * first); as they are where those do not tell.
     *
     * @param  list<int|float>  $shown
     * @param  list<int|float>  $written  the numbers of the mod's own line, in its order
     * @param  list<array<string, mixed>>  $rolls
     * @return list<int|float>
     */
    private static function inRollOrder(array $shown, array $written, array $rolls): array
    {
        $places = array_map(static fn (array $roll): int|false => $roll['min'] === $roll['max'] ? array_search($roll['displayMin'], $written, false) : false, $rolls);

        return in_array(false, $places, true) || count(array_unique($places)) !== count($shown)
            ? $shown
            : array_map(static fn (int|false $place): int|float => $shown[(int) $place], $places);
    }

    /**
     * The values of a one-line mod off a line worded as it is with other numbers ("+36% to
     * Fire Resistance" for a mod fixed at +40%), and the lines without it; null where no line
     * is, or where its numbers do not all stand for a roll.
     *
     * @param  array<string, mixed>  $record
     * @param  list<array{min: int|float, max: int|float, displayMin: int|float|null, displayMax: int|float|null}>  $rolls
     * @param  array<int, string>  $lines
     * @return array{list<int|float>|null, array<int, string>}
     */
    private static function valuesPastRange(array $record, array $rolls, array $lines, bool $clamp): array
    {
        $stats = self::statLines($record);

        // A line from before the mod's wording had more to say ("Freezes targets with Opening
        // Blows", now "..., no more than once per enemy").
        $earlier = count($stats) === 1 ? array_find_key($lines, static fn (string $line): bool => str_starts_with($stats[0], "{$line}, ")) : null;

        if ($earlier !== null && ModLineText::numbers($stats[0]) === []) {
            unset($lines[$earlier]);

            return [array_map(static fn (array $roll): int|float => $roll['max'], $rolls), $lines];
        }

        if (count($stats) !== 1 || $rolls === []) {
            return [null, $lines];
        }

        $written = ModLineText::numbers($stats[0]);
        $only = self::onlyShownRoll($record['rolls'] ?? []);

        if ($only !== null) {
            foreach ($lines as $index => $line) {
                $number = self::changedNumber($line, $stats[0], $rolls[$only]['displayMin'] ?? null);

                if ($number !== null) {
                    unset($lines[$index]);

                    return [array_map(
                        static fn (array $roll, int $place): int|float => $place === $only ? self::raw($roll, (float) $number, $clamp) : $roll['max'],
                        $rolls,
                        array_keys($rolls),
                    ), $lines];
                }
            }
        }

        // A fixed roll the data gives no shown value of has it in its line (8 seconds for 8000 ms).
        if (count($written) === count($rolls)) {
            $rolls = array_map(
                static fn (array $roll, int|float $number): array => $roll['displayMin'] === null && $roll['min'] === $roll['max']
                    ? [...$roll, 'displayMin' => $number, 'displayMax' => $number]
                    : $roll,
                $rolls,
                $written,
            );
        }

        foreach ($lines as $index => $line) {
            $opposite = strtr($line, UniqueModLine::ANTONYMS);
            $negated = self::wording($line) !== self::wording($stats[0]);
            $shown = ModLineText::numbers($line);

            if (count($shown) !== count($rolls) || ($negated && ($opposite === $line || self::wording($opposite) !== self::wording($stats[0])))) {
                continue;
            }

            unset($lines[$index]);
            $shown = self::inRollOrder($shown, $written, $rolls);

            return [array_map(
                static fn (array $roll, int|float $number): int|float => self::raw($roll, (float) ($negated ? -$number : $number), $clamp),
                $rolls,
                $shown,
            ), $lines];
        }

        return [null, $lines];
    }

    /**
     * The values of a mod some of whose lines are found, with those of its other lines worded
     * as they are with other numbers ("an additional 7% of your maximum Life" for a mod fixed
     * at 6%), and the lines these are; only where it is plain which numbers are its rolls.
     *
     * @param  MatchedMod  $mod
     * @param  array<int, string>  $lines
     * @return array{list<int|float>, array<int, string>}
     */
    private static function otherLinesPastRange(array $mod, array $lines, bool $clamp): array
    {
        $values = $mod['values'];
        $taken = [];
        $stats = self::statLines($mod['record']);

        foreach (isset($mod['record']['rollOrder']) ? [] : self::rollPlaces($stats, $mod['record']['rolls'] ?? []) as $stat => $places) {
            if ($places === [] || in_array($stat, $mod['shown'], true)) {
                continue;
            }

            $worded = array_diff_key(ModLineText::tokens($stats[$stat]), $places);
            $index = array_find_key(array_diff_key($lines, $taken), static fn (string $line): bool => self::wording($line) === self::wording($stats[$stat])
                && array_diff_key(ModLineText::tokens($line), $places) === $worded);

            if ($index === null) {
                continue;
            }

            $taken[$index] = $lines[$index];

            foreach (array_intersect_key(ModLineText::numbers($lines[$index]), $places) as $place => $number) {
                $values[$places[$place]] = self::raw($mod['rolls'][$places[$place]], (float) $number, $clamp);
            }
        }

        return [array_values($values), $taken];
    }

    /**
     * Which numbers of a mod's lines are which of its rolls, line by line: a range is the next
     * roll that rolls, a number the next one fixed at it, any other the wording's own ("per 100
     * maximum Life"). Nothing where some roll is not found so.
     *
     * @param  list<string>  $stats
     * @param  list<array<string, mixed>>  $rolls
     * @return list<array<int, int>>
     */
    private static function rollPlaces(array $stats, array $rolls): array
    {
        $rolls = array_filter($rolls, static fn (array $roll): bool => ($roll['described'] ?? true) !== false);
        $places = [];

        foreach ($stats as $stat) {
            $own = [];

            foreach (ModLineText::tokens($stat) as $place => $token) {
                $next = array_key_first($rolls);

                if ($next === null) {
                    break;
                }

                ['min' => $min, 'max' => $max] = $rolls[$next];
                $isRoll = str_starts_with($token, '(') ? $min !== $max : $min === $max && abs((float) $token) === abs((float) ($rolls[$next]['displayMin'] ?? $min));

                if ($isRoll) {
                    $own[$place] = $next;
                    unset($rolls[$next]);
                }
            }

            $places[] = $own;
        }

        return $rolls === [] ? $places : [];
    }

    /**
     * The place of the one roll a mod's line shows, where it is fixed and shows no other.
     *
     * @param  list<array<string, mixed>>  $rolls
     */
    private static function onlyShownRoll(array $rolls): ?int
    {
        $shown = array_keys(array_filter($rolls, static fn (array $roll): bool => ($roll['described'] ?? true) !== false && ($roll['displayMin'] ?? null) !== null));

        return count($shown) === 1 && $rolls[$shown[0]]['min'] === $rolls[$shown[0]]['max'] ? $shown[0] : null;
    }

    /**
     * The one number of a line that differs from its mod's, where that is the mod's roll: the
     * others are the wording's ("at 43% buildup instead of 100%" for a mod fixed at 50%).
     */
    private static function changedNumber(string $line, string $stat, int|float|null $roll): int|float|null
    {
        $written = ModLineText::numbers($stat);
        $changed = array_diff_assoc(ModLineText::numbers($line), $written);
        $place = array_key_first($changed);

        return $place !== null && count($changed) === 1 && isset($written[$place]) && (float) $written[$place] === (float) $roll
            && self::singular(self::wording($line)) === self::singular(self::wording($stat)) ? $changed[$place] : null;
    }

    /** A wording with a time in the one form it has for any number of seconds. */
    private static function singular(string $wording): string
    {
        return str_replace('seconds', 'second', $wording);
    }

    private static function wording(string $line): string
    {
        return str_replace('+', '', ModLineText::template($line));
    }

    /**
     * The options a unique's lines show, for the choices `$picks` leaves open (a PoB item
     * exported without its variant pick): each choice the option whose lines match the most
     * lines no choice before it took (Mageblood's legacies, one per choice), those within
     * their range first, then the narrower range, of several rolls the one whose line comes
     * first on the item, the choice left to its default where no option's line shows. A line two choices bring
     * together tells both.
     *
     * @param  array<string, string>  $picks
     * @param  list<string>  $rawLines
     * @return array<string, string>
     */
    public function inferPicks(string $unique, array $picks, array $rawLines, ?string $onBase = null): array
    {
        $definition = $this->icons->uniqueDefinition($unique, $onBase);

        if ($definition === null) {
            return $picks;
        }

        $records = $this->icons->uniqueModRecords($definition);
        $definitionLines = [...$definition['implicits'] ?? [], ...$definition['explicits']];
        /** @var array<int, string> $taken the choice that took each line */
        $taken = [];

        // A line of a skill has the level the item grants it at, a mod only its name.
        $rawLines = array_map(static fn (string $line): string => (string) preg_replace('/^Grants Skill: Level \d+ /', 'Grants Skill: ', $line), $rawLines);

        foreach ($definition['choices'] ?? [] as $choice) {
            if (isset($picks[$choice['id']])) {
                continue;
            }

            $best = null;
            $linesOf = [];

            foreach ($definitionLines as $line) {
                if (! self::fitsPicks($line, $picks)) {
                    continue;
                }

                foreach ($line['when'][$choice['id']] ?? [] as $option) {
                    $linesOf[$option][] = $line;
                }
            }

            foreach ($choice['options'] as $option) {
                $shown = [];
                $inRange = 0;
                $width = 0.0;

                foreach ($linesOf[$option['id']] ?? [] as $line) {
                    foreach ([...self::templates($line, $records), ...self::skillTemplates($line, $records)] as $template) {
                        foreach ($rawLines as $index => $text) {
                            $isFree = ! isset($taken[$index]) || isset($line['when'][$taken[$index]]);

                            $values = $isFree && ! isset($shown[$index]) ? $template->matchConcrete($text) : null;

                            if ($values !== null) {
                                $shown[$index] = true;
                                $inRange += (int) $template->isWithin($values);
                                $width += array_sum(array_map(static fn (array $roll): float => $roll['max'] - $roll['min'], $template->rolls));
                                break;
                            }
                        }
                    }
                }

                // Only choices that pick a roll have a mod each, whose order the item shows.
                $isRoll = array_any($linesOf[$option['id']] ?? [], static fn (array $line): bool => isset($line['shown']));
                $rank = $shown === [] ? null : [$inRange, count($shown), -$width, $isRoll ? -min(array_keys($shown)) : 0];

                if ($rank !== null && ($best === null || $rank > $best['rank'])) {
                    $best = ['option' => (string) $option['id'], 'shown' => $shown, 'rank' => $rank];
                }
            }

            if ($best !== null) {
                $picks[$choice['id']] = $best['option'];
                $taken += array_fill_keys(array_keys($best['shown']), $choice['id']);
            }
        }

        return $picks;
    }

    /**
     * Whether a unique has a line by the first option of a choice none was picked for. One a
     * Vaal modifier replaced is none it has.
     *
     * @param  array<string, mixed>  $item  see {@see PlanItemSchema::canonicalItem()}
     */
    public function hasOpenOption(array $item): bool
    {
        $definition = ($item['base']['type'] ?? null) === 'unique' ? $this->icons->uniqueDefinition($item['base']['id'], IconResolver::otherBase($item)) : null;

        if ($definition === null) {
            return false;
        }

        $open = array_filter(
            [...UniqueCatalog::activeLines($definition, 'implicits', $item['picks']), ...UniqueCatalog::activeLines($definition, 'explicits', $item['picks'])],
            static fn (array $line): bool => array_diff_key($line['when'] ?? [], $item['picks']) !== [],
        );
        $absent = $item['absentLines'] ?? [];
        $vaal = array_diff(UniqueModCatalog::idsOf($this->icons->itemDefinition($item) ?? []), UniqueModCatalog::idsOf($definition));

        return count($open) > count($vaal) || array_any($open, static fn (array $line): bool => ! in_array(UniqueCatalog::lineKey($line), $absent, true));
    }

    /**
     * Whether a definition line can come with the options picked so far.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, string>  $picks
     */
    private static function fitsPicks(array $line, array $picks): bool
    {
        return array_all($line['when'] ?? [], static fn (array $options, string $choice): bool => ! isset($picks[$choice]) || in_array($picks[$choice], $options, true));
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
            return array_map(UniqueModLine::parse(...), explode("\n", (string) $line['text']));
        }

        return array_map(UniqueModLine::parse(...), self::statLines(self::asShown($line, $records[$line['id'] ?? ''] ?? [])));
    }

    /**
     * The lines of the skills a definition line's mod grants, which its own lines may not name.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, array<string, mixed>>  $records
     * @return list<UniqueModLine>
     */
    private static function skillTemplates(array $line, array $records): array
    {
        return array_map(
            static fn (array $skill): UniqueModLine => UniqueModLine::parse("Grants Skill: {$skill['name']}"),
            array_values($records[$line['id'] ?? '']['grantedSkills'] ?? []),
        );
    }

    /**
     * A mod's record with its lines as its definition line has them (`shown`, see
     * {@see PickedRollLines}).
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private static function asShown(array $line, array $record): array
    {
        return isset($line['shown']) ? ['stats' => [$line['shown']]] + $record : $record;
    }

    /**
     * A mod's lines as the game shows them: a stat's description may break inside itself
     * ("...from a nearby \nMinion to deal ..."), which the item shows as two lines.
     *
     * @param  array<string, mixed>  $record
     * @return list<string>
     */
    private static function statLines(array $record): array
    {
        $lines = [];

        foreach (is_array($record['stats'] ?? null) ? $record['stats'] : [] as $stat) {
            foreach (explode("\n", (string) $stat) as $line) {
                if (trim($line) !== '') {
                    $lines[] = trim($line);
                }
            }
        }

        return $lines;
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
            // The data gives the shown ends low to high: a "(10-20)% less" of -20 to -10 shows
            // its lowest roll as 20.
            $isOpposite = $roll['max'] <= 0 && ($roll['displayMin'] ?? -1) >= 0;
            $own = [
                'min' => $roll['min'],
                'max' => $roll['max'],
                'displayMin' => $roll[$isOpposite ? 'displayMax' : 'displayMin'] ?? null,
                'displayMax' => $roll[$isOpposite ? 'displayMin' : 'displayMax'] ?? null,
            ];
            $range = $override[$index] ?? null;

            if ($range === null) {
                return $own;
            }

            // The line's own range, shown along the mod's own display range (420-720 per
            // minute shows 7-12 per second, so does any part of it).
            return [
                'min' => $range[0],
                'max' => $range[1],
                'displayMin' => self::shown($own, $range[0]),
                'displayMax' => self::shown($own, $range[1]),
            ];
        }, array_values($record['rolls'] ?? []), array_keys(array_values($record['rolls'] ?? [])));
    }

    /**
     * A raw value as its line shows it, along the roll's display range; the value itself
     * where the roll shows its raw value.
     *
     * @param  array{min: int|float, max: int|float, displayMin: int|float|null, displayMax: int|float|null}  $roll
     */
    private static function shown(array $roll, int|float $raw): int|float|null
    {
        if ($roll['displayMin'] === null || $roll['displayMax'] === null) {
            return null;
        }

        if ($roll['min'] === $roll['max']) {
            return $roll['displayMax'];
        }

        return $roll['displayMin'] + ($raw - $roll['min']) * ($roll['displayMax'] - $roll['displayMin']) / ($roll['max'] - $roll['min']);
    }

    /**
     * A shown number's raw value along the roll's display range, kept within the roll where
     * `$clamp`; the number itself where the roll shows its raw value.
     *
     * @param  array{min: int|float, max: int|float, displayMin: int|float|null, displayMax: int|float|null}  $roll
     */
    private static function raw(array $roll, float $shown, bool $clamp): int|float
    {
        $displayMin = $roll['displayMin'];
        $displayMax = $roll['displayMax'];

        $raw = match (true) {
            $displayMin === null || $displayMax === null => $shown,
            // One value shown: its scale is all there is to go by.
            $displayMin === $displayMax => (float) $displayMax === 0.0 ? $shown : $shown * $roll['max'] / $displayMax,
            default => $roll['min'] + ($shown - $displayMin) * ($roll['max'] - $roll['min']) / ($displayMax - $displayMin),
        };

        $raw = is_int($roll['min']) && is_int($roll['max']) ? (int) round($raw) : $raw;

        return $clamp ? self::clamped($roll, $raw) : $raw;
    }
}
