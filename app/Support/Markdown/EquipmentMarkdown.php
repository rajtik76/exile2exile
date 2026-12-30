<?php

declare(strict_types=1);

namespace App\Support\Markdown;

use App\Pob\IconResolver;
use App\Support\Planner\ItemLines;
use App\Support\Planner\ModMarks;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\ShownItemLines;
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
        'charm4' => 'Charm 4',
        'charm5' => 'Charm 5',
        'charm6' => 'Charm 6',
        'arm1' => 'Transcendent arm 1',
        'arm2' => 'Transcendent arm 2',
        'leg1' => 'Transcendent leg 1',
        'leg2' => 'Transcendent leg 2',
        'coin1' => "Prospero's Coin 1",
        'coin2' => "Prospero's Coin 2",
    ];

    private const array PROP_LABELS = [
        'quality' => 'Quality',
        'armour' => 'Armour',
        'evasion' => 'Evasion',
        'energyShield' => 'Energy Shield',
        'block' => 'Block chance',
    ];

    public function __construct(private IconResolver $icons, private ReferenceText $references, private ItemLines $lines, private ShownItemLines $shown) {}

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
            $isUnique => implode(', ', array_filter([$baseName, $item['wornAs'] ?? $item['runeforgedBase'] ?? $item['picks']['base'] ?? $resolved['baseType'] ?? null])),
            default => implode(', ', array_filter([Str::squish($item['name']), $baseName])),
        };

        $lines = [
            ...$this->properties($item),
            ...array_map(static fn (string $line): string => "{$line} (enchantment)", $this->lines->enchants($item)),
            ...($isUnique ? $this->uniqueLines($item) : self::implicit($this->shown->implicits($item))),
            ...array_map(self::stat(...), $this->shown->stats($item), $item['stats']),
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

        foreach (['corrupted' => isset($item['twiceCorrupted']) ? 'Twice Corrupted' : 'Corrupted', 'sanctified' => 'Sanctified', 'mirrored' => 'Mirrored', 'foil' => 'Foil'] as $key => $label) {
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
    private function uniqueLines(array $item): array
    {
        $definition = $item['base'] === null ? null : $this->icons->uniqueDefinition($item['base']['id'], $item['wornAs'] ?? null);

        return [
            ...self::picked($definition, $item['picks']),
            ...self::implicit($this->shown->implicits($item)),
            ...$this->shown->uniqueExplicits($item),
        ];
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private static function implicit(array $lines): array
    {
        return array_map(static fn (string $line): string => "{$line} (implicit)", $lines);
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
     * @param  list<array{base: array{type: string, id: string}, rarity: string, name?: string, itemLevel?: int, corrupted?: true, twiceCorrupted?: true, untagged?: true, quality?: int, qualityType?: string, stats: list<array<string, mixed>>}|null>  $jewels
     * @return list<string>
     */
    private function jewels(array $jewels): array
    {
        return array_map(
            fn (array $jewel): string => implode(': ', array_filter([
                "Socketed jewel {$this->references->name($jewel['base'])} ({$jewel['rarity']}".(isset($jewel['corrupted']) ? (isset($jewel['twiceCorrupted']) ? ', twice corrupted' : ', corrupted') : '').')',
                implode('; ', array_map(self::stat(...), $this->shown->stats(PlanItemSchema::jewelAsItem($jewel)), $jewel['stats'])),
            ])),
            array_values(array_filter($jewels)),
        );
    }

    /**
     * A modifier's lines as the item shows them, its marks after them ("(fractured)").
     *
     * @param  array<string, mixed>  $stat
     */
    private static function stat(string $text, array $stat): string
    {
        $marks = array_keys(ModMarks::of($stat));

        return $text.($marks === [] ? '' : ' ('.implode(', ', $marks).')');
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
