<?php

declare(strict_types=1);

namespace App\Pob\Uniques;

/**
 * Reads one Path of Building `src/Export/Uniques/*.lua` file (a `return { [[ ... ]] }` table
 * of long-bracket strings, one per unique) into poe2-toolkit unique definitions
 * (item-core's `UniqueDefinition`). The blocks list each unique's mods by GGPK mod id, the
 * way PoB's `Export/Scripts/uModsToText.lua` reads them:
 *
 *   Name
 *   Base type
 *   spec lines        `Name: value` (Variant, Version, Has Alt Variant, Sockets, League, ...);
 *                     a jewel's `Radius` stays on the definition, beside the toolkit's fields
 *   Base Type Id      which of several bases of the name it is on (`baseId`)
 *   Base Implicits    `false` leaves the base's implicits off the unique
 *   Implicits: N      the next N lines are its own implicits
 *   mod line          a mod id with `{version:}`, `{variant:}`, `{group:}` tags and one
 *                     `[min,max]` per stat where its range is not the mod's own; any other
 *                     line is text no mod has
 *
 * Only the current version is kept (the last `Version:`, or every line without versions);
 * the variants become choices ({@see PobItemVariants} for PoB's rules): each variant group
 * a choice of its variants, else one choice of the variants with an alt choice per alt
 * variant slot. A line PoB applies when any of several choices picks its variant is listed
 * once per such choice.
 */
final class PobUniqueDefinitionParser
{
    /** Whole lines that flag the item, never a mod of it. */
    private const array FLAG_LINES = ['Corrupted', 'Mirrored', 'Historic', 'Sanctified', 'Twice Corrupted'];

    /**
     * The spec names of a block (`Name: value` lines that describe the unique, never a mod
     * of it), as PoB's export reads them; `Has Alt Variant...` and `Selected ...` too.
     */
    private const array SPEC_NAMES = [
        'Variant', 'Version', 'Sockets', 'League', 'Source', 'LevelReq', 'Requires Level',
        'Base Implicits', 'Implicits', 'Allow Duplicate Variants', 'Base Type Id',
        'Limited to', 'Radius', 'Crafted', 'Unreleased',
    ];

    /** @var array<int, string> alt variant slot => its spec suffix */
    private const array ALT_SLOTS = [1 => '', 2 => ' Two', 3 => ' Three', 4 => ' Four', 5 => ' Five'];

    /**
     * Every unique of the file, in its order. A name on more than one base (Grand Spectrum)
     * is one definition, its bases a choice.
     *
     * @return list<array<string, mixed>>
     */
    public function parse(string $lua): array
    {
        if (preg_match_all('/\[\[(.*?)\]\]/s', $lua, $matches) === false) {
            return [];
        }

        $byName = [];

        foreach ($matches[1] as $block) {
            $unique = $this->parseBlock($block);

            if ($unique !== null) {
                $byName[$unique['unique']][] = $unique;
            }
        }

        return array_values(array_map(self::merge(...), $byName));
    }

