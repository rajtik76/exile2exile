<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

/**
 * Splits summed (aggregate) mod lines back into the real affixes behind them. The game
 * renders same-stat rolls added together, so a rendered line can top every single
 * tier's ceiling - the true item carries several mods that only show as one line.
 *
 * @phpstan-import-type AffixCandidate from AffixMatcher
 */
final class AggregateSplitter
{
    /**
     * Split summed lines back into real affixes. Two shapes are recovered: a pure affix
     * plus a two-stat hybrid whose companion stat is another summed line (e.g. Legend's
     * 94% + Predator's 41% and its +46 life), and two pure affixes of the same wording
     * from different families (a natural tier plus a craft-only desecrated/genesis tier,
     * e.g. "147% increased Energy Shield" or a doubled "Adds X to Y Lightning damage").
     * Lines it can't split are returned still unmatched. Best-effort: the split's exact
     * tiers aren't recoverable from a sum, but the totals match what the game shows.
     * With an item level, parts that go on at it are tried before any other; $withinLevel
     * takes those alone.
     *
     * @param  list<string>  $unmatched
     * @param  list<string>  $lines
     * @param  list<AffixCandidate>  $candidates
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes the item takes
     * @param  bool  $withinLevel  whether only parts the item level lets on may explain a line
     * @return list<string> the lines still unmatched after decomposition
     */
    public function decompose(array $unmatched, array $lines, array $candidates, array $limits, MatchContext $context, ?int $itemLevel = null, bool $withinLevel = false): array
    {
        $aggregates = $this->aggregateValues($lines);
        $stillUnmatched = [];
        $within = self::withinLevel($candidates, $itemLevel);
        $allPools = $withinLevel || count($within) === count($candidates) ? [$within] : [$within, $candidates];

        // A hybrid split fully explains a *different* unmatched line too (its companion
        // stat, alone or with a pure tier of its own) - e.g. splitting "111% increased Evasion and
        // Energy Shield" can fully account for a same-pass "+61 to Stun Threshold"
        // line. That companion line is recorded in the context so its own turn doesn't
        // re-report it as still unmatched: its value already lives in $context->stats
        // via the hybrid, so re-adding it would be double-counted. A record stands for one
        // line: another of the same wording and value is a mod of its own.
        foreach ($unmatched as $line) {
            $template = ModLineText::template($line);
            $values = ModLineText::numbers($line);

            if (self::takeExplained($line, $context)) {
                continue;
            }

            $pools = array_filter($allPools, fn (array $pool): bool => $values !== [] && $this->exceedsPureCeiling($pool, $template, $values));
            $split = null;

            foreach ($pools as $pool) {
                $split ??= (count($values) === 1
                    ? $this->splitAggregate($template, $values[0], $aggregates, $pool, $candidates, $limits, $context)
                    : null)
                    ?? $this->splitPurePair($template, $values, $pool, $limits, $context);
            }

            if ($split === null) {
                $stillUnmatched[] = $line;
            }
        }

        // A split may explain a line that had its turn before it.
        return array_values(array_filter($stillUnmatched, static fn (string $line): bool => ! self::takeExplained($line, $context)));
    }

    /** Whether a split has explained the line, whose record this takes. */
    private static function takeExplained(string $line, MatchContext $context): bool
    {
        $values = ModLineText::numbers($line);
        $explained = count($values) === 1 ? array_search([ModLineText::template($line), $values[0]], $context->explained, true) : false;

        if ($explained === false) {
            return false;
        }

        unset($context->explained[$explained]);

        return true;
    }

    /**
     * The candidates that go on an item of the level; all of them where it is unknown.
     *
     * @param  list<AffixCandidate>  $candidates
     * @return list<AffixCandidate>
     */
    private static function withinLevel(array $candidates, ?int $itemLevel): array
    {
        return $itemLevel === null ? $candidates : array_values(array_filter(
            $candidates,
            static fn (array $candidate): bool => ($candidate['spawnLevel'] ?? 0) <= $itemLevel,
        ));
    }

