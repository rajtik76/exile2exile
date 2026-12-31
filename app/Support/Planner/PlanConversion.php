<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\GameData\EnchantCatalog;
use App\Pob\GameData\UniqueCatalog;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\Uniques\UniquePicks;
use App\Services\ArchivedCatalogues;
use App\Support\Planner\Upgrades\UpgradeV8ToV9;
use App\Tree\TreeAllocation;
use App\Tree\TreeJewelRules;

/**
 * Maps the gear of a plan from a finished game era onto the live catalogues and reports what changed.
 *
 * @phpstan-type Dropped array{kind: string, name: string, phases: list<string>}
 * @phpstan-type Changed array{kind: string, name: string, before: string, after: string, phases: list<string>}
 * @phpstan-type GearReport array{removed: list<Dropped>, changed: list<Changed>}
 */
final class PlanConversion
{
    /** @var array<string, Dropped> */
    private array $removed = [];

    /** @var array<string, Changed> */
    private array $changed = [];

    public function __construct(
        private readonly ArchivedCatalogues $from,
        private readonly IconResolver $icons,
        private readonly ModCatalogue $mods,
        private readonly TreeJewelRules $jewelRules,
    ) {}

    /**
     * @param  array<string, mixed>  $data  a normalised plan
     * @return array{data: array<string, mixed>, report: GearReport}
     */
    public function convert(array $data): array
    {
        $labels = [];

        foreach (is_array($data['tabs'] ?? null) ? $data['tabs'] : [] as $tab) {
            if (is_array($tab) && is_string($tab['id'] ?? null) && is_string($tab['label'] ?? null)) {
                $labels[$tab['id']] = $tab['label'];
            }
        }

        // An era's data may go by names: what the live data knows of them goes by its ids.
        $original = is_array($data['sections'] ?? null) ? $data['sections'] : [];
        $data = new UpgradeV8ToV9($this->icons)->upgrade($data);
        $sections = is_array($data['sections'] ?? null) ? $data['sections'] : [];

        foreach ($sections as $key => $section) {
            if (! is_array($section)) {
                continue;
            }

            $sections[$key] = $this->convertSection($section, $this->phaseOf((string) $key, $data['mode'] ?? null, $labels), $original[$key]);
        }

        $data['sections'] = $sections;

        return [
            'data' => PlanSchema::canonicalize($data),
            'report' => ['removed' => array_values($this->removed), 'changed' => array_values($this->changed)],
        ];
    }

