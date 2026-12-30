<?php

declare(strict_types=1);

namespace App\Pob;

use Illuminate\Support\Str;

/**
 * A name of the game's as Path of Building has it in its data, which has no diacritics
 * ("Legacy of Mjolner", "Oisin's Oath").
 */
final class PobName
{
    public static function of(string $name): string
    {
        return Str::ascii($name);
    }

    /**
     * The name among those of the game that is meant, as the game or as Path of Building
     * writes it; null for none.
     *
     * @param  iterable<string>  $names
     */
    public static function find(string $written, iterable $names): ?string
    {
        $found = null;

        foreach ($names as $name) {
            if ($name === $written) {
                return $name;
            }

            $found ??= self::of($name) === $written ? $name : null;
        }

        return $found;
    }
}
