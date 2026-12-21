<?php

declare(strict_types=1);

namespace App\Pob;

/**
 * An item's base type read off its name lines, as both Path of Building and the game write
 * them: a normal item's name is its base (maybe after the word its quality puts ahead of
 * it), a magic item's name holds its base between its affixes' words, a rare or unique
 * item names its base on the line after its name.
 */
final readonly class ItemBaseNames
{
    /** Words the game puts ahead of a normal item's base type for its quality. */
    private const array QUALITY_PREFIXES = ['Superior ', 'Exceptional '];

    public function __construct(private IconResolver $icons) {}

    /**
     * The base type of an item of the rarity (PoB's or the game's, any case), given its name
     * and the line after it.
     */
    public function baseType(string $rarity, string $name, string $afterName): string
    {
        $rarity = strtoupper($rarity);

        if ($rarity === 'NORMAL') {
            return $this->withoutQualityPrefix($name);
        }

        if ($rarity === 'MAGIC') {
            return $this->icons->matchBaseType($name) ?? $name;
        }

        // A rare or unique names its base on the next line - unless that is already a
        // metadata line (contains ':'), in which case its name is matched instead.
        if ($afterName !== '' && ! str_contains($afterName, ':')) {
            return $afterName;
        }

        return $this->icons->matchBaseType($name) ?? $afterName;
    }

    /**
     * A normal item's base type without the word the game puts ahead of it for its quality
     * ("Superior Changeling Talisman"), kept as is when what follows isn't a known base.
     */
    private function withoutQualityPrefix(string $name): string
    {
        foreach (self::QUALITY_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                $base = trim(substr($name, strlen($prefix)));

                if ($this->icons->knowsBaseType($base)) {
                    return $base;
                }
            }
        }

        return $name;
    }
}
