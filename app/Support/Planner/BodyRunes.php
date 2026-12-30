<?php

declare(strict_types=1);

namespace App\Support\Planner;

/**
 * The runes tattooed on a character's body (Runic Meridians), one for each socket in the
 * game's order (`ChakraSlots`), null for an empty one.
 */
final class BodyRunes
{
    /** The sockets by Path of Building's names. */
    public const array POB_SLOTS = ['Helmet Rune #1', 'Body Armour Rune #1', 'Body Armour Rune #2', 'Gloves Rune #1', 'Boots Rune #1'];

    /**
     * @return list<array{type: 'rune', id: string}|null> empty without any
     */
    public static function canonical(mixed $runes): array
    {
        $kept = array_map(static function (int $socket) use ($runes): ?array {
            $id = $runes[$socket]['id'] ?? null;

            return is_string($id) && $id !== '' ? ['type' => 'rune', 'id' => $id] : null;
        }, array_keys(self::POB_SLOTS));

        return array_filter($kept) === [] ? [] : $kept;
    }
}
