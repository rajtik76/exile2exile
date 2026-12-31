<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

use App\Pob\GameData\PickedRollLines;
use App\Pob\ModCatalogue;

/**
 * Reverse-matches an item's rendered author-mod lines to GGPK affix ids. Lines are read
 * in order and matched against the affixes that can roll on the item's base, picking
 * the tier whose value range(s) contain the rolled value(s). A hybrid affix renders as
 * several consecutive PoB lines, so a multi-stat candidate is matched over that many
 * lines at once (the longest match wins, so a hybrid's first line isn't stolen by a
 * single-stat affix). Per-rarity prefix/suffix caps and mutual-exclusion families are
 * respected, so the result always passes {@see ModCatalogue::modErrors}. Every matched
 * line is frozen into a full snapshot ({@see ModCatalogue::modSnapshot}) rather than a
 * bare id, so a future GGPK patch renaming or dropping the id can never invalidate an
 * already-produced result. Lines that don't resolve (unknown wording, out-of-range
 * rolls, a hybrid whose lines don't all fit) are reported back as dropped.
 *
 * @phpstan-type AffixCandidate array{id: string, type: string, statCount: int, template: string, statTemplates: list<string>, stats?: list<string>, spawnLevel?: int, scale?: float, taggedScale?: float, rolls: list<array{stat: string, min: int, max: int}>, families: list<string>, desecrated?: bool, bloodforged?: bool, crafted: bool}
 */
