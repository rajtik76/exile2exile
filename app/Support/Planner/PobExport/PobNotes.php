<?php

declare(strict_types=1);

namespace App\Support\Planner\PobExport;

use App\Support\Markdown\ReferenceText;
use App\Support\Planner\PobPlanMapper;
use App\Tree\TreeAllocation;
use App\Tree\TreeSnapshot;
use App\Tree\TreeSummaryBuilder;
use Illuminate\Support\Str;

/**
 * What a guide says and Path of Building has no field for, as the text of its Notes: the
 * title and description, and of each phase its character level, the author's notes, the
 * gearing order and the order of the notables.
 */
final readonly class PobNotes
{
    public function __construct(private ReferenceText $references, private TreeSummaryBuilder $trees) {}

    /**
     * @param  array<string, mixed>  $data  a canonical plan
     * @param  array<string, ?string>  $phases  each section's name, null for a plan without phases
     */
    public function of(string $title, array $data, array $phases): string
    {
        $blocks = [Str::squish($title), $this->references->prose($data['description'])];

        foreach ($phases as $key => $label) {
            $phase = array_filter($this->phase($data['sections'][$key], $data['build'], $label !== null));

            if ($phase !== []) {
                array_push($blocks, $label === null ? '' : "=== {$label} ===", ...$phase);
            }
        }

        return implode("\n\n", array_filter($blocks, static fn (string $block): bool => $block !== ''));
    }

    /**
     * @param  array<string, mixed>  $section
     * @param  array{className: ?string, ascendId: ?string}  $build
     * @return list<string>
     */
    private function phase(array $section, array $build, bool $withLevel): array
    {
        $level = $section['gems']['characterLevel'];

        return [
            $withLevel && $level !== null ? "Character level: {$level}" : '',
            $this->notes('Items', $section['items']['notes']),
            self::numbered('Gearing order', $this->gearingOrder($section['items']['slots'])),
            $this->notes('Gems', $section['gems']['notes']),
            $this->notes('Passive tree', $section['tree']['notes']),
            self::numbered('Order of notables', $this->notables($section['tree'], $build)),
        ];
    }

    private function notes(string $title, string $notes): string
    {
        $notes = $this->references->prose($notes);

        return $notes === '' ? '' : "{$title}:\n{$notes}";
    }

    /**
     * @param  array<string, array<string, mixed>>  $slots
     * @return list<string>
     */
    private function gearingOrder(array $slots): array
    {
        $ordered = array_filter($slots, static fn (array $item): bool => $item['priority'] !== null);
        uasort($ordered, static fn (array $a, array $b): int => $a['priority'] <=> $b['priority']);
        $labels = array_flip(PobPlanMapper::SLOT_MAP);
        $lines = [];

        foreach ($ordered as $slot => $item) {
            $name = Str::squish($item['name']) ?: ($item['base'] === null ? 'any item' : $this->references->name($item['base']));
            $lines[] = "{$labels[$slot]}: {$name}";
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $tree
     * @param  array{className: ?string, ascendId: ?string}  $build
     * @return list<string>
     */
    private function notables(array $tree, array $build): array
    {
        if ($tree['notablePriority'] === []) {
            return [];
        }

        $snapshot = new TreeSnapshot((string) $build['className'], $build['ascendId'], TreeAllocation::fromArray($tree['allocation']));
        $summary = $this->trees->build($snapshot);
        $names = array_column([...$summary->keystones, ...$summary->notables, ...$this->trees->ascendancyPassives($snapshot)], 'name', 'id');

        return array_values(array_intersect_key(array_replace(array_flip($tree['notablePriority']), $names), array_flip($tree['notablePriority']), $names));
    }

    /**
     * @param  list<string>  $lines
     */
    private static function numbered(string $title, array $lines): string
    {
        return $lines === [] ? '' : "{$title}:\n".implode("\n", array_map(
            static fn (int $index, string $line): string => ($index + 1).". {$line}",
            array_keys($lines),
            $lines,
        ));
    }
}