    /**
     * Whether any of a line's values tops the corresponding roll of every pure affix of
     * its template - the mark of a summed (aggregate) render. A template with no pure
     * candidate at all also qualifies: its wording exists only inside hybrids (e.g.
     * "increased Light Radius"), so an unmatched line of it can only be a hybrid's part.
     *
     * @param  list<AffixCandidate>  $candidates
     * @param  list<int|float>  $values
     */
    private function exceedsPureCeiling(array $candidates, string $template, array $values): bool
    {
        $ceilings = [];
        $isRaised = false;
        $isSingle = false;

        foreach ($candidates as $candidate) {
            if ($candidate['statCount'] !== 1 || $candidate['template'] !== $template || count($candidate['rolls']) !== count($values)) {
                continue;
            }

            foreach ($candidate['rolls'] as $index => $roll) {
                $ceilings[$index] = max($ceilings[$index] ?? 0, ModMagnitudes::raised($roll['max'], $candidate['scale'] ?? 1.0, RollUnit::of($roll)));
            }

            $isRaised = $isRaised || ($candidate['scale'] ?? 1.0) !== 1.0;
            $isSingle = $isSingle || array_all($values, static fn (int|float $value, int $index): bool => self::rollOf($candidate, $index, $value) !== null);
        }

        // Raised values have gaps no single roll shows as.
        if ($ceilings === [] || ($isRaised && ! $isSingle)) {
            return true;
        }

        return array_any($values, static fn (int|float $value, int $index): bool => $value > ($ceilings[$index] ?? 0));
    }

    /**
     * The roll of an affix that shows as the value, null where it has none.
     *
     * @param  AffixCandidate  $candidate
     */
    private static function rollOf(array $candidate, int $index, int|float $value): int|float|null
    {
        $range = $candidate['rolls'][$index];
        $roll = ModMagnitudes::roll($value, $candidate['scale'] ?? 1.0, RollUnit::of($range), $range);

        return $roll !== null && $roll >= $range['min'] && $roll <= $range['max'] ? $roll : null;
    }

    /**
     * Try to explain a summed line as TWO pure affixes of the same wording from
     * different mutual-exclusion families - the render the game shows when a natural
     * tier and a craft-only (desecrated/genesis) tier of one stat share an item. Each
     * of the line's values must split as `first + second` with both parts inside the
     * pair's respective rolls; the split takes the first pair whose per-roll intervals
     * intersect, favouring the highest first-tier part. On success it mutates
     * {@see $context} (both mods added, counts and families updated) and returns true;
     * otherwise returns null and changes nothing.
     *
     * @param  list<int|float>  $values
     * @param  list<AffixCandidate>  $candidates
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes the item takes
     */
    private function splitPurePair(string $template, array $values, array $candidates, array $limits, MatchContext $context): ?bool
    {
        $pures = array_values(array_filter(
            $candidates,
            static fn (array $candidate): bool => $candidate['statCount'] === 1
                && $candidate['template'] === $template
                && count($candidate['rolls']) === count($values),
        ));

        foreach ($pures as $first) {
            foreach ($pures as $second) {
                if ($first['id'] === $second['id']
                    || array_intersect($first['families'], $second['families']) !== []) {
                    continue;
                }

                $firstValues = [];
                $secondValues = [];

                foreach ($values as $index => $total) {
                    $parts = self::parts($total, $first['rolls'][$index], $second['rolls'][$index], $first['scale'] ?? 1.0, $second['scale'] ?? 1.0);

                    if ($parts === null) {
                        continue 2;
                    }

                    [$firstValues[], $secondValues[]] = $parts;
                }

                if ($this->applyPurePair($first, $firstValues, $second, $secondValues, $limits, $context)) {
                    return true;
                }
            }
        }

        return null;
    }

    /** A difference without the noise of floats. */
    private static function less(int|float $total, int|float $part): int|float
    {
        return is_int($total) && is_int($part) ? $total - $part : ModLineText::asWhole(round($total - $part, 4));
    }

