<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\GameData\EnchantCatalog;
use App\Pob\GameData\UniqueLines;
use App\Pob\IconResolver;
use App\Support\Markdown\RolledMods;
use Closure;

/**
 * The lines of a planned item the plan keeps as mod ids: its enchantments, its implicits and
 * a unique's own modifiers, at the values it stores. What an item keeps as text is its `stats`.
 *
 * Each takes a `$word` that words a mod's line another way, given the line, the mod's record
 * and its id.
 *
 * @phpstan-type Word Closure(string, array<string, mixed>, string): string
 */
final readonly class ItemLines
{
    public function __construct(private IconResolver $icons, private RolledMods $rolled) {}

    /**
     * @param  array<string, mixed>  $item
     * @param  Word|null  $word
     * @return list<string>
     */
    public function enchants(array $item, ?Closure $word = null): array
    {
        return array_merge([], ...array_map(function (array $enchant) use ($item, $word): array {
            $record = $this->icons->enchants()->record($enchant['id']);

            if ($record === null) {
                return [];
            }

            return in_array($enchant['id'], EnchantCatalog::INSTILLED, true)
                ? ['Allocates '.($this->icons->enchants()->passive((int) ($enchant['values'][0] ?? 0)) ?? 'a notable')]
                : $this->modLines(['id' => $enchant['id']], $record, $item, $word);
        }, $item['enchants']));
    }

    /**
     * The implicits of a unique, or of a base or the row of its name the item is (a Two-Stone
     * Ring of its own resistances).
     *
     * @param  array<string, mixed>  $item
     * @param  Word|null  $word
     * @return list<string>
     */
    public function implicits(array $item, ?Closure $word = null): array
    {
        if ($item['base'] === null) {
            return [];
        }

        if ($item['base']['type'] === 'unique') {
            return $this->uniqueLines($item, 'implicits', $word);
        }

        ['ids' => $ids, 'records' => $records] = $this->icons->baseImplicits($item['base']['id'], $item['baseVariant']);

        // A row of the name with none of its own, where the name's first has some.
        if ($ids === [] && $item['baseVariant'] !== null) {
            return [];
        }

        if ($ids === [] || array_diff_key(array_flip($ids), $records) !== []) {
            return $this->icons->resolveReference('base', $item['base']['id'])['implicits'] ?? [];
        }

        return array_merge([], ...array_map(fn (string $id): array => $this->modLines(['id' => $id], $records[$id], $item, $word), $ids));
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  Word|null  $word
     * @return list<string>
     */
    public function uniqueExplicits(array $item, ?Closure $word = null): array
    {
        return ($item['base']['type'] ?? null) === 'unique' ? $this->uniqueLines($item, 'explicits', $word) : [];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  'implicits'|'explicits'  $kind
     * @param  Word|null  $word
     * @return list<string>
     */
    private function uniqueLines(array $item, string $kind, ?Closure $word): array
    {
        $unique = $this->icons->resolveReference('unique', $item['base']['id']);
        $definition = $unique === null ? null : $this->icons->itemDefinition($item);

        return UniqueLines::text(
            $definition,
            $definition === null ? [] : $this->icons->uniqueModRecords($definition),
            $unique['gems'] ?? [],
            $kind,
            $item['picks'],
            fn (array $line, array $mod): array => $this->modLines($line, $mod, $item, $word),
            $item['absentLines'] ?? [],
        );
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $mod
     * @param  array<string, mixed>  $item
     * @param  Word|null  $word
     * @return list<string>
     */
    private function modLines(array $line, array $mod, array $item, ?Closure $word): array
    {
        // A shown line with a range in it leaves the roll to the item.
        $isRolled = preg_match('/\(-?[\d.]+-[\d.]+\)/', $line['shown'] ?? '(0-1)') === 1;
        $lines = ! $isRolled ? explode("\n", $line['shown']) : $this->rolled->lines($line, $mod, $item);

        return $word === null ? $lines : array_map(static fn (string $text): string => $word($text, $mod, (string) $line['id']), $lines);
    }
}
