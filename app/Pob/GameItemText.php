<?php

declare(strict_types=1);

namespace App\Pob;

use App\Pob\Data\EquippedItem;
use App\Support\Planner\ModMarks;
use InvalidArgumentException;

/**
 * An item as the game copies it (Ctrl+C on an item; Ctrl+Alt+C for its advanced form), read
 * the way Path of Building reads it (`Classes/Item.lua` ParseRaw): sections between
 * `--------` lines, the first its class, rarity and names, then its properties,
 * requirements, sockets and item level, then its mods.
 *
 * A mod line carries where it comes from after it: `(implicit)`, `(rune)` (a socketed
 * augment's, never the item's own), `(enchant)`, `(desecrated)`, `(fractured)`,
 * `(crafted)`. The first section of other mods after the item level is the item's
 * explicits; a later one is its flavour or its description. The advanced form says it ahead
 * of each mod instead (`{ Implicit Modifier ... }`, `{ Prefix Modifier "Hale" (Tier: 1) ... }`,
 * `{ Corruption Enhancement ... }`), with the mod's range after each value (`31(25-34)`) and
 * what a keyword means in brackets under it, both left out here. The game names no rune it holds: only how many
 * sockets it has (`Sockets: S S`) and what its runes add ({@see runeLines}).
 */
