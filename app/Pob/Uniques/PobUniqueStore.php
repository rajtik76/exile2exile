<?php

declare(strict_types=1);

namespace App\Pob\Uniques;

use App\Pob\GameData\UniqueCatalog;
use App\Services\GameDataReleases;
use Illuminate\Support\Facades\File;

/**
 * The on-disk store for synced PoB unique mods, deliberately outside
 * storage/game-data/releases and its `current` symlink: a GGPK patch swap must
 * never touch this, since unique mods update on their own daily cadence, not the patch
 * cycle. Same persistent volume, sibling directory.
 *
 * Layout (under poe.pob_uniques.storage_path, storage/game-data/pob-uniques by default):
 *
 *   current.json          the live snapshot, written atomically (temp file + rename)
 */
final readonly class PobUniqueStore
{
    public function __construct(private ?string $directory = null) {}

    /**
     * The live snapshot's file, also read by {@see GameDataReleases} to freeze it
     * alongside the release of a game era that is ending.
     */
    public function path(): string
    {
        return rtrim($this->directory ?? config()->string('poe.pob_uniques.storage_path'), '/').'/current.json';
    }

    /**
     * Write the synced snapshot atomically: a torn/partial write must never be visible to
     * a concurrent reader, so the payload lands in a temp file first and rename(2) swaps it
     * into place in one step - the same idiom {@see GameDataReleases} uses
     * for the release `current` symlink.
     *
     * Entries are the uniques' definitions ({@see PobUniqueDefinitionParser}),
     * keyed by the unique's name as PoB gives it ({@see UniqueCatalog} keys them as the game
     * shows them).
     *
     * @param  array<string, array<string, mixed>>  $uniques  the definitions, keyed by unique name
     */
    public function write(array $uniques, string $sourceRef): void
    {
        $path = $this->path();
        File::ensureDirectoryExists(dirname($path));

        $payload = [
            'syncedAt' => now()->toIso8601String(),
            'sourceRef' => $sourceRef,
            'uniques' => $uniques,
        ];

        $tempPath = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        File::put($tempPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        rename($tempPath, $path);
    }

    /**
     * The live snapshot, or null before the first successful sync.
     *
     * @return array{syncedAt: string, sourceRef: string, uniques: array<string, array<string, mixed>>}|null
     */
    public function read(): ?array
    {
        $path = $this->path();

        if (! File::exists($path)) {
            return null;
        }

        /** @var array{syncedAt: string, sourceRef: string, uniques: array<string, array<string, mixed>>}|null $decoded */
        $decoded = json_decode(File::get($path), true);

        return $decoded;
    }

    /** Changes with every sync, for the cache keys of what is derived from the snapshot. */
    public function fingerprint(): string
    {
        return File::exists($this->path()) ? (string) File::hash($this->path()) : '';
    }
}
