<?php

declare(strict_types=1);

namespace App\Pob;

use RuntimeException;

/**
 * The code Path of Building shares a build as: URL-safe base64 of the zlib-compressed XML
 * (ImportTab.lua). The other way of {@see PobImport::decode}.
 */
final class PobExportCode
{
    public static function encode(string $xml): string
    {
        $compressed = gzcompress($xml, 9);

        if ($compressed === false) {
            throw new RuntimeException('The build could not be compressed.');
        }

        return strtr(base64_encode($compressed), '+/', '-_');
    }
}
