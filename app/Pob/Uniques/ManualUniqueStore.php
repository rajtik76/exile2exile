<?php

declare(strict_types=1);

namespace App\Pob\Uniques;

use App\Pob\GameData\UniqueCatalog;
use Illuminate\Support\Facades\File;

/**
 * The hand-kept unique list (poe.pob_uniques.manual_path): uniques Path of Building
 * has no entry for yet. Entries take the shape and ids of {@see PobUniqueStore}'s
 * snapshot, and {@see UniqueCatalog} uses one only while PoB has none under its id.
 */
final readonly class ManualUniqueStore
{
    public function __construct(private ?string $path = null) {}

    /**
     * The hand-kept unique definitions keyed by unique name, none when the file is absent.
     *
     * @return array<string, array<string, mixed>>
     */
    public function read(): array
    {
        $path = $this->path();

        if (! File::exists($path)) {
            return [];
        }

        /** @var array<string, array<string, mixed>> $uniques */
        $uniques = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);

        return $uniques;
    }

    /** Changes with the list, for the cache keys of what is derived from it. */
    public function fingerprint(): string
    {
        return File::exists($this->path()) ? (string) File::hash($this->path()) : '';
    }

    private function path(): string
    {
        return $this->path ?? config()->string('poe.pob_uniques.manual_path');
    }
}