    /**
     * One block's definition, with `baseImplicits` beside the toolkit's fields: whether its
     * base's implicits are its own too (PoB's default).
     *
     * @return array<string, mixed>|null
     */
    private function parseBlock(string $block): ?array
    {
        $lines = array_values(array_filter(
            array_map(trim(...), preg_split('/\r?\n/', trim($block)) ?: []),
            static fn (string $line): bool => $line !== '',
        ));

        if (count($lines) < 2) {
            return null;
        }

        $name = array_shift($lines);
        $bases = [];
        $variants = [];
        $versions = [];
        $altSlots = [];
        $sockets = '';
        $radius = null;
        $baseId = null;
        $baseImplicits = true;
        $implicitsLeft = 0;
        $modLines = [];
        $afterBase = false;

        foreach ($lines as $line) {
            if ($implicitsLeft === 0 && ! str_starts_with($line, '{') && preg_match('/^([A-Za-z ]+): (.+)$/', $line, $spec) === 1 && self::isSpec($spec[1])) {
                [, $key, $value] = $spec;
                $value = trim($value);

                match (true) {
                    $key === 'Variant' => $variants[] = $value,
                    $key === 'Version' => $versions[] = $value,
                    $key === 'Sockets' => $sockets = $value,
                    $key === 'Radius' => $radius = $value,
                    $key === 'Base Type Id' => $baseId = $value,
                    $key === 'Base Implicits' => $baseImplicits = $value !== 'false',
                    $key === 'Implicits' => $implicitsLeft = (int) $value,
                    default => self::readAltSlot($key, $value, $altSlots),
                };
                $afterBase = false;

                continue;
            }

            if (in_array($line, self::FLAG_LINES, true)) {
                continue;
            }

            $tagged = TaggedLine::parse($line);

            // The base: the first line that is no spec, and right after it any other base a
            // version or a variant puts the unique on ("{version:1}Rawhide Belt").
            if ($bases === [] || ($afterBase && $tagged->text !== $line && preg_match('/[\s\']/', $tagged->text) === 1)) {
                $bases[] = $tagged;
                $afterBase = true;

                continue;
            }

            $afterBase = false;

            $modLines[] = ['line' => $tagged, 'implicit' => $implicitsLeft > 0];
            $implicitsLeft = max(0, $implicitsLeft - 1);
        }

        $currentVersion = $versions === [] ? null : count($versions);
        $oldVariants = array_keys(array_filter($variants, self::isOldVersion(...)));
        $oldVariants = array_map(static fn (int $index): int => $index + 1, $oldVariants);
        $modLines = self::currentLines($modLines, $currentVersion, $oldVariants);
        $currentBases = self::currentLines(array_map(static fn (TaggedLine $base): array => ['line' => $base, 'implicit' => false], $bases), $currentVersion, $oldVariants);
        $base = ($currentBases[0] ?? null)['line']->text ?? null;

        if ($base === null) {
            return null;
        }

        [$choices, $whens] = self::choices($variants, $oldVariants, $altSlots, $currentVersion !== null, array_column($modLines, 'line'));
        [$choices, $whens] = self::withoutSingleOptions($choices, $whens);
        $implicits = [];
        $explicits = [];

        foreach ($modLines as ['line' => $line, 'implicit' => $implicit]) {
            foreach ($whens($line) as $when) {
                $entry = self::modLine($line->text);

                if ($entry === null) {
                    continue;
                }

                if ($when !== []) {
                    $entry['when'] = $when;
                }

                $implicit ? $implicits[] = $entry : $explicits[] = $entry;
            }
        }

        $socketKinds = array_count_values(preg_split('/\s+/', $sockets, flags: PREG_SPLIT_NO_EMPTY) ?: []);

        return array_filter([
            'unique' => $name,
            'base' => $base,
            'baseId' => $baseId,
            'baseImplicits' => $baseImplicits,
            'sockets' => $socketKinds['S'] ?? null,
            'jewelSockets' => $socketKinds['J'] ?? null,
            'radius' => $radius,
            'implicits' => $implicits,
            'explicits' => $explicits,
            'choices' => $choices,
        ], static fn (mixed $value): bool => $value !== null && $value !== []) + ['explicits' => []];
    }

    /** Whether a `Name: value` line's name is a spec of the block, not a mod line ("Grants Skill: ..."). */
    private static function isSpec(string $name): bool
    {
        return in_array($name, self::SPEC_NAMES, true) || str_starts_with($name, 'Has Alt Variant') || str_starts_with($name, 'Selected ');
    }

    /**
     * Whether a variant stands for an old version of the unique ("Pre 0.4.0", "Life (Pre
     * 0.4.0)", "0.2.0"), as PoB names them where a unique predates its `Version:` lists.
     */
    private static function isOldVersion(string $label): bool
    {
        return preg_match('/\bPre \d|^\d+\.\d+(\.\d+)*$/i', trim($label)) === 1;
    }

