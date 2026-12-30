<?php

declare(strict_types=1);

namespace App\Support\Planner\PobExport;

use App\Pob\GameData\UniqueModCatalog;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\PobName;
use App\Pob\Uniques\UniqueModLine;
use App\Support\Planner\ItemLines;
use App\Support\Planner\Matching\ModMagnitudes;
use App\Support\Planner\ModMarks;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\ShownItemLines;
use Illuminate\Support\Str;

/**
 * A planned item as the text Path of Building saves it as, line for line in the order its
 * `ItemClass:BuildRaw` (Classes/Item.lua) writes them. What PoB works out itself on loading,
 * the runes' own lines and the requirements among it, is left out.
 */
final readonly class PobItemText
{
    /** PoB takes the line after a rare's name for its base, so one without a name needs one. */
    /** Most prefixes, and most suffixes, Path of Building crafts a rare item with, and a jewel. */
    private const int ITEM_AFFIXES = 3;

    private const int JEWEL_AFFIXES = 2;

    private const string UNNAMED = 'New Item';

    /** Classes whose plain quality PoB does not write where there is none. */
    private const array WITHOUT_QUALITY = ['Ring', 'Amulet', 'Belt', 'Jewel'];

    /** Where in its range PoB takes a roll nothing is known of to be. */
    private const string UNKNOWN_ROLL = '{range:0.5}';

    public function __construct(private IconResolver $icons, private ModCatalogue $mods, private ItemLines $lines, private GemLevels $levels) {}

    /**
     * Null for an item without a base, which Path of Building cannot hold.
     *
     * @param  array<string, mixed>  $item  see {@see PlanItemSchema::canonicalItem}
     * @param  ?int  $characterLevel  decides the level of the skills it grants
     * @param  list<string>  $skills  the gems of the plan's skills: which one a base of several grants
     * @param  ?string  $radius  the circle a tree jewel draws
     * @param  array<string, int>  $skillLevels  the levels the plan's skills have, by gem
     */
    public function of(array $item, ?int $characterLevel, array $skills = [], ?string $radius = null, array $skillLevels = []): ?string
    {
        $base = $this->baseType($item);

        if ($base === null) {
            return null;
        }

        // Only a plan from before items kept these levels needs its skills' own.
        $item['skillLevels'] = isset($item['grantedLevels']) ? [] : $skillLevels;
        $custom = $this->customStats($item, $base);
        $enchants = array_map(static fn (string $line): string => "{enchant}{$line}", $this->lines->enchants($item, self::tagged(...)));
        $withLevel = fn (string $line): string => $this->withSkillLevel($line, $item, $characterLevel);

        // Without tags PoB raises nothing itself: the item has its lines raised, and no affixes to craft anew.
        $shown = isset($item['untagged']) ? new ShownItemLines($this->icons, $this->mods, $this->lines) : null;
        $asShown = $item['base']['type'] === 'base' && $shown?->isRaised($item);

        if ($asShown) {
            $item['stats'] = array_map(static fn (array $stat, string $text): array => ['text' => $text] + $stat, $item['stats'], $shown->stats($item));
        }

        $implicits = array_map($withLevel, $asShown ? $shown->implicits($item) : $this->lines->implicits($item, self::tagged(...)));
        $explicits = array_map($withLevel, $this->lines->uniqueExplicits($item, $this->markedAs($item)));

        // A real item's sockets are in its `Sockets`; where the plan has none, PoB makes them of the line.
        if ($item['sockets'] !== []) {
            $explicits = array_values(array_filter($explicits, static fn (string $line): bool => preg_match('/^(?:\{[^}]*\})*Has \d+ Augment Sockets?$/', $line) !== 1));
        }

        array_push($implicits, ...$this->grantedByBase($item, $base, [...$implicits, ...$explicits], $characterLevel, $skills));
        array_push($implicits, ...$this->grantedByMods($item, [...$implicits, ...array_values(array_filter(array_column($item['stats'], 'text'), static fn (string $text): bool => preg_match('/^Grants Skill: Level \d/', $text) === 1))]));
        $ofBase = $this->statsOfBase($item, $base);
        array_push($implicits, ...array_map(static fn (array $stat): string => self::tagged($stat['text'], ['tagIds' => $stat['tags'] ?? []]), array_values(array_intersect_key($item['stats'], $ofBase))));

        $text = implode("\n", [
            ...$this->header($item, $base),
            ...$this->requirements($item, $base),
            ...$this->defences($item['props']),
            ...$asShown ? [] : $this->affixes($item, $custom),
            ...$this->quality($item, $base),
            ...$item['itemLevel'] === null ? [] : ["Item Level: {$item['itemLevel']}"],
            ...$this->sockets($item),
            ...$radius === null ? [] : ["Radius: {$radius}"],
            ...$this->limit($item, $base),
            // PoB counts lines: a modifier may have more.
            'Implicits: '.array_sum(array_map(static fn (string $line): int => substr_count($line, "\n") + 1, [...$enchants, ...$implicits])),
            ...array_map(self::asPobWrites(...), [
                ...$enchants,
                ...$implicits,
                ...$explicits,
                ...array_merge([], ...array_map(fn (array $stat, int|string $index): array => $this->stat($stat, in_array($index, $custom, true)), array_diff_key($item['stats'], $ofBase), array_keys(array_diff_key($item['stats'], $ofBase)))),
            ]),
            ...$item['mirrored'] ? ['Mirrored'] : [],
            ...$item['sanctified'] ? ['Sanctified'] : [],
            ...$item['corrupted'] ? [isset($item['twiceCorrupted']) ? 'Twice Corrupted' : 'Corrupted'] : [],
        ]);

        return isset($item['untagged']) ? (string) preg_replace($asShown ? '/\{(?:tags:[^}]*|prefix|suffix)\}/' : '/\{tags:[^}]*\}/', '', $text) : $text;
    }

    /**
     * What Path of Building calls the item the text is of, as `ItemClass:ParseRaw` puts it together.
     */
    public static function nameIn(string $text): string
    {
        [$rarity, $name, $base] = [...explode("\n", $text, 4), ''];

        return in_array($rarity, ['Rarity: NORMAL', 'Rarity: MAGIC'], true) ? $name : "{$name}, {$base}";
    }

    /**
     * The skills the item of the text grants, by name.
     *
     * @return list<string>
     */
    public static function skillsIn(string $text): array
    {
        preg_match_all('/^(?:\{[^}]*\})*Grants Skill: (?:Level \d+ )?(.+)$/m', $text, $matches);

        return $matches[1];
    }

    /**
     * The text of a jewel known by what it shows alone (see {@see TreeJewels}).
     *
     * @param  array{name?: string, rarity?: string, baseType?: string, mods?: list<string>, radius?: string, ...}  $jewel
     */
    public static function ofShownJewel(array $jewel): ?string
    {
        $rarity = strtoupper($jewel['rarity'] ?? 'RARE');
        $base = $jewel['baseType'] ?? '';

        if ($base === '') {
            return null;
        }

        return implode("\n", [
            "Rarity: {$rarity}",
            ...self::title($rarity, Str::squish($jewel['name'] ?? ''), $base),
            ...isset($jewel['radius']) ? ["Radius: {$jewel['radius']}"] : [],
            'Implicits: 0',
            ...explode("\n", implode("\n", $jewel['mods'] ?? [])),
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function baseType(array $item): ?string
    {
        return match ($item['base']['type'] ?? null) {
            'base' => $item['base']['id'],
            'unique' => $item['wornAs'] ?? $item['runeforgedBase'] ?? $item['picks']['base'] ?? $this->icons->uniqueBaseType($item['base']['id']),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function header(array $item, string $base): array
    {
        $isUnique = $item['base']['type'] === 'unique';
        $rarity = $isUnique && $item['foil'] ? 'RELIC' : strtoupper($item['rarity']);
        $name = $isUnique
            ? $this->icons->resolveReference('unique', $item['base']['id'])['name'] ?? $item['base']['id']
            : Str::squish($item['name']);

        return ["Rarity: {$rarity}", ...self::title($rarity, $name, $base)];
    }

    /**
     * A normal or magic item has its base within its name, any other on the line after it.
     *
     * @return list<string>
     */
    private static function title(string $rarity, string $name, string $base): array
    {
        return match ($rarity) {
            'NORMAL', 'MAGIC' => [str_contains($name, $base) ? $name : $base],
            default => [$name === '' ? self::UNNAMED : $name, $base],
        };
    }

    /**
     * The row of its base's name the item is on, where it says one.
     *
     * @param  array<string, mixed>  $item
     */
    private function row(array $item): ?string
    {
        return $item['base']['type'] === 'unique'
            ? $this->icons->uniqueDefinition($item['base']['id'], $item['wornAs'] ?? null)['baseVariant'] ?? null
            : $item['baseVariant'];
    }

    /**
     * What the item's base requires, where bases of one name differ in it: PoB tells them
     * apart by that (`ItemClass:ResolveBaseCandidate`), as the plan's data has no whole id of
     * a base to write as its `Base Type Id`.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function requirements(array $item, string $base): array
    {
        $rows = $this->icons->baseRows($base);
        $id = $this->row($item) ?? ($item['base']['type'] === 'base' ? $rows[0]['id'] ?? null : null);
        $row = array_find($rows, static fn (array $candidate): bool => $candidate['id'] === $id);

        if ($row === null || ! array_any($rows, static fn (array $other): bool => $other['req'] !== $row['req'])) {
            return [];
        }

        $attributes = array_filter($row['req']);

        return ['Requires: '.implode(', ', [
            'Level '.max(1, $row['dropLevel']),
            ...array_map(static fn (string $attribute, int $value): string => "{$value} ".ucfirst($attribute), array_keys($attributes), $attributes),
        ])];
    }

    /**
     * The lines a unique has of the base runeforging gave it, which are none of its own
     * definition, by their place. Bases of one name differ in them, and Path of Building tells
     * which it is by the implicit lines alone (`ItemClass:ResolveBaseCandidate`).
     *
     * @param  array<string, mixed>  $item
     * @return array<int, true>
     */
    private function statsOfBase(array $item, string $base): array
    {
        if ($item['base']['type'] !== 'unique') {
            return [];
        }

        $records = array_merge([], ...array_map(
            fn (?string $row): array => $this->icons->baseImplicits($base, $row)['records'],
            [null, ...array_column($this->icons->baseRows($base), 'id')],
        ));
        $templates = array_map(UniqueModLine::parse(...), array_merge([], ...array_column($records, 'stats')));

        return array_fill_keys(array_keys(array_filter($item['stats'], static fn (array $stat): bool => $stat['modId'] === null
            && array_any($templates, static fn (UniqueModLine $template): bool => $template->matchConcrete($stat['text']) !== null))), true);
    }

    /**
     * The item's base where the plan picks one of several of its name that Path of Building
     * cannot tell from an earlier one, which it then takes.
     *
     * @param  array<string, mixed>  $item
     */
    public function untoldBase(array $item): ?string
    {
        $base = $this->baseType($item);
        $id = $base === null ? null : $this->row($item);

        if ($id === null) {
            return null;
        }

        $mods = $this->icons->baseImplicits($base, $id)['records'];
        $shown = static fn (array $row): array => [
            $row['req'],
            array_merge([], ...array_map(static fn (string $mod): array => $mods[$mod]['stats'] ?? [], $row['implicits'])),
            array_column($row['grantedSkills'], 'name'),
        ];
        $rows = $this->icons->baseRows($base);
        $row = array_find($rows, static fn (array $candidate): bool => $candidate['id'] === $id);
        $taken = $row === null ? null : array_find($rows, static fn (array $candidate): bool => $shown($candidate) === $shown($row));

        return $taken === $row ? null : $base;
    }

    /**
     * @param  array{armour: int, evasion: int, energyShield: int, ...}  $props
     * @return list<string>
     */
    private function defences(array $props): array
    {
        $lines = [];

        foreach (['armour' => 'Armour', 'evasion' => 'Evasion', 'energyShield' => 'Energy Shield'] as $key => $label) {
            if ($props[$key] > 0) {
                $lines[] = "{$label}: {$props[$key]}";
            }
        }

        return $lines;
    }

    /**
     * The affixes by id, each with where in its ranges it rolled, so that Path of Building
     * can craft on. Its lines are worded without the item's quality, as PoB takes those of a
     * crafted item to be.
     *
     * @param  array<string, mixed>  $item
     * @param  list<int>  $custom  see {@see customStats}
     * @return list<string>
     */
    private function affixes(array $item, array $custom): array
    {
        $lines = ['prefix' => [], 'suffix' => []];

        foreach (in_array($item['rarity'], ['magic', 'rare'], true) ? $item['stats'] : [] as $index => $stat) {
            $mod = $stat['modId'] === null ? null : $this->mods->resolve($stat['modId']);

            if ($mod === null || ! isset($lines[$mod['type']]) || in_array($index, $custom, true)) {
                continue;
            }

            $range = implode(',', self::positions($mod['rolls'], $stat['values']));
            $lines[$mod['type']][] = ucfirst($mod['type']).': '.self::marks($stat).($range === '' ? '' : "{range:{$range}}").$stat['modId'];
        }

        $lines = array_merge(...array_values($lines));

        return $lines === [] ? [] : ['Crafted: true', ...$lines];
    }

    /**
     * The modifiers past the prefixes and suffixes Path of Building lets such an item have (a
     * corrupted jewel's third), by their place. It crafts an item anew from the affixes named
     * and forgets the others, but for the lines marked as custom. A desecrated one goes first.
     *
     * @param  array<string, mixed>  $item
     * @return list<int>
     */
    private function customStats(array $item, string $base): array
    {
        $most = $this->icons->itemClass($base) === 'Jewel' ? self::JEWEL_AFFIXES : self::ITEM_AFFIXES;
        $custom = [];

        foreach (['prefix', 'suffix'] as $type) {
            $ofType = array_filter($item['stats'], fn (array $stat): bool => $stat['modId'] !== null && ($this->mods->resolve($stat['modId'])['type'] ?? null) === $type);
            uasort($ofType, static fn (array $a, array $b): int => isset($a['desecrated']) <=> isset($b['desecrated']));
            $custom = [...$custom, ...array_slice(array_keys($ofType), $most)];
        }

        return $custom;
    }

    /**
     * Where in its range each roll that has one is, 0 to 1.
     *
     * @param  list<array{min: int|float, max: int|float, ...}>  $rolls
     * @param  list<int|float>  $values
     * @return list<float>
     */
    private static function positions(array $rolls, array $values): array
    {
        $positions = [];

        foreach ($rolls as $index => $roll) {
            if ($roll['min'] !== $roll['max'] && isset($values[$index])) {
                $positions[] = round(($values[$index] - $roll['min']) / ($roll['max'] - $roll['min']), 3);
            }
        }

        return $positions;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function quality(array $item, string $base): array
    {
        $quality = $item['props']['quality'];
        $catalyst = $this->icons->enchants()->qualityTypes()[$item['qualityType'] ?? '']['catalyst'] ?? null;

        if ($catalyst !== null) {
            return ['Catalyst: '.preg_replace('/^Refined | Catalyst$/', '', $catalyst), "CatalystQuality: {$quality}"];
        }

        return $quality === 0 && in_array($this->icons->itemClass($base), self::WITHOUT_QUALITY, true) ? [] : ["Quality: {$quality}"];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function sockets(array $item): array
    {
        $runes = $item['sockets'];
        $jewels = max(count($item['jewels']), $this->icons->jewelSockets($item['base'], PlanItemSchema::runeNames($item)));

        return [
            ...$runes === [] ? [] : [
                'Sockets: '.implode(' ', array_fill(0, count($runes), 'S')),
                ...array_map(static fn (?array $rune): string => 'Rune: '.PobName::of($rune['id'] ?? 'None'), array_values($runes)),
            ],
            ...$jewels === 0 ? [] : ['Sockets: '.implode(' ', array_fill(0, $jewels, 'J'))],
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function limit(array $item, string $base): array
    {
        $limit = $item['base']['type'] === 'unique' ? $this->icons->uniqueJewelLimit($item['base']['id'], $base) : null;

        return $limit === null ? [] : ["Limited to: {$limit['count']}"];
    }

    /**
     * The skills its base grants, but those `$lines` have: a unique's own lines name some.
     *
     * @param  array<string, mixed>  $item
     * @param  list<string>  $lines
     * @param  list<string>  $skills
     * @return list<string>
     */
    private function grantedByBase(array $item, string $base, array $lines, ?int $characterLevel, array $skills): array
    {
        $granted = [];

        foreach ($this->granted($base, $this->row($item), self::skillsOf($item, $skills)) as $skill) {
            $isNamed = array_any($lines, static fn (string $line): bool => str_contains($line, 'Grants Skill: ') && str_ends_with($line, $skill['name']));

            // An off-hand sword's Parry is of the pair it is in: PoB gives it by itself.
            if (! $isNamed && ! ($skill['offHandOnly'] ?? false)) {
                // A skill every weapon of the kind has (Parry) is written without a level.
                $granted[] = $skill['source'] === 'implicit' ? "Grants Skill: {$skill['name']}" : $this->withSkillLevel("Grants Skill: {$skill['name']}", $item, $characterLevel);
            }
        }

        return $granted;
    }

    /**
     * The skills a base grants. Of a base that grants one of several (an Absent Amulet) the
     * one among `$skills`.
     *
     * @param  list<string>  $skills
     * @return list<array{gem: string, name: string, source: string, ...}>
     */
    private function granted(string $base, ?string $row, array $skills): array
    {
        $granted = $this->icons->grantedSkills($base, $row);

        $choices = $this->icons->skillChoices($base, $row);

        if ($choices === []) {
            return $granted;
        }

        $chosen = array_find($choices, static fn (array $skill): bool => in_array($skill['gem'], $skills, true));

        return $chosen === null ? [] : [$chosen];
    }

    /**
     * What tells which skill the item grants: the one it names, else the plan's.
     *
     * @param  array<string, mixed>  $item
     * @param  list<string>  $skills
     * @return list<string>
     */
    private static function skillsOf(array $item, array $skills): array
    {
        return isset($item['grantedSkill']) ? [$item['grantedSkill']] : $skills;
    }

    /**
     * The item's base where it grants one of several skills and the plan does not say which.
     *
     * @param  array<string, mixed>  $item
     * @param  list<string>  $skills
     */
    public function untoldSkill(array $item, array $skills): ?string
    {
        $base = ($item['base']['type'] ?? null) === 'base' ? $item['base']['id'] : null;

        return $base !== null && $this->icons->skillChoices($base, $item['baseVariant']) !== [] && $this->granted($base, $item['baseVariant'], self::skillsOf($item, $skills)) === []
            ? $base
            : null;
    }

    /**
     * The skills an item's modifiers grant, whose own lines do not say their level ("Grants
     * Skill: Spellslinger", "Trigger Elemental Discharge when you Consume Ignite"): PoB has
     * the level in a line beside those of its base. A unique's are among its own lines.
     *
     * @param  array<string, mixed>  $item
     * @param  list<string>  $lines  those of its base
     * @return list<string>
     */
    private function grantedByMods(array $item, array $lines): array
    {
        if ($item['base']['type'] !== 'base') {
            return [];
        }

        $told = array_map($this->icons->skillGemKey(...), self::skillsIn(implode("\n", $lines)));
        $granted = [];

        foreach (array_diff_key($item['grantedLevels'] ?? [], array_flip(array_filter($told))) as $gem => $level) {
            $name = $this->icons->grantedSkillName($gem);

            if ($name !== null) {
                $granted[] = "Grants Skill: Level {$level} {$name}";
            }
        }

        return $granted;
    }

    /**
     * A granted skill's line with its level: the item's own, which a plan from before it
     * was kept lacks, else the highest its item level allows.
     *
     * @param  array<string, mixed>  $item
     */
    private function withSkillLevel(string $line, array $item, ?int $characterLevel): string
    {
        if (preg_match('/^((?:\{[^}]*\})*Grants Skill: )(?!Level )(.+)$/', $line, $match) !== 1) {
            return $line;
        }

        $level = $this->levels->ofGranted($match[2], $item['itemLevel'] ?? $characterLevel, $item['grantedLevels'] ?? [], $item['skillLevels']);

        return $level === null ? $line : "{$match[1]}Level {$level} {$match[2]}";
    }

    /**
     * A line in PoB's wording, which has no plus before a maximum quality; one still in its
     * range with where in it PoB is to take it.
     */
    private static function asPobWrites(string $line): string
    {
        $line = (string) preg_replace('/^((?:\{[^}]*\})*)\+(?=\d+% to Maximum Quality$)/', '$1', $line);

        return preg_match('/\(-?[\d.]+-[\d.]+\)/', $line) === 1 && ! str_contains($line, '{range:') ? self::UNKNOWN_ROLL.$line : $line;
    }

    /**
     * A modifier kept as text: its lines, each with its marks and its mod's tags.
     *
     * @param  array<string, mixed>  $stat
     * @return list<string>
     */
    private function stat(array $stat, bool $isCustom): array
    {
        $mod = $stat['modId'] === null ? null : $this->mods->resolve($stat['modId']);
        $affix = in_array($mod['type'] ?? null, ['prefix', 'suffix'], true) ? "{{$mod['type']}}" : '';

        return array_map(
            static fn (string $line): string => self::tagged($affix.self::marks($stat).($isCustom ? '{custom}' : '').$line, $mod ?? ['tagIds' => $stat['tags'] ?? []]),
            explode("\n", $stat['text']),
        );
    }

    /**
     * Words a unique's modifier with the marks the item has on it. One that raises the others
     * gets a place in its range, which tells Path of Building to raise them, and a desecrated
     * one its mark, which is what it knows it by. A Vaal one has its own mark, and its range:
     * several are worded alike.
     *
     * @param  array<string, mixed>  $item
     * @return \Closure(string, array<string, mixed>, string): string
     */
    private function markedAs(array $item): \Closure
    {
        $byId = array_column($item['uniqueMods'], null, 'id');
        $isWorn = isset($item['wornAs']);

        return fn (string $line, array $mod, string $id): string => UniqueModCatalog::isVaal($mod) ? self::tagged('{mutated}'.self::ranged($line, $this->icons->vaalMods($isWorn)[$id]['stats'] ?? []), $mod) : self::tagged(
            self::marks([...$byId[$id] ?? [], ...(in_array('unveiled_mod', $mod['tagIds'] ?? [], true) ? ['desecrated' => true] : [])])
                .(ModMagnitudes::raisingRoll($mod) === null || preg_match('/\(-?[\d.]+-[\d.]+\)/', $line) === 1 ? '' : self::UNKNOWN_ROLL).$line,
            $mod,
        );
    }

    /**
     * A rolled line as its range and where in it the roll is; as it is where Path of Building
     * has no way to write it so: a roll past its range, or two in one line.
     *
     * @param  list<string>  $stats  the lines of its mod with their ranges
     */
    private static function ranged(string $line, array $stats): string
    {
        foreach (explode("\n", implode("\n", $stats)) as $stat) {
            $template = UniqueModLine::parse($stat);
            $shown = count($template->rolls) === 1 ? $template->matchConcrete($line) : null;

            if ($shown !== null) {
                ['min' => $min, 'max' => $max] = $template->rolls[0];
                $position = ($shown[0] - $min) / ($max - $min);

                return $position < 0 || $position > 1 ? $line : '{range:'.round($position, 6)."}{$stat}";
            }
        }

        return $line;
    }

    /**
     * @param  array<string, mixed>  $mod
     */
    private static function marks(array $mod): string
    {
        return implode('', array_map(static fn (string $mark): string => "{{$mark}}", array_keys(ModMarks::of($mod))));
    }

    /**
     * A line with its mod's tags, by which PoB knows what a Catalyst or a modifier of
     * modifiers scales.
     *
     * @param  array<string, mixed>  $mod
     */
    private static function tagged(string $line, array $mod): string
    {
        $tags = $mod['tagIds'] ?? [];

        return $tags === [] ? $line : '{tags:'.implode(',', $tags)."}{$line}";
    }
}
