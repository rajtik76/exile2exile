<?php

declare(strict_types=1);

namespace App\Pob;

/**
 * A path of the game's metadata as Path of Building writes it.
 */
final class MetadataPath
{
    /**
     * PoB paths are inconsistent (.../Gem/... vs .../Gems/...); the final
     * segment is the stable identifier we match on.
     */
    public static function lastSegment(string $id): string
    {
        $segments = explode('/', $id);

        return end($segments) ?: $id;
    }
}