    /**
     * The lines of the current version: a line of another version is gone, and so is one
     * only an old version's variant brings; the old variants are taken off the rest.
     *
     * @param  list<array{line: TaggedLine, implicit: bool}>  $modLines
     * @param  list<int>  $oldVariants
     * @return list<array{line: TaggedLine, implicit: bool}>
     */
    private static function currentLines(array $modLines, ?int $currentVersion, array $oldVariants): array
    {
        $current = [];

        foreach ($modLines as $mod) {
            $line = $mod['line'];

            if ($line->versions !== null && ! in_array($currentVersion, $line->versions, true)) {
                continue;
            }

            if ($line->variants !== null && $oldVariants !== []) {
                $variants = array_values(array_diff($line->variants, $oldVariants));

                if ($variants === []) {
                    continue;
                }

                $line = new TaggedLine($line->text, $variants, $line->versions, $line->groups);
            }

            $current[] = ['line' => $line, 'implicit' => $mod['implicit']];
        }

        return $current;
    }

    /**
     * The choices without those of a single option, which pick nothing: their lines come
     * always.
     *
     * @param  list<array{id: string, label: string, options: list<array{id: string, label: string}>}>  $choices
     * @param  \Closure(TaggedLine): list<array<string, list<string>>>  $whens
     * @return array{0: list<array{id: string, label: string, options: list<array{id: string, label: string}>}>, 1: \Closure(TaggedLine): list<array<string, list<string>>>}
     */
    private static function withoutSingleOptions(array $choices, \Closure $whens): array
    {
        $single = [];

        foreach ($choices as $choice) {
            if (count($choice['options']) === 1) {
                $single[$choice['id']] = $choice['options'][0]['id'];
            }
        }

        if ($single === []) {
            return [$choices, $whens];
        }

        $kept = array_values(array_filter($choices, static fn (array $choice): bool => ! isset($single[$choice['id']])));

        return [$kept, static function (TaggedLine $line) use ($whens, $single): array {
            $result = [];

            foreach ($whens($line) as $when) {
                foreach ($single as $choice => $option) {
                    if (isset($when[$choice])) {
                        if (! in_array($option, $when[$choice], true)) {
                            continue 2;
                        }

                        unset($when[$choice]);
                    }
                }

                if (! in_array($when, $result, true)) {
                    $result[] = $when;
                }
            }

            return $result;
        }];
    }

    /**
     * The choices of a unique's variants, and the `when` of each line under them (none for
     * a line that always applies, several for a line any of several choices brings).
     *
     * @param  list<string>  $variants
     * @param  list<int>  $oldVariants  variants that stand for an old version
     * @param  list<int>  $altSlots
     * @param  list<TaggedLine>  $lines  the current version's
     * @return array{0: list<array{id: string, label: string, options: list<array{id: string, label: string}>}>, 1: \Closure(TaggedLine): list<array<string, list<string>>>}
     */
    private static function choices(array $variants, array $oldVariants, array $altSlots, bool $versioned, array $lines): array
    {
        $option = static fn (int $variant): array => ['id' => (string) $variant, 'label' => $variants[$variant - 1] ?? (string) $variant];
        $groupVariants = [];

        foreach ($lines as $line) {
            foreach ($line->groups ?? [] as $group) {
                foreach ($line->variants ?? [] as $variant) {
                    $groupVariants[$group][$variant] = true;
                }
            }
        }

        if ($groupVariants !== []) {
            ksort($groupVariants);
            $choices = [];
            $index = 0;

            foreach ($groupVariants as $group => $byVariant) {
                $ids = array_keys($byVariant);
                sort($ids);
                $choices[] = ['id' => 'group'.$group, 'label' => $index++ === 0 ? 'Variant' : 'Variant '.$index, 'options' => array_map($option, $ids)];
            }

            // PoB's grouped rule: a grouped line comes with any of its groups picking one
            // of its variants; a variant line outside the groups never comes.
            return [$choices, static function (TaggedLine $line): array {
                if ($line->groups === null) {
                    return $line->variants === null ? [[]] : [];
                }

                return array_map(
                    static fn (int $group): array => ['group'.$group => array_map(strval(...), $line->variants ?? [])],
                    $line->groups,
                );
            }];
        }

        $used = [];

        foreach ($lines as $line) {
            foreach ($line->variants ?? [] as $variant) {
                $used[$variant] = true;
            }
        }

        $ids = $versioned ? array_keys($used) : range(1, count($variants));
        $ids = array_values(array_filter($ids, static fn (int $id): bool => $id >= 1 && $id <= count($variants) && ! in_array($id, $oldVariants, true)));
        sort($ids);

        if ($ids === []) {
            return [[], static fn (TaggedLine $line): array => $line->variants === null ? [[]] : []];
        }

        $choiceIds = ['variant'];
        $choices = [['id' => 'variant', 'label' => 'Variant', 'options' => array_map($option, $ids)]];

        // PoB reads alt variants of an unversioned unique only, but its data gives them to
        // versioned ones too (Mageblood's four legacies): every alt slot the data has counts.
        foreach ($altSlots as $slot) {
            $choiceIds[] = 'alt'.$slot;
            $choices[] = ['id' => 'alt'.$slot, 'label' => 'Alt variant'.($slot > 1 ? ' '.$slot : ''), 'options' => array_map($option, $ids)];
        }

        return [$choices, static function (TaggedLine $line) use ($choiceIds): array {
            if ($line->variants === null) {
                return [[]];
            }

            return array_map(
                static fn (string $choice): array => [$choice => array_map(strval(...), $line->variants ?? [])],
                $choiceIds,
            );
        }];
    }