final readonly class AffixMatcher
{
    /** How the sentence of a radius jewel's affix ends, before what it grants. */
    private const string RADIUS_SENTENCE = ' also grant ';

    private NamedAffixMatcher $named;

    public function __construct(
        private ModCatalogue $mods,
        private AggregateSplitter $splitter = new AggregateSplitter,
    ) {
        $this->named = new NamedAffixMatcher($mods);
    }

    /**
     * Match an item's rendered lines against the affixes its base can carry. Returns the
     * matched stats and the lines that could not be explained: a value over every tier's
     * range too, as what raised it (a quality the export leaves out, a sanctification) leaves
     * the roll a guess. `wordedAs` has the affix such a line is worded as, by the line.
     *
     * @param  list<string>  $lines
     * @param  list<string>  $tags
     * @param  list<string>  $augmentTags  the tags the item's runes give it
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes the item takes
     * @param  ?int  $itemLevel  the item's level, by which a summed line is told from a tier above it
     * @param  list<array{id: string, positions: list<float>}>  $affixes  the affixes the item names itself, placed first
     * @param  ?string  $base  the item's base by name
     * @param  ?ModMagnitudes  $magnitudes  what raises the rolls the lines show; null where they show them as rolled
     * @param  list<string>  $desecrated  the lines the item says are of a desecrated affix
     * @param  list<string>  $fractured  the lines the item says are fractured, as a Bloodforged affix always is
     * @param  bool  $sanctified  whether the values of the affixes it names go as far as sanctifying takes them
     * @return array{stats: list<array{shown?: string, modId: ?string, text: string, name: ?string, type: ?string, family: ?string, tier: ?int, rolls: ?list<array{stat: string, min: int|float, max: int|float}>, values: list<int|float>}>, dropped: list<string>, wordedAs: array<string, string>}
     */
    public function match(array $lines, int|string|null $domain, array $tags, ?string $itemClass, array $limits, array $augmentTags = [], ?string $rarity = null, ?int $itemLevel = null, array $affixes = [], ?string $base = null, ?ModMagnitudes $magnitudes = null, array $desecrated = [], bool $sanctified = false, array $fractured = []): array
    {
        if ($limits['prefix'] + $limits['suffix'] === 0 || $domain === null || $tags === []) {
            return ['stats' => [], 'dropped' => $lines, 'wordedAs' => []];
        }

        $magnitudes ??= ModMagnitudes::none();
        $candidates = $this->candidates($domain, $tags, $itemClass, $augmentTags, $rarity, $base, $magnitudes);
        $bloodforged = $candidates;
        $candidates = array_values(array_filter($candidates, static fn (array $candidate): bool => ! ($candidate['bloodforged'] ?? false)));
        $limits = $this->raisedLimits($limits, $lines, $candidates);
        [$placed, $lines] = $this->named->place($lines, $affixes, array_column($candidates, 'id'), $limits, $sanctified);

        // Desecrated, essence and genesis-tree affixes reach a base only through
        // crafting, so they must not compete with naturally rolling affixes: the
        // desecrated life+mana hybrid would otherwise steal two adjacent natural lines
        // (the longest match wins). They join as a second pass, only for lines no
        // natural affix explains, but for a line the item says is of a desecrated one.
        $natural = array_values(array_filter(
            $candidates,
            static fn (array $candidate): bool => ! $candidate['crafted'],
        ));

        $marked = $desecrated === [] ? [] : array_values(array_filter($candidates, static fn (array $candidate): bool => $candidate['desecrated'] ?? false));
        $unmatched = [];

        // Collect each rendered line's viable affix matches. A line can fit both a prefix
        // and a suffix (e.g. "increased Rarity of Items found" exists as either), so every
        // viable type is recorded rather than one being picked arbitrarily.
        $pending = [];
        $index = 0;

        while ($index < count($lines)) {
            $options = (in_array($lines[$index], $desecrated, true) ? $this->matchOptions($lines, $index, $marked, $magnitudes) : null)
                ?? $this->matchOptions($lines, $index, $natural, $magnitudes)
                ?? $this->matchOptions($lines, $index, in_array($lines[$index], $fractured, true) ? $bloodforged : $candidates, $magnitudes);

            if ($options === null) {
                $unmatched[] = $lines[$index];
                $index++;

                continue;
            }

            $pending[] = $options;
            $index += $options['statCount'];
        }

        // Assign the mods that can only be one type first and the ambiguous ones (a prefix
        // and a suffix both fit) last, so a two-way mod takes whichever slot the definite
        // mods leave open - mirroring how a legal item must split into its 3 + 3.
        usort($pending, static fn (array $a, array $b): int => count($a['options']) <=> count($b['options']));

        // A tier above the item's level is more likely two lower mods added together, but real
        // items do have such tiers: a split stands only where it costs no other line its mod.
        [$context, $left] = $this->place($pending, $unmatched, $lines, $candidates, $limits, $itemLevel, splitAboveLevel: false, placed: $placed, magnitudes: $magnitudes);

        if ($itemLevel !== null) {
            [$splitContext, $splitLeft] = $this->place($pending, $unmatched, $lines, $candidates, $limits, $itemLevel, splitAboveLevel: true, placed: $placed, magnitudes: $magnitudes);

            if (count($splitLeft) <= count($left)) {
                [$context, $left] = [$splitContext, $splitLeft];
            }
        }

        if ($left !== []) {
            [$context, $left] = $this->fewerLeft($lines, $candidates, $limits, $itemLevel, $placed, $magnitudes, $desecrated, $context, $left);
        }

        return ['stats' => $this->snapshots($context), 'dropped' => $left, 'wordedAs' => self::wordedAs($left, $candidates)];
    }

    /**
     * The item with the affixes that explain the most of its lines ({@see AffixAssignment}),
     * its summed lines split, where that leaves fewer lines than there are left now.
     *
     * @param  list<string>  $lines
     * @param  list<AffixCandidate>  $candidates
     * @param  array{prefix: int, suffix: int, total?: int}  $limits
     * @param  list<string>  $desecrated
     * @param  list<string>  $left
     * @return array{MatchContext, list<string>}
     */
    private function fewerLeft(array $lines, array $candidates, array $limits, ?int $itemLevel, MatchContext $placed, ModMagnitudes $magnitudes, array $desecrated, MatchContext $context, array $left): array
    {
        [$better, $unmatched] = AffixAssignment::of(
            $lines,
            $candidates,
            $limits,
            $placed,
            fn (array $window, array $candidate): ?array => $this->matchOptions($window, 0, [$candidate], $magnitudes)['options'][$candidate['type']] ?? null,
            static fn (string $line, array $candidate): bool => $candidate['crafted'] && ! (($candidate['desecrated'] ?? false) && in_array($line, $desecrated, true)),
        );
        $unmatched = $this->split($unmatched, $lines, $candidates, $limits, $better, $itemLevel, $magnitudes);

        return count($unmatched) < count($left) ? [$better, $unmatched] : [$context, $left];
    }

    /**
     * The affix each line is worded as, by the line: of several the one of that line alone
     * whose range its value is nearest to. A line of a radius jewel may lack the sentence that
     * says what it is granted to. None for a line no affix has.
     *
     * @param  list<string>  $lines
     * @param  list<AffixCandidate>  $candidates
     * @return array<string, string>
     */
    private static function wordedAs(array $lines, array $candidates): array
    {
        $ids = [];

        foreach ($lines as $line) {
            $template = ModLineText::template($line);
            $value = ModLineText::numbers($line)[0] ?? 0;
            $isWorded = static fn (array $candidate): bool => array_any(
                $candidate['statTemplates'],
                static fn (string $stat): bool => $stat === $template || str_ends_with($stat, self::RADIUS_SENTENCE.$template),
            );
            $worded = array_filter($candidates, $isWorded);
            $alone = array_filter($worded, static fn (array $candidate): bool => $candidate['statCount'] === 1);
            $worded = array_values($alone === [] ? $worded : $alone);
            usort($worded, static fn (array $a, array $b): int => self::distance($a, $value) <=> self::distance($b, $value));

            if ($worded !== []) {
                $ids[$line] = $worded[0]['id'];
            }
        }

        return $ids;
    }

    /**
     * How far a value is from the first roll of an affix.
     *
     * @param  AffixCandidate  $candidate
     */
    private static function distance(array $candidate, int|float $value): float
    {
        $roll = $candidate['rolls'][0] ?? null;

        return $roll === null ? 0.0 : (float) max(0, min($roll['min'], $roll['max']) - $value, $value - max($roll['min'], $roll['max']));
    }

    /**
     * The limits with what the item's own lines add: a Liquid Emotion's "+1 Prefix Modifier
     * allowed" on a jewel.
     *
     * @param  array{prefix: int, suffix: int, total?: int}  $limits
     * @param  list<string>  $lines
     * @param  list<AffixCandidate>  $candidates
     * @return array{prefix: int, suffix: int, total?: int}
     */
    private function raisedLimits(array $limits, array $lines, array $candidates): array
    {
        foreach (array_filter($lines, static fn (string $line): bool => str_contains($line, 'Modifier allowed')) as $line) {
            $raising = array_find($candidates, fn (array $candidate): bool => ($this->mods->resolve($candidate['id'])['stats'] ?? null) === [$line]);
            $raise = $raising === null ? ['prefix' => 0, 'suffix' => 0] : $this->mods->limitRaise($raising['id']);

            $limits['prefix'] += $raise['prefix'];
            $limits['suffix'] += $raise['suffix'];

            if (isset($limits['total'])) {
                $limits['total'] += array_sum($raise);
            }
        }

        return $limits;
    }

    /**
     * Every placed affix as a full snapshot, taken while the catalogue lookup is still
     * cheap and certain - nothing downstream ever resolves a modId again. `shown` is the
     * wording it was read off, where that is not the one of its roll.
     *
     * @return list<array{shown?: string, modId: ?string, text: string, name: ?string, type: ?string, family: ?string, tier: ?int, rolls: ?list<array{stat: string, min: int|float, max: int|float}>, values: list<int|float>}>
     */
    private function snapshots(MatchContext $context): array
    {
        return array_map(
            fn (array $stat): array => [
                ...$this->mods->modSnapshot($stat['modId'], $stat['values'], $stat['text']),
                ...(isset($stat['shown']) && $stat['shown'] !== $stat['text'] ? ['shown' => $stat['shown']] : []),
            ],
            $context->stats,
        );
    }

    /**
     * Place the matched lines on an item, then split the summed ones. With $splitAboveLevel
     * a line only a tier above the item's level fits is placed last, as two mods of its
     * level where two add up to it. Returns the item and the lines left over.
     *
     * @param  list<array{statCount: int, lines: list<string>, options: array<string, array{id: string, values: list<int|float>, families: list<string>, text: string, shown: string}>}>  $pending
     * @param  list<string>  $unmatched
     * @param  list<string>  $lines
     * @param  list<AffixCandidate>  $candidates
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes the item takes
     * @return array{MatchContext, list<string>}
     */
    private function place(array $pending, array $unmatched, array $lines, array $candidates, array $limits, ?int $itemLevel, bool $splitAboveLevel, MatchContext $placed, ModMagnitudes $magnitudes): array
    {
        $context = clone $placed;
        $spawnLevels = array_column($candidates, 'spawnLevel', 'id');
        $aboveLevel = [];

        foreach ($pending as $entry) {
            if ($splitAboveLevel && $entry['statCount'] === 1
                && array_all($entry['options'], static fn (array $option): bool => ($spawnLevels[$option['id']] ?? 0) > $itemLevel)) {
                $aboveLevel[] = $entry;
            } elseif (! $this->assignOptions($entry['options'], $limits, $context)) {
                $unmatched = [...$unmatched, ...$entry['lines']];
            }
        }

        foreach ($aboveLevel as $entry) {
            if ($this->split($entry['lines'], $lines, $candidates, $limits, $context, $itemLevel, $magnitudes, withinLevel: true) !== []
                && ! $this->assignOptions($entry['options'], $limits, $context)) {
                $unmatched = [...$unmatched, ...$entry['lines']];
            }
        }

        // A line whose value tops every single tier is a summed (aggregate) line, as the
        // game renders same-stat mods added together. Try to split it back into real
        // affixes (pure + hybrid, or two same-wording pures of different families).
        $unmatched = $this->split($unmatched, $lines, $candidates, $limits, $context, $itemLevel, $magnitudes);

        // A split can take a mod off again (the companion line's), which leaves its family
        // to a line that clashed with it.
        $unmatched = array_values(array_filter($unmatched, function (string $line) use ($candidates, $limits, $context, $magnitudes): bool {
            $options = $this->matchOptions([$line], 0, $candidates, $magnitudes);

            return $options === null || ! $this->assignOptions($options['options'], $limits, $context);
        }));

        return [$context, $unmatched];
    }

    /**
     * Split summed lines ({@see AggregateSplitter::decompose}), those without the Catalyst's
     * quality by the scales they have.
     *
     * @param  list<string>  $unmatched
     * @param  list<string>  $lines
     * @param  list<AffixCandidate>  $candidates
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes the item takes
     * @return list<string> the lines left
     */
    private function split(array $unmatched, array $lines, array $candidates, array $limits, MatchContext $context, ?int $itemLevel, ModMagnitudes $magnitudes, bool $withinLevel = false): array
    {
        $tagged = array_values(array_filter($unmatched, $magnitudes->isTagged(...)));
        $others = array_values(array_filter($unmatched, static fn (string $line): bool => ! $magnitudes->isTagged($line)));
        $left = $others === [] ? [] : $this->splitter->decompose($others, $lines, $candidates, $limits, $context, $itemLevel, $withinLevel);

        if ($tagged === []) {
            return $left;
        }

        $asTagged = array_map(static fn (array $candidate): array => [...$candidate, 'scale' => $candidate['taggedScale'] ?? 1.0], $candidates);

        return [...$left, ...$this->splitter->decompose($tagged, $lines, $asTagged, $limits, $context, $itemLevel, $withinLevel)];
    }

    /**
     * Assign one line's viable options into the running item context: the first
     * generation type with a free slot and no family clash wins. Returns whether the
     * line was placed.
     *
     * @param  array<string, array{id: string, values: list<int|float>, families: list<string>, text: string, shown: string}>  $options
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes the item takes
     */
    private function assignOptions(array $options, array $limits, MatchContext $context): bool
    {
        foreach ($options as $type => $option) {
            if ($context->takes($type, $limits)
                && array_intersect($option['families'], $context->families) === []) {
                $context->counts[$type]++;
                $context->families = [...$context->families, ...$option['families']];
                $context->stats[] = ['modId' => $option['id'], 'values' => $option['values'], 'text' => $option['text'], 'shown' => $option['shown']];

                return true;
            }
        }

        return false;
    }

    /**
     * The affixes that can roll on a base (its domain + tags), each flattened to a matchable
     * candidate: its stat count, the number-free template of its stat line(s) joined in text
     * order, its tier roll ranges, its generation type and its mutual-exclusion families. A
     * multi-stat (hybrid) affix keeps all its lines so it can be matched over the same number
     * of consecutive PoB lines.
     *
     * Candidates only a craft can put on the base (desecrated, essence, genesis tree, a
     * rune's tag) carry `crafted: true`, so the matcher can hold them back behind natural
     * affixes.
     *
     * @param  list<string>  $tags
     * @param  list<string>  $augmentTags
     * @return list<AffixCandidate>
     */
    private function candidates(int|string $domain, array $tags, ?string $itemClass, array $augmentTags, ?string $rarity, ?string $base, ModMagnitudes $magnitudes): array
    {
        $candidates = [];

        // No group limit: the reverse-match must see every affix the base can carry,
        // not the first page the editor's search UI shows.
        foreach ($this->mods->search($domain, $tags, '', PHP_INT_MAX, $itemClass, $rarity, $augmentTags, base: $base) as $group) {
            foreach ($group['tiers'] as $tier) {
                $mod = $magnitudes->isNone() ? [] : $this->mods->resolve($tier['id']) ?? [];
                $statTemplates = array_map(ModLineText::template(...), $tier['stats']);

                $candidate = [
                    'id' => $tier['id'],
                    'type' => $group['type'],
                    'statCount' => count($tier['stats']),
                    'template' => implode("\n", $statTemplates),
                    // The per-stat-line templates, so a hybrid can be reasoned about one
                    // stat at a time (which of its stats a summed line belongs to).
                    'statTemplates' => $statTemplates,
                    'stats' => $tier['stats'],
                    'spawnLevel' => $tier['spawnLevel'],
                    'rolls' => self::withUnits($tier['rolls'], $mod['rawRolls'] ?? []),
                    'families' => $tier['families'],
                    // How many times its rolls the item shows.
                    'scale' => $magnitudes->scaleOf($mod),
                    'taggedScale' => $magnitudes->scaleOf($mod, isTagged: true),
                    'desecrated' => $tier['desecrated'],
                    'bloodforged' => $tier['bloodforged'],
                    'crafted' => $tier['desecrated'] || $tier['bloodforged'] || $tier['essence'] || $tier['genesis'] || $tier['emotion'] || $tier['influence'],
                ];
                array_push($candidates, ...$this->byName($candidate));
            }
        }

        return $candidates;
    }

    /**
     * The candidate, or one for each thing its roll picks by a number, worded with its name
     * ("Legacy of Jade" for the seventh of "Legacy of (1-14)").
     *
     * @param  AffixCandidate  $candidate
     * @return list<AffixCandidate>
     */
    private function byName(array $candidate): array
    {
        $roll = $candidate['rolls'][0] ?? null;
        $names = $roll === null || $candidate['statCount'] !== 1 || count($candidate['rolls']) !== 1 ? [] : $this->mods->namesOf($roll['stat']);

        return $names === [] ? [$candidate] : array_map(static function (int $value, string $name) use ($candidate, $roll): array {
            $line = PickedRollLines::named($candidate['stats'][0] ?? '', $name);
            $template = ModLineText::template($line);

            return ['stats' => [$line], 'template' => $template, 'statTemplates' => [$template], 'rolls' => [['min' => $value, 'max' => $value] + $roll]] + $candidate;
        }, array_keys($names), $names);
    }

    /**
     * An affix's rolls as its line shows them, each with the unit the game keeps it in and
     * whether it scales it.
     *
     * @param  list<array{stat: string, min: int, max: int}>  $rolls
     * @param  list<array<string, mixed>>  $raw
     * @return list<array{stat: string, min: int, max: int, ...}>
     */
    private static function withUnits(array $rolls, array $raw): array
    {
        return array_map(
            static fn (array $roll, int $index): array => isset($raw[$index])
                ? [...$roll, 'unit' => $raw[$index]['unit'] ?? null, 'scalable' => $raw[$index]['scalable'] ?? true, 'displayMin' => $roll['min'], 'displayMax' => $roll['max']]
                : $roll,
            $rolls,
            array_keys($rolls),
        );
    }

    /**
     * The affix matches for the run of lines starting at $index: a candidate of N stats
     * matches when the next N lines cover its stat templates (in any order - PoB renders
     * a hybrid's lines in on-screen order, not GGPK stat order) and their rolled values
     * map onto the tier's ranges (see {@see canonicalValues}). The longest match wins (a
     * hybrid isn't pre-empted by a single-stat affix matching only its first line), and
     * every viable generation type is returned - one per type - so an ambiguous line
     * (both a prefix and a suffix fit) can be assigned its type later. Null when nothing
     * fits.
     *
     * @param  list<string>  $lines
     * @param  list<AffixCandidate>  $candidates
     * @return array{statCount: int, lines: list<string>, options: array<string, array{id: string, values: list<int|float>, families: list<string>, text: string, shown: string}>}|null
     */
    private function matchOptions(array $lines, int $index, array $candidates, ModMagnitudes $magnitudes): ?array
    {
        $viable = [];

        foreach ($candidates as $candidate) {
            $statCount = $candidate['statCount'];

            if ($index + $statCount > count($lines)) {
                continue;
            }

            $shown = array_slice($lines, $index, $statCount);
            $order = self::alignWindow($shown, $candidate['statTemplates']);
            $scale = $candidate[array_any($shown, $magnitudes->isTagged(...)) ? 'taggedScale' : 'scale'] ?? 1.0;

            if ($order === null) {
                continue;
            }

            $window = $shown;

            foreach ($scale === 1.0 ? [] : $order as $stat => $position) {
                $window[$position] = ModMagnitudes::unscaled($shown[$position], $scale, $candidate['stats'][$stat] ?? '', $candidate['rolls']);
            }

            if (in_array(null, $window, true)) {
                continue;
            }

            $ordered = array_map(static fn (int $position): string => $window[$position], $order);

            $values = self::canonicalValues($candidate['rolls'], ModLineText::rolledNumbers(implode("\n", $ordered), $candidate['stats'] ?? [], count($candidate['rolls'])));

            if ($values !== null) {
                $viable[] = [
                    'statCount' => $statCount,
                    'type' => $candidate['type'],
                    'id' => $candidate['id'],
                    'values' => $values,
                    'families' => $candidate['families'],
                    // The window's own on-screen order, not the candidate's stat order -
                    // the frozen snapshot keeps exactly what the author saw rendered.
                    'text' => implode("\n", $window),
                    'shown' => implode("\n", $shown),
                ];
            }
        }

        if ($viable === []) {
            return null;
        }

        // Keep only the longest match, then one option per generation type: the first
        // viable tier.
        $statCount = max(array_map(static fn (array $match): int => $match['statCount'], $viable));
        $options = [];

        foreach ($viable as $match) {
            if ($match['statCount'] !== $statCount) {
                continue;
            }

            $options[$match['type']] ??= $match;
        }

        return [
            'statCount' => $statCount,
            'lines' => array_slice($lines, $index, $statCount),
            'options' => array_map(
                static fn (array $match): array => [
                    'id' => $match['id'],
                    'values' => $match['values'],
                    'families' => $match['families'],
                    'text' => $match['text'],
                    'shown' => $match['shown'],
                ],
                $options,
            ),
        ];
    }

    /**
     * Where in a window of rendered lines each of the candidate's stats is, matching
     * by number-free template, or null when the window doesn't cover the candidate's
     * stats exactly. A one-stat candidate reduces to a plain template comparison.
     *
     * @param  list<string>  $window
     * @param  list<string>  $statTemplates
     * @return list<int>|null
     */
    private static function alignWindow(array $window, array $statTemplates): ?array
    {
        $ordered = [];
        $used = [];

        foreach ($statTemplates as $statTemplate) {
            $found = array_find_key($window, fn ($line, $i) => ! isset($used[$i]) && ModLineText::template($line) === $statTemplate);
            if ($found === null) {
                return null;
            }

            $used[$found] = true;
            $ordered[] = $found;
        }

        return $ordered;
    }

    /**
     * Map a window's parsed numbers onto the tier's rolls, returning the values exactly
     * as the catalogue stores them, or null when they cannot be explained. Beyond the
     * plain one-in-range-value-per-roll case this accepts three renderings PoB uses:
     * a negative roll shown positive under inverted wording ("50% reduced ..." for a
     * -50 roll), a per-minute roll shown per second (flask charge gain), and a constant
     * hidden roll that renders no number at all (the boolean of "Instant Recovery").
     *
     * @param  list<array{stat: string, min: int, max: int}>  $rolls
     * @param  list<int|float>  $values
     * @return list<int|float>|null
     */
    public static function canonicalValues(array $rolls, array $values): ?array
    {
        if (count($values) > count($rolls)) {
            return null;
        }

        // How many rolls may self-fill because their number never renders.
        $hidden = count($rolls) - count($values);
        $canonical = [];
        $next = 0;

        foreach ($rolls as $roll) {
            $value = $values[$next] ?? null;

            if ($value !== null) {
                $renderings = [$value, -$value];

                if (str_contains($roll['stat'], 'every_minute')) {
                    $renderings[] = ModLineText::asWhole(round($value * 60, 4));
                }

                foreach ($renderings as $rendering) {
                    if ($rendering >= $roll['min'] && $rendering <= $roll['max']) {
                        $canonical[] = $rendering;
                        $next++;

                        continue 2;
                    }
                }
            }

            if ($hidden > 0 && $roll['min'] === $roll['max']) {
                $canonical[] = $roll['min'];
                $hidden--;

                continue;
            }

            return null;
        }

        return $next === count($values) ? $canonical : null;
    }
}
