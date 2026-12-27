<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * A unique pair of gloves as a Martial Artist with Way of the Stonefist wears it: on Fists
 * of Stone (or its Runeforged one), each of its mods the transformed one in its place. The
 * server-side mirror of item-core's `itemDefinition`.
 */
final readonly class TransformedGloves
{
    public function __construct(private ItemCatalog $items, private UniqueModCatalog $mods) {}

    /**
     * Whether a unique can be worn as an item of the base: gloves on a base gloves turn into.
     *
     * @param  array<string, mixed>  $definition
     */
    public function fits(array $definition, ?string $base): bool
    {
        return $base !== null
            && $this->items->isTransformed($base)
            && $this->items->itemClass(is_string($definition['base'] ?? null) ? $definition['base'] : null) === $this->items->itemClass($base);
    }

    /**
     * The definition on the base: the base's implicits, each explicit's transformed mod at its
     * own ranges, the sockets and choices kept. A line without a transformed mod stays.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function definition(array $definition, string $base): array
    {
        $twins = $this->mods->transformed();

        $definition['base'] = $base;
        $definition['implicits'] = array_map(static fn (string $id): array => ['id' => $id], $this->items->tooltipItem($base)['implicits'] ?? []);
        $definition['explicits'] = array_map(static function (array $line) use ($twins): array {
            $twin = $twins[$line['id'] ?? ''] ?? null;

            return $twin === null ? $line : ['id' => $twin, ...(isset($line['when']) ? ['when' => $line['when']] : [])];
        }, $definition['explicits']);

        foreach ($definition['choices'] ?? [] as $c => $choice) {
            foreach (array_keys($choice['options']) as $o) {
                // An option may name a base of its own, which the item is not on now.
                unset($definition['choices'][$c]['options'][$o]['base'], $definition['choices'][$c]['options'][$o]['baseVariant']);
            }
        }

        unset($definition['baseVariant']);

        return $definition;
    }

    /**
     * What a page needs to draw the unique as worn: the bases it turns into, and the mods it
     * has there. Empty for any unique but gloves.
     *
     * @param  array<string, mixed>|null  $definition
     * @return array{bases: list<string>, mods: list<string>}
     */
    public function of(?array $definition): array
    {
        $bases = $definition === null ? [] : $this->items->transformedBases($this->items->itemClass($definition['base']));

        return [
            'bases' => $bases,
            'mods' => array_values(array_unique(array_merge([], ...array_map(fn (string $base): array => UniqueModCatalog::idsOf($this->definition($definition ?? [], $base)), $bases)))),
        ];
    }
}