final readonly class GameItemText
{
    private const string SEPARATOR = '--------';

    /** Whole lines that flag the item, never a mod of it. */
    private const array FLAG_LINES = ['Corrupted', 'Sanctified', 'Mirrored', 'Unidentified', 'Twice Corrupted'];

    /** Lines among the mods that say something of the item and are no mod: a trade note, a jewel's limits. */
    private const array META_PREFIXES = ['Note:', 'Limited to:', 'Radius:', 'Requires:'];

    /** Where the item's own mods come from by the advanced form's header. */
    private const string EXPLICIT = 'explicit';

    public function __construct(private IconResolver $icons) {}

    /**
     * @throws InvalidArgumentException for text that is no item the game copied.
     */
    public function parse(string $text): EquippedItem
    {
        $sections = [[]];

        foreach (preg_split('/\r\n|\r|\n/', trim($text)) ?: [] as $line) {
            $line = trim($line);

            if ($line === self::SEPARATOR) {
                $sections[] = [];
            } elseif ($line !== '') {
                $sections[array_key_last($sections)][] = $line;
            }
        }

        $header = array_shift($sections);
        $header = array_values(array_filter($header, static fn (string $line): bool => ! str_starts_with($line, 'Item Class:')));
        $rarity = str_starts_with($header[0] ?? '', 'Rarity:') ? strtoupper(trim(substr($header[0], 7))) : '';

        if (! in_array($rarity, ['NORMAL', 'MAGIC', 'RARE', 'UNIQUE'], true) || ! isset($header[1])) {
            throw new InvalidArgumentException('This is not an item copied from the game.');
        }

        $name = $header[1];
        $baseType = new ItemBaseNames($this->icons)->baseType($rarity, $name, $header[2] ?? '');
        $lines = array_merge([], ...$sections);
        $implicits = [];
        $enchants = [];
        $explicits = null;
        $marks = [];
        $lineTags = null;
        $vaalLines = [];
        $afterItemLevel = false;

        foreach ($sections as $section) {
            if (self::meta($section, 'Item Level:') !== null) {
                $afterItemLevel = true;

                continue;
            }

            if (! $afterItemLevel) {
                continue;
            }

            $own = [];
            $headed = null;
            $headerTags = null;
            $headerMarks = [];
            $isVaal = false;

            foreach (self::withoutReminders($section) as $line) {
                if (str_starts_with($line, '{')) {
                    $headed = self::headerSource($line);
                    $headerTags = self::headerTags($line);
                    $isVaal = str_contains($line, 'Vaal Unique Modifier');
                    $headerMarks = array_values(array_filter(ModMarks::KINDS, static fn (string $kind): bool => str_contains($line, ucfirst($kind).' ')));
                }

                $mod = self::modLine($line);

                if ($mod === null) {
                    continue;
                }

                [$text, $source] = $mod;
                $source ??= $headed;

                if ($headerTags !== null) {
                    $lineTags[$text] = $headerTags;
                }

                if ($isVaal) {
                    $vaalLines[$text] = self::rangedLine($line);
                }

                if ($source === 'implicit') {
                    $implicits[] = $text;
                } elseif ($source === 'enchant') {
                    $enchants[] = $text;
                } elseif ($source === null || $source === self::EXPLICIT || in_array($source, ModMarks::KINDS, true)) {
                    $own[] = $text;
                    $marks[$text][] = array_values(array_intersect(ModMarks::KINDS, [$source, ...$headerMarks]));
                }
            }

            if ($own !== [] && $explicits === null) {
                $explicits = $own;
            }
        }

        $sockets = self::meta($lines, 'Sockets:');
        // A Catalyst's quality names what it raises: "Quality (Mana Modifiers): +20%".
        $quality = preg_match('/^(Quality(?: \(.+\))?):(.*)$/m', implode("\n", $lines), $match) === 1 ? $match : null;

        // The advanced form gives the rolls: a header over each modifier, or a range after its value.
        $showsRaised = ! array_any($lines, static fn (string $line): bool => str_starts_with($line, '{ ') || preg_match('/\d\(-?[\d.]+--?[\d.]+\)/', $line) === 1);

        $requirements = BaseRequirements::of(self::meta($lines, 'Requires:'));
        $base = $this->icons->baseShown($baseType, $implicits, requirements: $requirements, isUnique: $rarity === 'UNIQUE')['id'];

        return new EquippedItem(
            slot: '',
            rarity: $rarity,
            name: $name,
            baseType: $baseType,
            itemLevel: self::number(self::meta($lines, 'Item Level:')),
            implicitsCount: count($implicits),
            mods: [...$implicits, ...$explicits ?? []],
            twoHanded: $this->icons->isTwoHanded($base),
            itemClass: $this->icons->itemClass($base),
            quality: self::number($quality[2] ?? null),
            armour: self::number(self::meta($lines, 'Armour:')),
            evasion: self::number(self::meta($lines, 'Evasion Rating:')),
            energyShield: self::number(self::meta($lines, 'Energy Shield:')),
            block: self::number(self::meta($lines, 'Block chance:') ?? self::meta($lines, 'Chance to Block:')),
            corrupted: in_array('Corrupted', $lines, true) || in_array('Twice Corrupted', $lines, true),
            sanctified: in_array('Sanctified', $lines, true),
            socketCount: $sockets === null ? 0 : substr_count(strtoupper($sockets), 'S'),
            enchants: $enchants,
            mirrored: in_array('Mirrored', $lines, true),
            qualityKind: ($quality[1] ?? 'Quality') === 'Quality' ? null : $quality[1],
            marks: $marks,
            baseRequirements: $requirements,
            magnitudesApplied: $showsRaised,
            lineTags: $lineTags,
            vaalLines: $vaalLines,
            twiceCorrupted: in_array('Twice Corrupted', $lines, true),
        );
    }

    /**
     * The lines a copied item's socketed augments add (`(rune)`, the marker taken off):
     * the game names no augment, only what they add, summed.
     *
     * @return list<string>
     */
    public function runeLines(string $text): array
    {
        $lines = [];

        foreach (preg_split('/\r\n|\r|\n/', trim($text)) ?: [] as $line) {
            $mod = self::modLine(trim($line));

            if ($mod !== null && $mod[1] === 'rune') {
                $lines[] = $mod[0];
            }
        }

        return $lines;
    }

    /**
     * A mod line's text and where it comes from (null: the item's own), or null for a line
     * that is no mod (a flag, an advanced mod header, a note or a jewel's limits). Any other
     * `Name: value` line is a mod ("Grants Skill: ...") and goes to the matcher.
     *
     * @return array{0: string, 1: ?string}|null
     */
    private static function modLine(string $line): ?array
    {
        if (in_array($line, self::FLAG_LINES, true) || str_starts_with($line, '{') || array_any(self::META_PREFIXES, static fn (string $prefix): bool => str_starts_with($line, $prefix))) {
            return null;
        }

        $line = trim((string) preg_replace('/\s*—\s*Unscalable Value$/u', '', $line));
        $source = null;

        if (preg_match('/^(.*?)\s*\((implicit|rune|enchant|desecrated|fractured|crafted)\)$/', $line, $match) === 1) {
            [, $line, $source] = $match;
        }

        // The skill an item grants has a section of its own, above its implicits.
        if ($source === null && str_starts_with($line, 'Grants Skill:')) {
            $source = 'implicit';
        }

        // The advanced form's range after a value, or its one base value: "31(25-34)" is 31.
        $line = (string) preg_replace('/(\d+(?:\.\d+)?)\(-?\d+(?:\.\d+)?(?:--?\d+(?:\.\d+)?)?\)/', '$1', $line);

        return $line === '' ? null : [$line, $source];
    }

    /** A line of the advanced form with its ranges alone: "+92(66-100)" is "+(66-100)". */
    private static function rangedLine(string $line): string
    {
        return (string) preg_replace('/\d+(?:\.\d+)?(?=\(-?\d+(?:\.\d+)?--?\d+(?:\.\d+)?\))/', '', $line);
    }

    /**
     * Where the mods under an advanced form's header come from.
     */
    private static function headerSource(string $line): string
    {
        return match (true) {
            str_contains($line, 'Implicit Modifier') => 'implicit',
            str_contains($line, 'Enhancement') => 'enchant',
            // A prefix, a suffix or a unique's own, crafted, fractured or desecrated ones too.
            default => self::EXPLICIT,
        };
    }

    /**
     * The tags an advanced form's header gives its modifier, worded as Path of Building does
     * ("Energy Shield" is energy_shield), and whether that is a prefix or a suffix.
     *
     * @return array{tags: list<string>, type: 'prefix'|'suffix'|null}
     */
    private static function headerTags(string $line): array
    {
        $tags = preg_match('/ — ([^—%}]+?)\s+(?:—|})/u', $line, $match) === 1 ? array_map(static fn (string $tag): string => str_replace(' ', '_', strtolower($tag)), explode(', ', $match[1])) : [];
        $type = preg_match('/(Prefix|Suffix) Modifier/', $line, $match) === 1 ? strtolower($match[1]) : null;

        return ['tags' => $tags, 'type' => $type];
    }

    /**
     * A section without what the advanced form explains under a mod, one or more whole lines
     * in brackets: "(Attributes are Strength, Dexterity, and Intelligence)".
     *
     * @param  list<string>  $section
     * @return list<string>
     */
    private static function withoutReminders(array $section): array
    {
        $lines = [];
        $inReminder = false;

        foreach ($section as $line) {
            $inReminder = $inReminder || str_starts_with($line, '(');

            if (! $inReminder) {
                $lines[] = $line;
            }

            $inReminder = $inReminder && ! str_ends_with($line, ')');
        }

        return $lines;
    }

    /**
     * The value after a meta line's name, or null where no line has it.
     *
     * @param  list<string>  $lines
     */
    private static function meta(array $lines, string $prefix): ?string
    {
        foreach ($lines as $line) {
            if (str_starts_with($line, $prefix)) {
                return trim(substr($line, strlen($prefix)));
            }
        }

        return null;
    }

    private static function number(?string $value): ?int
    {
        return $value !== null && preg_match('/-?\d+/', $value, $match) === 1 ? (int) $match[0] : null;
    }
}