    /**
     * The hidden set of the other mode is converted too, but never reported.
     *
     * @param  array<string, string>  $labels
     */
    private function phaseOf(string $key, mixed $mode, array $labels): ?string
    {
        if ($mode === 'single') {
            return $key === PlanSchema::SINGLE_KEY ? 'Whole build' : null;
        }

        return $labels[$key] ?? null;
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  array<string, mixed>  $original  as its own era has it
     * @return array<string, mixed>
     */
    private function convertSection(array $section, ?string $phase, array $original): array
    {
        if (is_array($section['items']['slots'] ?? null)) {
            foreach ($section['items']['slots'] as $slot => $item) {
                $section['items']['slots'][$slot] = is_array($item) ? $this->convertItem($item, $phase, $original['items']['slots'][$slot] ?? $item) : $item;
            }

            $section['items']['slots'] = array_filter($section['items']['slots'], static fn (mixed $item): bool => $item !== null);
        }

        if (is_array($section['items']['bodyRunes'] ?? null)) {
            $section['items']['bodyRunes'] = array_map(
                fn (mixed $rune): mixed => is_array($rune) && ! $this->keepReference($rune, 'rune', $phase) ? null : $rune,
                $section['items']['bodyRunes'],
            );
        }

        $allocation = $section['tree']['allocation'] ?? null;

        if (is_array($allocation) && is_array($allocation['jewels'] ?? null)) {
            $section['tree']['allocation']['jewels'] = $this->convertTreeJewels($allocation['jewels'], TreeAllocation::fromArray($allocation)->allocated, $phase, $original['tree']['allocation']['jewels']);
        }

        // They were those of the gear and the tree before.
        unset($section['gems']['attributes']);

        if (is_array($section['gems']['groups'] ?? null)) {
            foreach ($section['gems']['groups'] as $index => $group) {
                $gems = is_array($group['gems'] ?? null) ? $group['gems'] : [];
                $kept = array_filter($gems, fn (mixed $gem): bool => ! is_array($gem) || $this->keepReference($gem, 'gem', $phase));

                // What granted the skill does not grant the gem that takes its place, and the main one is a place among them all.
                if (array_key_first($kept) !== array_key_first($gems)) {
                    unset($section['gems']['groups'][$index]['source']);
                }

                if (count($kept) < count($gems)) {
                    unset($section['gems']['groups'][$index]['mainSkill'], $section['gems']['groups'][$index]['calcsMainSkill']);
                }

                $section['gems']['groups'][$index]['gems'] = array_map(fn (mixed $gem): mixed => $this->withinLimits($gem, $phase), array_values($kept));
            }
        }

        return $section;
    }

    /**
     * The jewels of a tree on the live data: their items converted as any other, the lines
     * they show with them. One the live data no longer allows stays on the tree as text.
     *
     * @param  array<array-key, mixed>  $jewels
     * @param  list<int>  $allocated
     * @param  array<array-key, mixed>  $original  as their own era has them
     * @return array<int, array<string, mixed>>
     */
    private function convertTreeJewels(array $jewels, array $allocated, ?string $phase, array $original): array
    {
        $edited = array_filter($jewels, static fn (mixed $jewel): bool => is_array($jewel) && is_array($jewel['item'] ?? null));

        foreach ($edited as $socket => $jewel) {
            $before = $original[$socket]['item'] ?? $jewel['item'];
            $item = $this->convertItem($jewel['item'], $phase, $before);

            if ($item === null) {
                unset($jewels[$socket]['item']);

                continue;
            }

            $jewels[$socket]['item'] = $item;

            if (is_array($jewel['mods'] ?? null)) {
                $jewels[$socket]['mods'] = TreeJewelText::updated(
                    array_values(array_filter($jewel['mods'], is_string(...))),
                    TreeJewelText::lines($before, $this->from->icons),
                    TreeJewelText::lines($item, $this->icons),
                );
            }
        }

        $savable = $this->jewelRules->savable($jewels, $allocated);

        foreach ($edited as $socket => $jewel) {
            if (! isset($savable[$socket]['item'])) {
                $name = is_string($jewel['name'] ?? null) && $jewel['name'] !== '' ? $jewel['name'] : 'Jewel';
                $this->change('item', $name, $name, "{$name}, as text only", $phase);
            }
        }

        return $savable;
    }

    /**
     * The gem without a level or quality the live game's gem does not reach, which would
     * block saving the copy; the report says what it lost.
     */
    private function withinLimits(mixed $gem, ?string $phase): mixed
    {
        if (! is_array($gem) || ! is_string($gem['id'] ?? null)) {
            return $gem;
        }

        $values = GemValues::canonical($gem);

        $problems = GemValues::problems($values, $this->icons->gemLimits($gem['id'], isset($values['corrupted'])));

        if ($problems === []) {
            return $gem;
        }

        $kept = GemValues::canonical(array_diff_key($values, $problems));
        $this->change('gem', $this->icons->resolveReference('gem', $gem['id'])['name'] ?? $gem['id'], GemValues::text($values), GemValues::text($kept) ?: 'no level or quality', $phase);

        return [...array_diff_key($gem, $values), ...$kept];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $original  as its own era has it
     * @return array<string, mixed>|null
     */
    private function convertItem(array $item, ?string $phase, array $original): ?array
    {
        $base = is_array($item['base'] ?? null) ? $item['base'] : null;

        // A unique under the live data's key, its id; a name once on
        // several bases ("Grand Spectrum, Ruby") the name with its base as an option.
        if (($base['type'] ?? null) === 'unique' && is_string($base['id'] ?? null)) {
            $key = $this->icons->uniqueId($base['id']);

            if (! $this->icons->knowsUnique($key) && str_contains($base['id'], ', ')) {
                [$name, $baseName] = explode(', ', $base['id'], 2);
                $key = $this->icons->uniqueId($name);
                $item['picks'] = ['base' => $this->icons->basesNamed($baseName)[0] ?? $baseName, ...(is_array($item['picks'] ?? null) ? $item['picks'] : [])];
            }

            $base = ['type' => 'unique', 'id' => $key];
            $item['base'] = $base;
        }

        if ($base !== null && ! $this->keepReference($base, 'item', $phase)) {
            return null;
        }

        // Which of the bases of one name it was, its era's data may not say.
        if (($base['type'] ?? null) === 'base' && ($original['base']['id'] ?? null) !== $base['id'] && ! isset($original['baseVariant']) && ($variants = $this->icons->baseVariants($base['id'])) !== []) {
            $name = $this->icons->baseName($base['id']) ?? $base['id'];
            $this->change('item', $name, $name, $name.': '.array_column($variants, 'label', 'id')[$base['id']], $phase);
        }

        $item['sockets'] = array_map(
            fn (mixed $socket): mixed => is_array($socket) && ! $this->keepReference($socket, 'rune', $phase) ? null : $socket,
            is_array($item['sockets'] ?? null) ? $item['sockets'] : [],
        );

        $original = is_array($item['stats'] ?? null) ? array_values($item['stats']) : [];
        $rarity = PlanItemSchema::rarityOf($base, $original, $item['rarity'] ?? null);
        $baseId = ($base['type'] ?? null) === 'base' && is_string($base['id'] ?? null) ? $base['id'] : null;
        $stats = [];

        foreach ($original as $stat) {
            $converted = is_array($stat) ? $this->convertMod($stat, $phase) : null;

            if ($converted === null) {
                continue;
            }

            if (! $this->fits($baseId, $rarity, [...$stats, $converted['stat']], PlanItemSchema::runeIds($item), ($item['corrupted'] ?? false) === true, is_int($item['itemLevel'] ?? null) ? $item['itemLevel'] : null, ($item['sanctified'] ?? false) === true)) {
                $this->drop('mod', is_string($stat['text'] ?? null) ? $stat['text'] : '', $phase);

                continue;
            }

            $stats[] = $converted['stat'];

            $change = $converted['change'];

            if ($change !== null) {
                $this->change('mod', $change['name'], $change['before'], $change['after'], $phase);
            }
        }

        $item['stats'] = $stats;
        $item['enchants'] = array_values(array_filter(array_map(
            fn (mixed $enchant): ?array => is_array($enchant) ? $this->convertEnchant($enchant, $phase) : null,
            is_array($item['enchants'] ?? null) ? $item['enchants'] : [],
        )));

        if (! isset($this->icons->enchants()->qualityTypes()[is_string($item['qualityType'] ?? null) ? $item['qualityType'] : ''])) {
            $item['qualityType'] = null;
        }

        $skill = is_string($item['grantedSkill'] ?? null) ? $item['grantedSkill'] : null;

        if ($skill !== null && $baseId !== null && ! in_array($skill, array_column($this->icons->skillChoices($baseId), 'gem'), true)) {
            unset($item['grantedSkill']);
            $this->drop('mod', 'Grants Skill: '.($this->icons->resolveReference('gem', $skill)['name'] ?? $this->from->icons->resolveReference('gem', $skill)['name'] ?? $skill), $phase);
        }

        $item['jewels'] = array_map(
            fn (mixed $jewel): ?array => is_array($jewel) ? $this->convertJewel($jewel, $phase) : null,
            is_array($item['jewels'] ?? null) ? array_values($item['jewels']) : [],
        );

        if (($base['type'] ?? null) === 'unique' && is_string($base['id'] ?? null)) {
            [$item['picks'], $item['uniqueMods']] = $this->convertUniqueMods($base['id'], $item, $phase);
        }

        return $item;
    }

    /**
     * An enchantment on the live data, its values within its live rolls; null where that
     * lacks it, or the passive an instilled one names.
     *
     * @param  array<array-key, mixed>  $enchant
     * @return array{id: string, values: list<int|float>}|null
     */
    private function convertEnchant(array $enchant, ?string $phase): ?array
    {
        $id = is_string($enchant['id'] ?? null) ? $enchant['id'] : '';
        $values = array_values(array_filter(is_array($enchant['values'] ?? null) ? $enchant['values'] : [], static fn (mixed $value): bool => is_int($value) || is_float($value)));
        $rolls = $this->icons->enchants()->record($id)['rolls'] ?? null;
        $instilled = in_array($id, EnchantCatalog::INSTILLED, true) && $values !== [];
        $skill = $instilled ? (int) $values[0] : 0;

        if ($rolls === null || count($values) !== count($rolls) || ($instilled && $this->icons->enchants()->passive($skill) === null)) {
            $this->drop('mod', $instilled ? 'Allocates '.($this->from->icons->enchants()->passive($skill) ?? $skill) : $id, $phase);

            return null;
        }

        // An instilled one's value is no roll.
        if ($instilled) {
            return ['id' => $id, 'values' => $values];
        }

        $converted = $this->converted($values, $this->from->icons->enchants()->record($id)['rolls'] ?? [], $rolls);

        if ($converted !== $values) {
            $this->change('mod', $id, implode(' / ', $values), implode(' / ', $converted), $phase);
        }

        return ['id' => $id, 'values' => $converted];
    }

    /**
     * @param  array<string, mixed>  $stat
     * @return array{stat: array<string, mixed>, change: array{name: string, before: string, after: string}|null}|null
     */
    private function convertMod(array $stat, ?string $phase): ?array
    {
        $modId = is_string($stat['modId'] ?? null) ? $stat['modId'] : null;
        $text = is_string($stat['text'] ?? null) ? $stat['text'] : '';

        if ($modId === null) {
            return ['stat' => $stat, 'change' => null];
        }

        $live = $this->mods->resolve($modId);

        if ($live === null) {
            $this->drop('mod', $text, $phase);

            return null;
        }

        $previous = $this->from->mods->resolve($modId);

        $same = static fn (array $mod): array => [$mod['stats'], $mod['rolls'], $mod['tier'], $mod['type'], $mod['families']];

        if ($previous === null || $same($previous) === $same($live)) {
            return ['stat' => $stat, 'change' => null];
        }

        $values = is_array($stat['values'] ?? null) ? array_values($stat['values']) : [];
        $snapshot = $this->mods->modSnapshot($modId, $this->clamp($values, $live['rolls']), '');

        // Only the range moved and the roll still fits it: show the ranges, not two equal lines.
        [$before, $after] = $text === $snapshot['text']
            ? [implode(' / ', $previous['stats']), implode(' / ', $live['stats'])]
            : [$text, $snapshot['text']];

        return ['stat' => [...$snapshot, ...ModMarks::of($stat)], 'change' => ['name' => $live['name'] ?: $modId, 'before' => $before, 'after' => $after]];
    }

    /**
     * Mods are added one at a time and kept only while the whole item still passes the
     * save-time rules, so a base or family conflict never blocks saving the copy.
     *
     * @param  list<array<string, mixed>>  $stats
     * @param  list<string>  $runes  the runes in its sockets, which give it tags
     */
    private function fits(?string $id, string $rarity, array $stats, array $runes = [], bool $corrupted = false, ?int $itemLevel = null, bool $sanctified = false): bool
    {
        if ($id === null) {
            return true;
        }

        return $this->mods->modErrors(
            $rarity,
            $stats,
            $this->icons->itemModDomain($id),
            $this->icons->itemTags($id),
            $this->icons->itemClass($id),
            $this->icons->augmentTags($id, $runes),
            $corrupted,
            $this->icons->itemImplicitRolls($id, $runes),
            $itemLevel,
            $id,
            $sanctified,
        ) === [];
    }

    /**
     * A jewel on the live data: gone with its base, its affixes kept while they still fit
     * it, as an item's are.
     *
     * @param  array<string, mixed>  $jewel
     * @return array<string, mixed>|null
     */
    private function convertJewel(array $jewel, ?string $phase): ?array
    {
        $base = is_array($jewel['base'] ?? null) ? $jewel['base'] : null;

        if ($base === null || ! is_string($base['id'] ?? null) || ! $this->keepReference($base, 'item', $phase)) {
            return null;
        }

        $converted = array_filter(array_map(
            fn (mixed $stat): ?array => is_array($stat) ? $this->convertMod($stat, $phase)['stat'] ?? null : null,
            is_array($jewel['stats'] ?? null) ? array_values($jewel['stats']) : [],
        ));
        // A mod that lets the jewel take one more goes on before those it makes room for.
        uasort($converted, fn (array $a, array $b): int => $this->raises($b) <=> $this->raises($a));
        $stats = [];

        foreach ($converted as $index => $stat) {
            $with = [...array_values($stats), $stat];

            if ($this->fits($base['id'], PlanItemSchema::rarityOf($base, $with, $jewel['rarity'] ?? null), $with, corrupted: ($jewel['corrupted'] ?? false) === true)) {
                $stats[$index] = $stat;
            } else {
                $this->drop('mod', is_string($jewel['stats'][$index]['text'] ?? null) ? $jewel['stats'][$index]['text'] : '', $phase);
            }
        }

        ksort($stats);

        return [...$jewel, 'stats' => array_values($stats)];
    }

    /**
     * Whether the mod lets its item take another ("+1 Prefix Modifier allowed").
     *
     * @param  array<string, mixed>  $stat
     */
    private function raises(array $stat): bool
    {
        return array_sum($this->mods->limitRaise((string) ($stat['modId'] ?? ''))) > 0;
    }

    /**
     * A unique's options and mods on its live definition: an option it no longer offers
     * goes to its default, a mod it no longer brings is dropped, a value the patch
     * put outside its roll is clamped.
     *
     * @param  array<string, mixed>  $item
     * @return array{0: array<string, string>, 1: list<array{id: string, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true}>}
     */
    private function convertUniqueMods(string $key, array $item, ?string $phase): array
    {
        $definition = $this->icons->uniqueDefinition($key, IconResolver::otherBase($item));

        if ($definition === null) {
            return [[], []];
        }

        $picks = UniquePicks::valid(is_array($item['picks'] ?? null) ? $item['picks'] : [], $definition);
        $live = self::uniqueRolls($this->icons, $this->icons->itemDefinition($item) ?? [], $picks);
        $previous = self::uniqueRolls($this->from->icons, $this->from->icons->itemDefinition($item) ?? [], $picks);

        $kept = [];

        foreach (is_array($item['uniqueMods'] ?? null) ? $item['uniqueMods'] : [] as $mod) {
            $id = is_array($mod) && is_string($mod['id'] ?? null) ? $mod['id'] : null;

            if ($id === null) {
                continue;
            }

            $rolls = $live[$id] ?? null;
            $values = is_array($mod['values'] ?? null) ? array_values($mod['values']) : [];

            if ($rolls === null || count($values) !== count($rolls)) {
                $this->drop('uniqueMod', $id, $phase);

                continue;
            }

            $clamped = $this->converted($values, $previous[$id] ?? [], $rolls);

            if ($clamped !== $values) {
                $this->change('uniqueMod', $id, implode(' / ', $values), implode(' / ', $clamped), $phase);
            }

            $kept[] = ['id' => $id, 'values' => $clamped, ...ModMarks::of($mod)];
        }

        return [$picks, $kept];
    }

    /**
     * The rolls of each mod a unique has at its options picked, by the mod's id: its
     * definition's range where that gives one, else the mod's own.
     *
     * @param  array<string, mixed>  $definition  empty for a unique the data lacks
     * @param  array<string, string>  $picks
     * @return array<string, list<array{min: int|float, max: int|float}>>
     */
    private static function uniqueRolls(IconResolver $icons, array $definition, array $picks): array
    {
        if ($definition === []) {
            return [];
        }

        $records = $icons->uniqueModRecords($definition);
        $rolls = [];

        foreach ([...UniqueCatalog::activeLines($definition, 'implicits', $picks), ...UniqueCatalog::activeLines($definition, 'explicits', $picks)] as $line) {
            if (! isset($line['id'], $records[$line['id']])) {
                continue;
            }

            $own = array_values($records[$line['id']]['rolls'] ?? []);
            $rolls[$line['id']] = array_map(static function (array $roll, int $index) use ($line): array {
                $range = $line['rolls'][$index] ?? [$roll['min'], $roll['max']];

                return ['min' => min($range), 'max' => max($range)];
            }, $own, array_keys($own));
        }

        return $rolls;
    }

    /**
     * @param  array<string, mixed>  $reference
     */
    private function keepReference(array $reference, string $kind, ?string $phase): bool
    {
        $type = is_string($reference['type'] ?? null) ? $reference['type'] : '';
        $id = is_string($reference['id'] ?? null) ? $reference['id'] : '';

        if ($this->icons->resolveReference($type, $id) !== null) {
            return true;
        }

        $this->drop($kind, (string) ($this->from->icons->resolveReference($type, $id)['name'] ?? $id), $phase);

        return false;
    }

    /**
     * Rolled values within their live rolls, but one already past its own range before: that
     * is a real item's own, no patch changed it.
     *
     * @param  list<mixed>  $values
     * @param  list<array{min: int|float, max: int|float, ...}>  $before
     * @param  list<array{min: int|float, max: int|float, ...}>  $rolls
     * @return list<int|float>
     */
    private function converted(array $values, array $before, array $rolls): array
    {
        $clamped = $this->clamp($values, $rolls);

        if (count($before) !== count($clamped)) {
            return $clamped;
        }

        return array_map(
            static fn (int|float $kept, mixed $value, array $roll): int|float => (is_int($value) || is_float($value)) && ($value < $roll['min'] || $value > $roll['max']) ? $value : $kept,
            $clamped,
            $values,
            $before,
        );
    }

    /**
     * A value that is not a number takes its roll's minimum, so every value stays
     * paired with its own roll.
     *
     * @param  list<mixed>  $values
     * @param  list<array{min: int|float, max: int|float}>  $rolls
     * @return list<int|float>
     */
    private function clamp(array $values, array $rolls): array
    {
        $clamped = [];

        foreach ($values as $index => $value) {
            $roll = $rolls[$index] ?? null;

            if (! is_int($value) && ! is_float($value)) {
                if ($roll !== null) {
                    $clamped[] = $roll['min'];
                }

                continue;
            }

            $clamped[] = $roll === null ? $value : max($roll['min'], min($roll['max'], $value));
        }

        return $clamped;
    }

    private function drop(string $kind, string $name, ?string $phase): void
    {
        if ($phase === null) {
            return;
        }

        $key = "{$kind}:{$name}";
        $this->removed[$key] ??= ['kind' => $kind, 'name' => $name, 'phases' => []];

        if (! in_array($phase, $this->removed[$key]['phases'], true)) {
            $this->removed[$key]['phases'][] = $phase;
        }
    }

    private function change(string $kind, string $name, string $before, string $after, ?string $phase): void
    {
        if ($phase === null) {
            return;
        }

        $key = "{$kind}:{$name}:{$before}:{$after}";
        $this->changed[$key] ??= ['kind' => $kind, 'name' => $name, 'before' => $before, 'after' => $after, 'phases' => []];

        if (! in_array($phase, $this->changed[$key]['phases'], true)) {
            $this->changed[$key]['phases'][] = $phase;
        }
    }
}
