<?php

declare(strict_types=1);

namespace App\Support\Markdown;

use App\Pob\GameData\EnchantCatalog;
use App\Pob\GameData\UniqueLines;
use App\Pob\IconResolver;
use App\Support\Planner\ModMarks;
use App\Support\Planner\PlanItemSchema;
use Illuminate\Support\Str;

/**
 * A phase's equipped items as Markdown: each slot's item with its properties, modifiers,
 * runes and jewels.
 */
final readonly class EquipmentMarkdown
{
    private const array SLOT_LABELS = [
        'weapon1' => 'Main hand',
        'weapon2' => 'Off hand',
        'weapon1swap' => 'Main hand (weapon set 2)',
        'weapon2swap' => 'Off hand (weapon set 2)',
        'weapon1set3' => 'Main hand (weapon set 3)',
        'weapon2set3' => 'Off hand (weapon set 3)',
        'body' => 'Body armour',
        'ring1' => 'Ring 1',
        'ring2' => 'Ring 2',
        'ring3' => 'Ring 3',
        'flask1' => 'Flask 1',
        'flask2' => 'Flask 2',
        'charm1' => 'Charm 1',
        'charm2' => 'Charm 2',
        'charm3' => 'Charm 3',
    ];

    private const array PROP_LABELS = [
        'quality' => 'Quality',
        'armour' => 'Armour',
        'evasion' => 'Evasion',
        'energyShield' => 'Energy Shield',
        'block' => 'Block chance',
    ];

    public function __construct(private IconResolver $icons, private ReferenceText $references, private RolledMods $rolledMods) {}

    /**
     * @param  array<string, array<string, mixed>>  $slots  see {@see PlanItemSchema::canonicalSlots()}
     */
    public function render(array $slots): string
    {
        $items = [];

        foreach ($slots as $slot => $item) {
            $items[] = $this->item(self::SLOT_LABELS[$slot] ?? ucfirst($slot), $item);
        }

        return implode("\n\n", $items);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function item(string $slot, array $item): string
    {
        $base = $item['base'];
        $resolved = $base === null ? null : $this->icons->resolveReference($base['type'], $base['id']);
        $baseName = $base === null ? null : $this->references->name($base);
        $isUnique = $item['rarity'] === 'unique';

        $title = match (true) {
            $isUnique => implode(', ', array_filter([$baseName, $item['wornAs'] ?? $item['picks']['base'] ?? $resolved['baseType'] ?? null])),
            default => implode(', ', array_filter([Str::squish($item['name']), $baseName])),
        };

        $lines = [
            ...$this->properties($item),
            ...array_map(static fn (string $line): string => "{$line} (enchantment)", $this->enchants($item)),
            ...($isUnique ? $this->uniqueLines($item, $resolved) : [
                ...array_map(static fn (string $line): string => "{$line} (implicit)", $this->baseImplicits($item, $resolved)),
            ]),
            ...array_map(self::stat(...), $item['stats']),
            ...$this->runes($item['sockets']),
            ...$this->jewels($item['jewels']),
        ];

        return implode("\n", [
            "#### {$slot}: ".($title === '' ? 'Any item' : $title)." ({$item['rarity']})",
            '',
            ...self::bullets($lines === [] ? ['No modifiers listed'] : $lines),
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function properties(array $item): array
    {
        $lines = $item['priority'] === null ? [] : ["Gearing priority: {$item['priority']}"];

        if ($item['itemLevel'] !== null) {
            $lines[] = "Item level: {$item['itemLevel']}";
        }

        foreach (self::PROP_LABELS as $key => $label) {
            if ($item['props'][$key] > 0) {
                $label = $key === 'quality' ? $this->icons->enchants()->qualityTypes()[$item['qualityType'] ?? '']['name'] ?? $label : $label;
                $lines[] = "{$label}: {$item['props'][$key]}".(in_array($key, ['quality', 'block'], true) ? '%' : '');
            }
        }

        foreach (['corrupted' => 'Corrupted', 'sanctified' => 'Sanctified', 'mirrored' => 'Mirrored', 'foil' => 'Foil'] as $key => $label) {
            if ($item[$key]) {
                $lines[] = $label;
            }
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function enchants(array $item): array
    {
        return array_merge([], ...array_map(function (array $enchant) use ($item): array {
            $record = $this->icons->enchants()->record($enchant['id']);

            if ($record === null) {
                return [];
            }

            return in_array($enchant['id'], EnchantCatalog::INSTILLED, true)
                ? ['Allocates '.($this->icons->enchants()->passive((int) ($enchant['values'][0] ?? 0)) ?? 'a notable')]
                : $this->rolledMods->lines(['id' => $enchant['id']], $record, $item);
        }, $item['enchants']));
    }

    /**
     * The implicits of the base, or of the row of its name the item is (a Two-Stone Ring of
     * its own resistances), at the values they rolled.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>|null  $resolved
     * @return list<string>
     */
    private function baseImplicits(array $item, ?array $resolved): array
    {
        ['ids' => $ids, 'records' => $records] = $item['base'] === null || $item['base']['type'] !== 'base'
            ? ['ids' => [], 'records' => []]
            : $this->icons->baseImplicits($item['base']['id'], $item['baseVariant']);

        if ($ids === [] || array_diff_key(array_flip($ids), $records) !== []) {
            return $resolved['implicits'] ?? [];
        }

        return array_merge([], ...array_map(
            fn (string $id): array => $this->rolledMods->lines(['id' => $id], $records[$id], $item),
            $ids,
        ));
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>|null  $resolved
     * @return list<string>
     */
    private function uniqueLines(array $item, ?array $resolved): array
    {
        $modLines = fn (array $line, array $mod): array => $this->rolledMods->lines($line, $mod, $item);
        $definition = $resolved === null ? null : $this->icons->uniqueDefinition($resolved['id'], $item['wornAs'] ?? null);
        [$mods, $gems] = [$resolved['uniqueMods'] ?? [], $resolved['gems'] ?? []];

        return [
            ...self::picked($definition, $item['picks']),
            ...array_map(
                static fn (string $line): string => "{$line} (implicit)",
                UniqueLines::text($definition, $mods, $gems, 'implicits', $item['picks'], $modLines),
            ),
            ...UniqueLines::text($definition, $mods, $gems, 'explicits', $item['picks'], $modLines),
        ];
    }

    /**
     * The options the author picked, each choice its first where they picked none. The base
     * is in the item's title already.
     *
     * @param  array<string, mixed>|null  $definition
     * @param  array<string, string>  $picks
     * @return list<string>
     */
    private static function picked(?array $definition, array $picks): array
    {
        $lines = [];

        foreach ($definition['choices'] ?? [] as $choice) {
            $labels = array_column($choice['options'], 'label', 'id');

            if ($choice['id'] !== 'base' && $labels !== []) {
                $lines[] = "{$choice['label']}: ".($labels[$picks[$choice['id']] ?? ''] ?? reset($labels));
            }
        }

        return $lines;
    }

    /**
     * @param  list<array{type: string, id: string}|null>  $sockets
     * @return list<string>
     */
    private function runes(array $sockets): array
    {
        if ($sockets === []) {
            return [];
        }

        return ['Sockets: '.implode(', ', array_map(
            fn (?array $rune): string => $rune === null ? 'empty' : $this->references->name($rune),
            $sockets,
        ))];
    }

    /**
     * @param  list<array{base: array{type: string, id: string}, rarity: string, corrupted?: true, stats: list<array<string, mixed>>}|null>  $jewels
     * @return list<string>
     */
    private function jewels(array $jewels): array
    {
        return array_map(
            fn (array $jewel): string => implode(': ', array_filter([
                "Socketed jewel {$this->references->name($jewel['base'])} ({$jewel['rarity']}".(isset($jewel['corrupted']) ? ', corrupted' : '').')',
                implode('; ', array_map(self::stat(...), $jewel['stats'])),
            ])),
            array_values(array_filter($jewels)),
        );
    }

    /**
     * A modifier's line, its marks after it ("(fractured)").
     *
     * @param  array<string, mixed>  $stat
     */
    private static function stat(array $stat): string
    {
        $marks = array_keys(ModMarks::of($stat));

        return $stat['text'].($marks === [] ? '' : ' ('.implode(', ', $marks).')');
    }

    /**
     * @param  array<array-key, string>  $lines
     * @return list<string>
     */
    public static function bullets(array $lines): array
    {
        return array_map(static fn (string $line): string => '- '.Str::squish($line), array_values(array_filter($lines, static fn (string $line): bool => trim($line) !== '')));
    }
}