    /**
     * The rolls of two affixes that show as the total together, the first as high as it can
     * be; null when the pair can't sum to it. The game raises each before it adds them.
     *
     * @param  array{min: int|float, max: int|float, ...}  $first
     * @param  array{min: int|float, max: int|float, ...}  $second
     * @return array{int|float, int|float}|null
     */
    private static function parts(int|float $total, array $first, array $second, float $firstScale, float $secondScale): ?array
    {
        if ($firstScale === 1.0 && $secondScale === 1.0) {
            $low = max($first['min'], $total - $second['max']);
            $high = min($first['max'], $total - $second['min']);

            return $low > $high ? null : [$high, $total - $high];
        }

        [$firstUnit, $secondUnit] = [RollUnit::of($first), RollUnit::of($second)];
        $steps = (int) round(($first['max'] - $first['min']) / $firstUnit->step());

        for ($step = 0; $step <= $steps; $step++) {
            $roll = self::less($first['max'], $step * $firstUnit->step());
            $rest = ModMagnitudes::roll(self::less($total, ModMagnitudes::raised($roll, $firstScale, $firstUnit)), $secondScale, $secondUnit, $second);

            if ($rest !== null && $rest >= $second['min'] && $rest <= $second['max']) {
                return [$roll, $rest];
            }
        }

        return null;
    }

    /**
     * Commit a pure-pair decomposition when the per-type caps and one-mod-per-family
     * rule still hold with both mods added. Returns whether it was applied.
     *
     * @param  array{id: string, type: string, families: list<string>, statTemplates: list<string>}  $first
     * @param  list<int|float>  $firstValues
     * @param  array{id: string, type: string, families: list<string>, statTemplates: list<string>}  $second
     * @param  list<int|float>  $secondValues
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes the item takes
     */
    private function applyPurePair(array $first, array $firstValues, array $second, array $secondValues, array $limits, MatchContext $context): bool
    {
        $counts = $context->counts;
        $counts[$first['type']] = ($counts[$first['type']] ?? 0) + 1;
        $counts[$second['type']] = ($counts[$second['type']] ?? 0) + 1;

        if (! MatchContext::fits($counts, $limits)) {
            return false;
        }

        $families = [...$context->families, ...$first['families'], ...$second['families']];

        if (count($families) !== count(array_unique($families))) {
            return false;
        }

        $context->counts = $counts;
        $context->families = $families;
        // No single literal line explains either half of a summed pair on its own, so
        // the text is best-effort rendered from the affix's own template.
        $context->stats[] = ['modId' => $first['id'], 'values' => $firstValues, 'text' => ModLineText::render($first['statTemplates'], $firstValues)];
        $context->stats[] = ['modId' => $second['id'], 'values' => $secondValues, 'text' => ModLineText::render($second['statTemplates'], $secondValues)];

        return true;
    }

    /**
     * Parse the item's single-value lines into a template => values map (the game's
     * per-stat aggregate lines, a crafted mod's apart), so a hybrid's companion stat can be looked up by wording.
     *
     * @param  list<string>  $lines
     * @return array<string, list<int|float>>
     */
    private function aggregateValues(array $lines): array
    {
        $aggregates = [];

        foreach ($lines as $line) {
            $values = ModLineText::numbers($line);

            if (count($values) === 1) {
                $aggregates[ModLineText::template($line)][] = $values[0];
            }
        }

        return $aggregates;
    }

