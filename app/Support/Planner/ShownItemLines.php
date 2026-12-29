<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Support\Planner\Matching\ModMagnitudes;

/**
 * The lines of a planned item as the item shows them: its rolls raised by its own modifiers
 * of modifiers and its Catalyst, which {@see ItemLines} gives as rolled.
 */
final readonly class ShownItemLines
{
    public function __construct(private IconResolver $icons, private ModCatalogue $mods, private ItemLines $lines) {}

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    public function implicits(array $item): array
    {
        return $this->lines->implicits($item, self::raisedBy($this->magnitudes($item), isImplicit: true));
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    public function uniqueExplicits(array $item): array
    {
        return $this->lines->uniqueExplicits($item, self::raisedBy($this->magnitudes($item), isImplicit: false));
    }

    /**
     * The text of each modifier the item, or a jewel in one, keeps as text.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    public function stats(array $item): array
    {
        $raised = $this->magnitudes($item);

        return array_map(function (array $stat) use ($raised): string {
            $mod = $stat['modId'] === null || $raised->isNone() ? null : $this->mods->resolve($stat['modId']);

            return $mod === null ? $stat['text'] : implode("\n", array_map(
                static fn (string $line): string => $raised->raisedLine($line, ['rolls' => $mod['rawRolls'] ?? $mod['rolls']] + $mod),
                explode("\n", $stat['text']),
            ));
        }, array_values($item['stats']));
    }

    /**
     * Whether anything raises the item's modifiers above their rolls.
     *
     * @param  array<string, mixed>  $item
     */
    public function isRaised(array $item): bool
    {
        return ! $this->magnitudes($item)->isNone();
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function magnitudes(array $item): ModMagnitudes
    {
        $isUnique = ($item['base']['type'] ?? null) === 'unique';
        $definition = $this->icons->itemDefinition($item);
        $lines = array_merge([], ...array_map(static fn (array $stat): array => explode("\n", $stat['text']), $item['stats']));

        return ModMagnitudes::of(
            $isUnique ? [...$lines, ...$this->lines->uniqueExplicits($item)] : $lines,
            [...($definition === null ? [] : $this->icons->uniqueModRecords($definition)), ...$this->mods->raising()],
            $this->icons->enchants()->qualityTypes()[$item['qualityType'] ?? ''] ?? null,
            $item['props']['quality'] ?? 0,
        );
    }

    /**
     * @return \Closure(string, array<string, mixed>, string): string
     */
    private static function raisedBy(ModMagnitudes $raised, bool $isImplicit): \Closure
    {
        return static fn (string $line, array $mod, string $id): string => $raised->raisedLine($line, $mod, $isImplicit);
    }
}