    /**
     * A line's mod id with its `[min,max]` ranges, or its text when it names no mod.
     *
     * @return array{id: string, rolls?: list<array{0: int|float, 1: int|float}>}|array{text: string}|null
     */
    private static function modLine(string $text): ?array
    {
        if ($text === '') {
            return null;
        }

        if (preg_match('/^([A-Za-z0-9_]+)((?:\[-?[\d.]+,-?[\d.]+\])*)$/', $text, $match) !== 1) {
            return ['text' => $text];
        }

        if ($match[2] === '') {
            return ['id' => $match[1]];
        }

        preg_match_all('/\[(-?[\d.]+),(-?[\d.]+)\]/', $match[2], $ranges, PREG_SET_ORDER);

        return [
            'id' => $match[1],
            'rolls' => array_map(static fn (array $range): array => [self::number($range[1]), self::number($range[2])], $ranges),
        ];
    }

    private static function number(string $value): int|float
    {
        return str_contains($value, '.') ? (float) $value : (int) $value;
    }

    /**
     * @param  list<int>  $altSlots
     */
    private static function readAltSlot(string $key, string $value, array &$altSlots): null
    {
        foreach (self::ALT_SLOTS as $slot => $suffix) {
            if ($key === 'Has Alt Variant'.$suffix && $value === 'true') {
                $altSlots[] = $slot;
            }
        }

        return null;
    }

    /**
     * The definitions of one name: one, or one whose bases are a choice, each base's lines
     * coming with it.
     *
     * @param  non-empty-list<array<string, mixed>>  $definitions
     * @return array<string, mixed>
     */
    private static function merge(array $definitions): array
    {
        $bases = array_values(array_unique(array_column($definitions, 'base')));

        if (count($bases) === 1) {
            return $definitions[0];
        }

        $merged = ['unique' => $definitions[0]['unique'], 'base' => $bases[0], 'baseImplicits' => $definitions[0]['baseImplicits'], 'implicits' => [], 'explicits' => []];
        $choices = [['id' => 'base', 'label' => 'Base', 'options' => array_map(static fn (string $base): array => ['id' => $base, 'label' => $base, 'base' => $base], $bases)]];
        $seen = [];

        foreach ($definitions as $definition) {
            if (isset($seen[$definition['base']])) {
                continue;
            }

            $seen[$definition['base']] = true;
            $withBase = static fn (array $line): array => ['when' => ['base' => [$definition['base']], ...$line['when'] ?? []]] + $line;

            foreach (['implicits', 'explicits'] as $kind) {
                array_push($merged[$kind], ...array_map($withBase, $definition[$kind] ?? []));
            }

            // A choice several bases share takes the options of each.
            foreach ($definition['choices'] ?? [] as $choice) {
                $at = array_search($choice['id'], array_column($choices, 'id'), true);

                if ($at === false) {
                    $choices[] = $choice;

                    continue;
                }

                foreach ($choice['options'] as $option) {
                    if (! in_array($option['id'], array_column($choices[$at]['options'], 'id'), true)) {
                        $choices[$at]['options'][] = $option;
                    }
                }
            }
        }

        return array_filter($merged + ['choices' => $choices], static fn (mixed $value): bool => $value !== []) + ['explicits' => []];
    }
}
