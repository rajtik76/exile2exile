<?php

declare(strict_types=1);

namespace App\Support\Planner\Upgrades;

use App\Pob\GameData\UniqueCatalog;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Support\Planner\LineTags;
use App\Support\Planner\Matching\ItemAffixes;
use App\Support\Planner\Matching\ModLineText;
use App\Support\Planner\Matching\UniqueModMatcher;
use App\Support\Planner\ModMarks;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\PlanReferences;

/**
 * Names every base, unique, gem and augment by the game's id in place of its name (a gem's
 * by the whole id in place of its end), as poe2-toolkit 6 keys the data. The base's
 * `baseVariant` goes: each base of a shared name has an id of its own. An option of a unique
 * that picks a roll of a mod goes by that roll in place of its name, and the plan has the
 * mod among the unique's (Mageblood's legacies). A line kept as text takes the mod the game
 * has of it, where one is found now. What no id is known of stays as it is, and
 * what already is an id does too.
 */
final readonly class UpgradeV8ToV9 implements PlanUpgrade
{
    /**
     * @param  ?IconResolver  $icons  the catalogues of the plan's own game era; null for the live ones
     * @param  ?ModCatalogue  $mods  the affixes to read a base item's lines of text by; null to leave them
     */
    public function __construct(private ?IconResolver $icons = null, private ?ModCatalogue $mods = null) {}

    public function from(): int
    {
        return 8;
    }

    public function upgrade(array $data): array
    {
        $icons = $this->icons ?? app(IconResolver::class);

        foreach (is_array($data['sections'] ?? null) ? $data['sections'] : [] as $key => $section) {
            if (is_array($section)) {
                $data['sections'][$key] = $this->section($section, $icons);
            }
        }

        return $this->texts($data, $icons);
    }

    /**
     * @param  array<array-key, mixed>  $section
     * @return array<array-key, mixed>
     */
    private function section(array $section, IconResolver $icons): array
    {
        foreach (is_array($section['items']['slots'] ?? null) ? $section['items']['slots'] : [] as $slot => $item) {
            if (is_array($item)) {
                $section['items']['slots'][$slot] = $this->item($item, $icons);
            }
        }

        foreach (is_array($section['items']['bodyRunes'] ?? null) ? $section['items']['bodyRunes'] : [] as $socket => $rune) {
            $section['items']['bodyRunes'][$socket] = $this->rune($rune, $icons);
        }

        foreach (is_array($section['gems']['groups'] ?? null) ? $section['gems']['groups'] : [] as $g => $group) {
            foreach (is_array($group['gems'] ?? null) ? $group['gems'] : [] as $i => $gem) {
                if (is_string($gem['id'] ?? null)) {
                    $section['gems']['groups'][$g]['gems'][$i]['id'] = $icons->gemId($gem['id']) ?? $gem['id'];
                }
            }
        }

        foreach (is_array($section['tree']['allocation']['jewels'] ?? null) ? $section['tree']['allocation']['jewels'] : [] as $node => $jewel) {
            if (is_array($jewel)) {
                $section['tree']['allocation']['jewels'][$node] = $this->treeJewel($jewel, $icons);
            }
        }

        return $section;
    }

    /**
     * A jewel in the tree with the id of its base beside the name, and its item by the ids.
     *
     * @param  array<array-key, mixed>  $jewel
     * @return array<array-key, mixed>
     */
    public function treeJewel(array $jewel, IconResolver $icons): array
    {
        if (! isset($jewel['base']) && is_string($jewel['baseType'] ?? null)) {
            $jewel += array_filter(['base' => $icons->baseShown($jewel['baseType'], [])['id']]);
        }

        return is_array($jewel['item'] ?? null) ? ['item' => $this->item($jewel['item'], $icons)] + $jewel : $jewel;
    }

    /**
     * @param  array<array-key, mixed>  $item
     * @return array<array-key, mixed>
     */
    public function item(array $item, IconResolver $icons): array
    {
        $id = $item['base']['id'] ?? null;
        $lines = array_values(array_filter(array_column(is_array($item['stats'] ?? null) ? $item['stats'] : [], 'text'), is_string(...)));

        if (is_string($id)) {
            $row = is_string($item['baseVariant'] ?? null) ? $item['baseVariant'] : null;
            $item['base']['id'] = ($item['base']['type'] ?? null) === 'unique'
                ? $icons->uniqueId($id)
                : $icons->baseShown($id, [], $row)['id'] ?? $id;
        }

        unset($item['baseVariant']);

        // The bases a unique turned into; those of one name differ in the lines they give it. Where
        // the item's do not tell them apart, one that would add lines it lacks is not guessed: the name stays.
        foreach (['wornAs', 'runeforgedBase'] as $key) {
            if (is_string($item[$key] ?? null)) {
                ['id' => $shown, 'certain' => $isCertain] = $icons->baseShown($item[$key], $lines, isUnique: true);
                $item[$key] = $shown !== null && ($isCertain || $icons->implicitsMissing($shown, $lines) === 0) ? $shown : $item[$key];
            }
        }

        if (is_string($item['picks']['base'] ?? null)) {
            $item['picks']['base'] = $icons->basesNamed($item['picks']['base'])[0] ?? $item['picks']['base'];
        }

        if (($item['base']['type'] ?? null) === 'unique' && is_string($item['base']['id'] ?? null)) {
            $item = $this->picksById($item, $icons->uniqueDefinition($item['base']['id'], IconResolver::otherBase($item)) ?? []);
            $item = $this->uniqueTexts($item, $icons);
            $item = $this->pickedMods($item, $icons->uniqueDefinition($item['base']['id'], IconResolver::otherBase($item)) ?? [], $icons);
            $item = $this->absentMods($item, $icons);
        }

        if (($item['base']['type'] ?? null) === 'base' && is_string($item['base']['id'] ?? null)) {
            $item = $this->affixTexts($item, $icons);
        }

        if (is_string($item['grantedSkill'] ?? null)) {
            $item['grantedSkill'] = $icons->gemId($item['grantedSkill']) ?? $item['grantedSkill'];
        }

        if (is_array($item['grantedLevels'] ?? null)) {
            $gems = array_map(static fn (int|string $gem): string => $icons->gemId((string) $gem) ?? (string) $gem, array_keys($item['grantedLevels']));
            $item['grantedLevels'] = array_combine($gems, $item['grantedLevels']);
        }

        foreach (is_array($item['sockets'] ?? null) ? $item['sockets'] : [] as $socket => $rune) {
            $item['sockets'][$socket] = $this->rune($rune, $icons);
        }

        foreach (is_array($item['jewels'] ?? null) ? $item['jewels'] : [] as $socket => $jewel) {
            if (is_string($jewel['base']['id'] ?? null)) {
                $jewel['base']['id'] = $icons->baseShown($jewel['base']['id'], [])['id'] ?? $jewel['base']['id'];
                $item['jewels'][$socket] = $this->affixTexts($jewel, $icons);
            }
        }

        return $item;
    }

    /**
     * A unique with the mods its lines of text show among its own, and the options that bring
     * them picked: those its definition has now (Grip of Kulemak's, a runeforged base's).
     *
     * @param  array<array-key, mixed>  $item
     * @return array<array-key, mixed>
     */
    private function uniqueTexts(array $item, IconResolver $icons): array
    {
        [$texts, $rest] = self::textLines($item);
        $id = $item['base']['id'];
        $base = IconResolver::otherBase($item);
        $definition = $texts === [] ? null : $icons->uniqueDefinition($id, $base);

        if ($definition === null) {
            return $item;
        }

        $matcher = new UniqueModMatcher($icons);
        $stored = array_filter(is_array($item['picks'] ?? null) ? $item['picks'] : [], is_string(...));
        $picks = $matcher->inferPicks($id, $stored, $texts, $base);
        $mods = array_values(is_array($item['uniqueMods'] ?? null) ? $item['uniqueMods'] : []);
        $marks = self::marks($item);
        $tags = self::tags($item);
        $result = $matcher->match($id, $picks, $texts, clamp: false, marks: $marks, onBase: $base, known: array_column($mods, 'id'));

        if ($result['shown'] === []) {
            return $item;
        }

        $without = array_diff([...$result['absent'], ...is_array($item['absentLines'] ?? null) ? $item['absentLines'] : []], $result['shown']);
        $found = array_values(array_filter($result['mods'], static fn (array $mod): bool => ! in_array($mod['id'], $without, true)));

        $item['picks'] = $picks;
        $item['uniqueMods'] = [...$mods, ...$found];
        $item['stats'] = [...$rest, ...array_map(static fn (string $line): array => [...self::asText($line), ...ModMarks::takeOfLines($marks, [$line]), ...$tags[$line] ?? []], $result['unmatched'])];

        return $item;
    }

    /**
     * A unique with the lines it is without by their mods, where its definition had them as
     * text: not one the item turned out to have, nor one the definition has no more.
     *
     * @param  array<array-key, mixed>  $item
     * @return array<array-key, mixed>
     */
    private function absentMods(array $item, IconResolver $icons): array
    {
        $definition = $icons->uniqueDefinition($item['base']['id'], IconResolver::otherBase($item));

        // Of transformed gloves the lines go by the ids of the ordinary ones.
        if ($definition === null || ! is_array($item['absentLines'] ?? null) || isset($item['wornAs'])) {
            return $item;
        }

        $keys = array_map(UniqueCatalog::lineKey(...), [...$definition['implicits'] ?? [], ...$definition['explicits']]);
        $texts = array_map(static fn (array $mod): string => implode("\n", $mod['stats']), $icons->uniqueModRecords($definition));
        $has = array_column(is_array($item['uniqueMods'] ?? null) ? $item['uniqueMods'] : [], 'id');
        $absent = [];

        foreach ($item['absentLines'] as $line) {
            $key = in_array($line, $keys, true) ? $line : array_search($line, $texts, true);

            if ($key !== false && ! in_array($key, $has, true)) {
                $absent[] = $key;
            }
        }

        return $absent === [] ? array_diff_key($item, ['absentLines' => true]) : ['absentLines' => $absent] + $item;
    }

    /**
     * A base item with its lines of text read again beside its affixes: as the affixes they
     * are, where more of them are found than were, else by the mods they are worded as.
     *
     * @param  array<array-key, mixed>  $item
     * @return array<array-key, mixed>
     */
    private function affixTexts(array $item, IconResolver $icons): array
    {
        [$texts] = self::textLines($item);
        $rarity = $item['rarity'] ?? null;

        if ($texts === [] || $this->mods === null || ! is_string($rarity)) {
            return $item;
        }

        $marks = self::marks($item);
        $tags = self::tags($item);
        $marked = static fn (string $mark): array => array_map(strval(...), array_keys(array_filter($marks, static fn (array $ofLine): bool => in_array($mark, $ofLine[0], true))));
        $affixes = new ItemAffixes($icons, $this->mods);
        $read = static fn (string ...$lines): array => $affixes->read(
            array_values($lines),
            $rarity,
            $item['base']['id'],
            PlanItemSchema::runeIds(['sockets' => is_array($item['sockets'] ?? null) ? $item['sockets'] : []]),
            is_int($item['itemLevel'] ?? null) ? $item['itemLevel'] : null,
            ! empty($item['corrupted']),
            ! empty($item['sanctified']),
            $marked('desecrated'),
            $marked('fractured'),
        );
        $result = $read(...array_values(array_filter(array_merge([], ...array_map(static fn (int|string $line, array $times): array => array_fill(0, count($times), (string) $line), array_keys($marks), $marks)), static fn (string $line): bool => $line !== '')));

        if (count($result['dropped']) < count($texts)) {
            $item['stats'] = [
                ...array_map(static function (array $stat) use (&$marks): array {
                    unset($stat['shown']);

                    return [...$stat, ...ModMarks::takeOfLines($marks, explode("\n", $stat['text']))];
                }, $result['stats']),
                ...array_map(static function (string $line) use (&$marks, $tags): array {
                    return [...self::asText($line), ...ModMarks::takeOfLines($marks, [$line]), ...$tags[$line] ?? []];
                }, $result['dropped']),
            ];
        }

        foreach ($item['stats'] as $index => $stat) {
            if (! isset($stat['modId']) && is_string($stat['text'] ?? null)) {
                $alone = $read($stat['text']);
                $id = $alone['stats'][0]['modId'] ?? $alone['wordedAs'][$stat['text']] ?? null;
                $item['stats'][$index] = $id === null ? $stat : ['wordedAs' => $id] + $stat;
            }
        }

        return $item;
    }

    /**
     * An item's lines of text, one by one, and its other modifiers.
     *
     * @param  array<array-key, mixed>  $item
     * @return array{list<string>, list<mixed>}
     */
    private static function textLines(array $item): array
    {
        $stats = is_array($item['stats'] ?? null) ? $item['stats'] : [];
        $texts = array_filter($stats, static fn (mixed $stat): bool => is_array($stat) && ! isset($stat['modId']) && is_string($stat['text'] ?? null));

        return [array_merge([], ...array_map(static fn (array $stat): array => explode("\n", $stat['text']), array_values($texts))), array_values(array_diff_key($stats, $texts))];
    }

    /**
     * The marks of an item's modifiers by their lines, as its text would give them.
     *
     * @param  array<array-key, mixed>  $item
     * @return array<string, list<list<string>>>
     */
    private static function marks(array $item): array
    {
        $marks = [];

        foreach ($item['stats'] as $stat) {
            foreach (explode("\n", is_string($stat['text'] ?? null) ? $stat['text'] : '') as $line) {
                $marks[$line][] = array_keys(ModMarks::of($stat));
            }
        }

        return $marks;
    }

    /**
     * Path of Building's tags of an item's lines of text, by the line.
     *
     * @param  array<array-key, mixed>  $item
     * @return array<string, array{tags?: list<string>}>
     */
    private static function tags(array $item): array
    {
        $tags = [];

        foreach ($item['stats'] as $stat) {
            foreach (explode("\n", is_string($stat['text'] ?? null) ? $stat['text'] : '') as $line) {
                $tags[$line] = LineTags::of($stat) ?: $tags[$line] ?? [];
            }
        }

        return $tags;
    }

    /**
     * @return array{modId: null, text: string, name: null, type: null, family: null, tier: null, rolls: null, values: list<int|float>}
     */
    private static function asText(string $line): array
    {
        return ['modId' => null, 'text' => $line, 'name' => null, 'type' => null, 'family' => null, 'tier' => null, 'rolls' => null, 'values' => ModLineText::numbers($line)];
    }

    /**
     * A unique with its options by their ids. One named that its definition offers no more (a
     * skill the game's list lacks) goes, its line kept as text in place of the mod's.
     *
     * @param  array<array-key, mixed>  $item
     * @param  array<string, mixed>  $definition
     * @return array<array-key, mixed>
     */
    private function picksById(array $item, array $definition): array
    {
        $picks = is_array($item['picks'] ?? null) ? $item['picks'] : [];

        foreach ($definition['choices'] ?? [] as $choice) {
            $pick = $picks[$choice['id']] ?? null;

            if (! is_string($pick) || in_array($pick, array_column($choice['options'], 'id'), true)) {
                continue;
            }

            $known = array_find($choice['options'], static fn (array $option): bool => $option['label'] === $pick);

            if ($known !== null) {
                $item['picks'][$choice['id']] = $known['id'];

                continue;
            }

            $line = array_find($definition['explicits'], static fn (array $line): bool => isset($line['id'], $line['shown'], $line['when'][$choice['id']]));
            $label = $line === null ? null : array_column($choice['options'], 'label', 'id')[$line['when'][$choice['id']][0]] ?? null;

            // A number is an option of Path of Building's, whose line nothing tells.
            if ($label === null || ctype_digit($pick)) {
                continue;
            }

            $text = str_replace($label, $pick, (string) $line['shown']);

            if (is_string($picks['level'] ?? null)) {
                $text = (string) preg_replace('/\(\d+-\d+\)/', $picks['level'], $text);
                unset($item['picks']['level']);
            }

            unset($item['picks'][$choice['id']]);
            $item['stats'] = [...is_array($item['stats'] ?? null) ? $item['stats'] : [], self::asText($text)];
            $item['absentLines'] = [...is_array($item['absentLines'] ?? null) ? $item['absentLines'] : [], $line['id']];
        }

        return $item;
    }

    /**
     * A unique with the mods its options pick a roll of among its own, each where its
     * definition has it.
     *
     * @param  array<array-key, mixed>  $item
     * @param  array<string, mixed>  $definition
     * @return array<array-key, mixed>
     */
    private function pickedMods(array $item, array $definition, IconResolver $icons): array
    {
        $picks = array_filter(is_array($item['picks'] ?? null) ? $item['picks'] : [], is_string(...));

        if ($picks === []) {
            return $item;
        }

        // Prism of Belief's levels were a choice too, now they are what its mod rolled.
        $level = in_array('level', array_column($definition['choices'] ?? [], 'id'), true) ? null : $picks['level'] ?? null;
        $item['picks'] = $level === null ? $picks : array_diff_key($picks, ['level' => true]);
        $mods = array_values(is_array($item['uniqueMods'] ?? null) ? $item['uniqueMods'] : []);
        $absent = is_array($item['absentLines'] ?? null) ? $item['absentLines'] : [];
        $records = $icons->uniqueModRecords($definition);
        $lines = [...UniqueCatalog::activeLines($definition, 'implicits', $picks), ...UniqueCatalog::activeLines($definition, 'explicits', $picks)];
        $own = array_column($lines, 'id');
        // A Vaal modifier above the unique's own stays there.
        $at = array_find_key($mods, static fn (mixed $mod): bool => in_array($mod['id'] ?? null, $own, true)) ?? count($mods);

        foreach ($lines as $line) {
            $own = array_find_key($mods, static fn (mixed $mod): bool => ($mod['id'] ?? null) === ($line['id'] ?? ''));

            if ($own !== null) {
                $at = $own + 1;

                continue;
            }

            if (! isset($line['shown'], $line['rolls']) || array_diff_key($line['when'], $picks) !== []) {
                continue;
            }

            if (in_array($line['shown'], $absent, true)) {
                $item['absentLines'] = $absent = array_map(static fn (mixed $gone): mixed => $gone === $line['shown'] ? $line['id'] : $gone, $absent);
            }

            if (isset($records[$line['id']]) && ! in_array($line['id'], $absent, true)) {
                array_splice($mods, $at++, 0, [[
                    'id' => $line['id'],
                    'values' => array_map(static fn (array $roll): int|float => $level !== null && $roll[0] !== $roll[1] ? (int) $level : $roll[1], $line['rolls']),
                ]]);
            }
        }

        $item['uniqueMods'] = $mods;

        return $item;
    }

    private function rune(mixed $rune, IconResolver $icons): mixed
    {
        return is_string($rune['id'] ?? null) ? ['id' => $icons->runeNamed($rune['id']) ?? $rune['id']] + $rune : $rune;
    }

    /**
     * The inline tokens (`{{unique:id|name}}`) of the plan's texts.
     *
     * @param  array<array-key, mixed>  $node
     * @return array<array-key, mixed>
     */
    private function texts(array $node, IconResolver $icons): array
    {
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = $this->texts($value, $icons);
            } elseif (is_string($value) && str_contains($value, '{{')) {
                $node[$key] = (string) preg_replace_callback(PlanReferences::TOKEN_PATTERN, static function (array $match) use ($icons): string {
                    [, $type, $id, $name] = $match;
                    $known = match ($type) {
                        'gem' => $icons->gemId($id),
                        'rune' => $icons->runeNamed($id),
                        'unique' => $icons->uniqueId($id),
                        default => null,
                    };

                    return '{{'.$type.':'.($known ?? $id).'|'.$name.'}}';
                }, $value);
            }
        }

        return $node;
    }
}