    /**
     * Try to explain a summed line (template @ total) as pure + one two-stat hybrid whose
     * companion stat is another summed line. On success it mutates {@see $context} -
     * dropping the companion's original single match, adding the pure affix, the hybrid and
     * the companion's pure affix - and returns true; otherwise returns null and changes
     * nothing. Respects the per-type cap and one-mod-per-family rule.
     *
     * @param  array<string, list<int|float>>  $aggregates
     * @param  list<AffixCandidate>  $pool  the affixes the parts are picked among
     * @param  list<AffixCandidate>  $candidates  every affix of the base, which the mods matched so far are of
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes the item takes
     */
    private function splitAggregate(string $template, int|float $total, array $aggregates, array $pool, array $candidates, array $limits, MatchContext $context): ?bool
    {
        foreach ($pool as $hybrid) {
            if ($hybrid['statCount'] !== 2 || ! in_array($template, $hybrid['statTemplates'], true)) {
                continue;
            }

            $primaryIndex = array_search($template, $hybrid['statTemplates'], true);

            if ($primaryIndex === false) {
                continue;
            }

            $companionIndex = 1 - $primaryIndex;
            $companionTemplate = $hybrid['statTemplates'][$companionIndex];

            if (! array_key_exists($companionTemplate, $aggregates)) {
                continue;
            }

            $primaryRoll = $hybrid['rolls'][$primaryIndex];
            $companionRoll = $hybrid['rolls'][$companionIndex];
            $scale = $hybrid['scale'] ?? 1.0;
            // Where several lines have the companion's wording, one of them is the hybrid's
            // part alone: a pure under it would clash with the other line's own.
            $lines = $aggregates[$companionTemplate];

            foreach ($lines as $companionTotal) {
                // Pick the hybrid's own rolls so both summed lines split into real pure
                // tiers. Either side of the line may also be the hybrid's part alone: a
                // hybrid-only wording (light radius) has no pure primary to add.
                for ($primary = $primaryRoll['min']; $primary <= $primaryRoll['max']; $primary++) {
                    $primaryShown = ModMagnitudes::raised($primary, $scale, RollUnit::of($primaryRoll));
                    $purePrimary = $primaryShown === $total ? null : $this->pureTier($pool, $template, $total - $primaryShown);

                    if ($primaryShown !== $total && $purePrimary === null) {
                        continue;
                    }

                    for ($companion = $companionRoll['min']; $companion <= $companionRoll['max']; $companion++) {
                        // The companion line may be the hybrid's part alone (no pure
                        // companion mod at all) or the hybrid's part plus its own pure.
                        $companionShown = ModMagnitudes::raised($companion, $scale, RollUnit::of($companionRoll));
                        $pureCompanion = $companionShown === $companionTotal || count($lines) > 1
                            ? null
                            : $this->pureTier($pool, $companionTemplate, $companionTotal - $companionShown);

                        if ($companionShown !== $companionTotal && $pureCompanion === null) {
                            continue;
                        }

                        $hybridValues = $this->orderedValues($hybrid, $primaryIndex, $primary, $companion);
                        $additions = [
                            ['modId' => $hybrid['id'], 'values' => $hybridValues, 'type' => $hybrid['type'], 'families' => $hybrid['families'], 'text' => ModLineText::render($hybrid['statTemplates'], $hybridValues)],
                        ];

                        if ($purePrimary !== null) {
                            $primaryValues = [$purePrimary['roll']];
                            $additions[] = ['modId' => $purePrimary['id'], 'values' => $primaryValues, 'type' => $hybrid['type'], 'families' => $this->familiesOf($candidates, $purePrimary['id']), 'text' => ModLineText::render($this->statTemplatesOf($candidates, $purePrimary['id']), $primaryValues)];
                        }

                        if ($pureCompanion !== null) {
                            $companionValues = [$pureCompanion['roll']];
                            $additions[] = ['modId' => $pureCompanion['id'], 'values' => $companionValues, 'type' => $hybrid['type'], 'families' => $this->familiesOf($candidates, $pureCompanion['id']), 'text' => ModLineText::render($this->statTemplatesOf($candidates, $pureCompanion['id']), $companionValues)];
                        }

                        if ($this->applySplit($companionTemplate, $companionTotal, $additions, $limits, $candidates, $context)) {
                            return true;
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * A hybrid's rolled values in its own stat order, from the chosen primary/companion.
     *
     * @param  array{statCount: int}  $hybrid
     * @return list<int|float>
     */
    private function orderedValues(array $hybrid, int $primaryIndex, int|float $primary, int|float $companion): array
    {
        return $primaryIndex === 0 ? [$primary, $companion] : [$companion, $primary];
    }

    /**
     * Commit a decomposition: drop the companion template's original single match, add the
     * pure + hybrid + companion-pure mods, and update counts/families - but only if the
     * result still fits the per-type cap and every family stays unique. A companion line that
     * had no match yet is recorded as explained. Returns whether it was applied.
     *
     * @param  list<array{modId: string, values: list<int|float>, type: string, families: list<string>, text: string}>  $additions
     * @param  list<AffixCandidate>  $candidates
     * @param  array{prefix: int, suffix: int, total?: int}  $limits  the most prefixes and suffixes the item takes
     */
    private function applySplit(string $companionTemplate, int|float $companionTotal, array $additions, array $limits, array $candidates, MatchContext $context): bool
    {
        // The companion line first matched as a single pure mod; that mod is now the
        // hybrid + a smaller pure, so drop it before re-counting.
        $keptStats = [];
        $counts = $context->counts;
        $families = [];

        foreach ($context->stats as $stat) {
            $placed = array_find($candidates, static fn (array $candidate): bool => $candidate['id'] === $stat['modId']);
            $shown = array_map(static fn (int|float $value, int $index): int|float => ModMagnitudes::raised($value, $placed['scale'] ?? 1.0, RollUnit::of($placed['rolls'][$index] ?? [])), $stat['values'], array_keys($stat['values']));

            if ($this->modTemplate($candidates, $stat['modId']) === $companionTemplate && $shown === [$companionTotal]) {
                $counts[$this->modType($candidates, $stat['modId'])]--;

                continue;
            }

            $keptStats[] = $stat;
            $families = [...$families, ...$this->familiesOf($candidates, $stat['modId'])];
        }

        foreach ($additions as $addition) {
            $counts[$addition['type']] = ($counts[$addition['type']] ?? 0) + 1;
            $families = [...$families, ...$addition['families']];
        }

        if (! MatchContext::fits($counts, $limits)) {
            return false;
        }

        if (count($families) !== count(array_unique($families))) {
            return false;
        }

        if (count($keptStats) === count($context->stats)) {
            $context->explained[] = [$companionTemplate, $companionTotal];
        }

        foreach ($additions as $addition) {
            $keptStats[] = ['modId' => $addition['modId'], 'values' => $addition['values'], 'text' => $addition['text']];
        }

        $context->stats = $keptStats;
        $context->counts = $counts;
        $context->families = $families;

        return true;
    }

    /**
     * The pure (one-stat) affix of a template a roll of which shows as a value, or null when
     * no tier fits (or the value is non-positive).
     *
     * @param  list<AffixCandidate>  $candidates
     * @return array{id: string, roll: int|float}|null
     */
    private function pureTier(array $candidates, string $template, int|float $value): ?array
    {
        if ($value <= 0) {
            return null;
        }

        foreach ($candidates as $candidate) {
            if ($candidate['statCount'] !== 1 || $candidate['template'] !== $template) {
                continue;
            }

            $roll = self::rollOf($candidate, 0, $value);

            if ($roll !== null) {
                return ['id' => $candidate['id'], 'roll' => $roll];
            }
        }

        return null;
    }

    /**
     * @param  list<AffixCandidate>  $candidates
     * @return list<string>
     */
    private function familiesOf(array $candidates, string $modId): array
    {
        foreach ($candidates as $candidate) {
            if ($candidate['id'] === $modId) {
                return $candidate['families'];
            }
        }

        return [];
    }

    /**
     * @param  list<AffixCandidate>  $candidates
     * @return list<string>
     */
    private function statTemplatesOf(array $candidates, string $modId): array
    {
        foreach ($candidates as $candidate) {
            if ($candidate['id'] === $modId) {
                return $candidate['statTemplates'];
            }
        }

        return [];
    }

    /**
     * @param  list<AffixCandidate>  $candidates
     */
    private function modTemplate(array $candidates, string $modId): ?string
    {
        foreach ($candidates as $candidate) {
            if ($candidate['id'] === $modId) {
                return $candidate['template'];
            }
        }

        return null;
    }

    /**
     * @param  list<AffixCandidate>  $candidates
     */
    private function modType(array $candidates, string $modId): string
    {
        foreach ($candidates as $candidate) {
            if ($candidate['id'] === $modId) {
                return $candidate['type'];
            }
        }

        return 'prefix';
    }
}
