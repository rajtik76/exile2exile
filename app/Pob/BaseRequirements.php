<?php

declare(strict_types=1);

namespace App\Pob;

/**
 * The attributes an item's "Requires:" line asks for ("Level 65, 72 Dex"), which tell apart
 * bases that share a name.
 */
final class BaseRequirements
{
    /**
     * @return array{str: int, dex: int, int: int}|null null for an item without the line
     */
    public static function of(?string $line): ?array
    {
        if ($line === null) {
            return null;
        }

        $attribute = static fn (string $name): int => preg_match("/(\d+) {$name}\b/", $line, $match) === 1 ? (int) $match[1] : 0;

        return ['str' => $attribute('Str'), 'dex' => $attribute('Dex'), 'int' => $attribute('Int')];
    }
}
