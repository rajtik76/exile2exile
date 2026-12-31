<?php

declare(strict_types=1);

namespace App\Support\Planner\Matching;

use App\Pob\GameData\EnchantCatalog;

/**
 * Reads an item's enchantments off its text lines: an instilled notable ("Allocates
 * Doomsayer") and a corruption's mod at its raw values. Several corruptions may be worded
 * alike: one that goes on the item comes first, then one that has the line in its range.
 */
final readonly class EnchantMatcher
{
    /** The upgraded corruptions of jewels, which the data has weighing on any item. */
    private const string JEWEL_CORRUPTION = 'CorruptionUpgradeJewel';

    public function __construct(private EnchantCatalog $enchants, private UniqueModMatcher $mods) {}

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $tags  the tags of the item's base
     * @return array{enchants: list<array{id: string, values: list<int|float>}>, unmatched: list<string>}
     */
    public function match(array $lines, array $tags): array
    {
        $enchants = [];
        $unmatched = [];
        $instilled = 0;

        foreach ($lines as $line) {
            $skill = preg_match('/^Allocates (.+)$/', $line, $match) === 1 ? $this->enchants->passiveSkill($match[1]) : null;
            $instilledId = EnchantCatalog::INSTILLED[$instilled] ?? null;

            if ($skill !== null && $instilledId !== null && $this->enchants->record($instilledId) !== null) {
                $enchants[] = ['id' => $instilledId, 'values' => [$skill]];
                $instilled++;

                continue;
            }

            $corruption = $skill === null ? $this->corruption($line, $tags) : null;

            if ($corruption === null || in_array($corruption['id'], array_column($enchants, 'id'), true)) {
                $unmatched[] = $line;
            } else {
                $enchants[] = $corruption;
            }
        }

        return ['enchants' => $enchants, 'unmatched' => $unmatched];
    }

    /**
     * @param  list<string>  $tags
     * @return array{id: string, values: list<int|float>}|null
     */
    private function corruption(string $line, array $tags): ?array
    {
        $template = ModLineText::template($line);
        $best = null;

        foreach ($this->enchants->corruptions() as $id => $record) {
            if ((str_starts_with($id, self::JEWEL_CORRUPTION) && ! in_array('jewel', $tags, true)) || ModLineText::template(implode("\n", $record['stats'])) !== $template) {
                continue;
            }

            $mod = $this->mods->implicits([$id], [$id => $record], [$line])[0] ?? null;

            if ($mod === null) {
                continue;
            }

            $rank = (self::goesOn($record, $tags) ? 4 : 0)
                + (self::inRange($mod['values'], $record['rolls']) ? 2 : 0)
                + (self::weighsOn($record, $tags) ? 1 : 0);

            if ($best === null || $rank > $best['rank']) {
                $best = ['rank' => $rank, 'mod' => $mod];
            }
        }

        return $best['mod'] ?? null;
    }

    /**
     * @param  list<int|float>  $values
     * @param  list<array{min: int|float, max: int|float, ...}>  $rolls
     */
    private static function inRange(array $values, array $rolls): bool
    {
        return array_all($rolls, static fn (array $roll, int $index): bool => $values[$index] >= min($roll['min'], $roll['max']) && $values[$index] <= max($roll['min'], $roll['max']));
    }

    /**
     * Whether the corruption goes on an item of the tags, as mod-extractor's `canCorrupt` has
     * it: one that weighs nothing anywhere (only currency puts it on) goes on an item with a
     * tag it names, or on any where it names none.
     *
     * @param  array<string, mixed>  $record
     * @param  list<string>  $tags
     */
    private static function goesOn(array $record, array $tags): bool
    {
        $weights = $record['spawnWeights'] ?? [];

        if (array_any($weights, static fn (array $weight): bool => $weight['weight'] > 0)) {
            return self::weighsOn($record, $tags);
        }

        $named = array_diff(array_column($weights, 'tag'), ['default']);

        return $named === [] || array_intersect($named, $tags) !== [];
    }

    /**
     * @param  array<string, mixed>  $record
     * @param  list<string>  $tags
     */
    private static function weighsOn(array $record, array $tags): bool
    {
        $weight = array_find($record['spawnWeights'] ?? [], static fn (array $weight): bool => $weight['tag'] === 'default' || in_array($weight['tag'], $tags, true));

        return ($weight['weight'] ?? 0) > 0;
    }
}
