<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * A unique on another base than its definition's: the one runeforging turned its own into,
 * or another of the same name. It has that base's implicits in place of its own base's.
 */
final readonly class OtherBases
{
    /** What the name of a base starts with once runeforged. */
    private const array RUNEFORGED = ['Runeforged', 'Runemastered', "Runefather's"];

    public function __construct(private ItemCatalog $items) {}

    /**
     * The bases runeforging turns a base into: "Runemastered Viper Cap" of a Viper Cap.
     *
     * @return list<string>
     */
    public function runeforgedOf(?string $base): array
    {
        $name = $this->items->name($base);

        return $name === null ? [] : array_merge([], ...array_map(fn (string $prefix): array => $this->items->basesNamed("{$prefix} {$name}"), self::RUNEFORGED));
    }

    /**
     * The bases a unique of the definition may be on beside its own.
     *
     * @param  array<string, mixed>|null  $definition
     * @return list<string>
     */
    public function of(?array $definition): array
    {
        $base = is_string($definition['base'] ?? null) ? $definition['base'] : null;

        return $base === null ? [] : array_values(array_diff([...$this->items->basesNamed($this->items->name($base)), ...$this->runeforgedOf($base)], [$base]));
    }

    /**
     * The definition on one of them, its base's implicits first, as the game shows them.
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function definition(array $definition, string $base): array
    {
        $before = $this->implicits($definition['base']);
        $kept = array_filter($definition['implicits'] ?? [], static fn (array $line): bool => ! in_array($line['id'] ?? null, $before, true));
        $definition['base'] = $base;
        $definition['implicits'] = [...array_map(static fn (string $id): array => ['id' => $id], $this->implicits($base)), ...array_values($kept)];

        return $definition;
    }

    /** @return list<string> */
    private function implicits(string $base): array
    {
        return $this->items->tooltipItem($base)['implicits'] ?? [];
    }
}
