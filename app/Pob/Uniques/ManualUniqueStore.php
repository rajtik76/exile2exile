<?php

declare(strict_types=1);

namespace App\Pob\Uniques;

use App\Pob\GameData\UniqueCatalog;
use Illuminate\Support\Facades\File;

/**
 * The hand-kept unique list (poe.pob_uniques.manual_path): uniques Path of Building
 * has no entry for yet, or a wrong one. Entries take the shape and ids of
 * {@see PobUniqueStore}'s snapshot, and {@see UniqueCatalog} lays them over it, an entry
 * here replacing PoB's under the same id.
 */
final readonly class ManualUniqueStore
{
    public function __construct(private ?string $path = null) {}

    /**
     * The hand-kept uniques keyed by id, none when the file is absent.
     *
     * @return array<string, array{name: string, base: string, league: ?string, variants?: ?array<string, mixed>, lines?: list<array{text: string, implicit: bool, variants?: list<int>, versions?: list<int>, groups?: list<int>}>}>
     */
    public function read(): array
    {
        $path = $this->path ?? config()->string('poe.pob_uniques.manual_path');

        if (! File::exists($path)) {
            return [];
        }

        /** @var array<string, array{name: string, base: string, league: ?string, variants?: ?array<string, mixed>, lines?: list<array{text: string, implicit: bool, variants?: list<int>, versions?: list<int>, groups?: list<int>}>}> $uniques */
        $uniques = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);

        return $uniques;
    }
}
