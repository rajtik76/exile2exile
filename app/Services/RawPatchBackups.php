<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\GameEra;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * The raw GGG files of past patches, kept because GGG removes them from its servers: what
 * the toolkit learns to extract later can then still be extracted from them.
 *
 * Under the game-data root, next to the releases:
 *
 *   cache/<version>/   the extractor's download cache, which it prunes itself
 *   raw/<version>/     the backup of a patch, written by tools/poe-data-extract/raw-backup.mjs.
 *                      One without its manifest.json is unfinished and does not count
 */
class RawPatchBackups
{
    private const string MANIFEST = 'manifest.json';

    /** A new patch waits for a running backup, as they share one worker. */
    private const int TIMEOUT_SECONDS = 600;

    /** How long an unfinished backup may sit untouched before it counts as abandoned. */
    private const int STALE_HOURS = 24;

    public function __construct(private readonly GameEra $eras) {}

    public function root(): string
    {
        return $this->dataRoot().'/raw';
    }

    public function path(string $version): string
    {
        return $this->root()."/{$version}";
    }

    /**
     * What tells the extractor where its cache and the backups are.
     *
     * @return array{GGPK_CACHE_DIR: string, GGPK_RAW_DIR: string}
     */
    public function environment(): array
    {
        return [
            'GGPK_CACHE_DIR' => $this->dataRoot().'/cache',
            'GGPK_RAW_DIR' => $this->root(),
        ];
    }

    /**
     * The backed up patch versions.
     *
     * @return list<string> oldest first
     */
    public function versions(): array
    {
        $versions = array_values(array_filter(
            $this->directories(),
            fn (string $version): bool => is_file($this->path($version).'/'.self::MANIFEST),
        ));

        usort($versions, strnatcmp(...));

        return $versions;
    }

    /**
     * Back up the raw files of a patch whose extraction finished, or bring its backup up to
     * date, then drop the backups no longer kept. A failure drops nothing.
     *
     * @return list<string> the versions dropped
     */
    public function backUp(string $version): array
    {
        Process::path(base_path())
            ->env(['PATCH' => $version, ...$this->environment()])
            ->timeout(self::TIMEOUT_SECONDS)
            ->run(['node', 'tools/poe-data-extract/raw-backup.mjs'])
            ->throw();

        return $this->prune();
    }

    /**
     * Keep the newest patches (`poe.data.keep_raw_patches`) and, whatever their age, the
     * newest one of each game era.
     *
     * @return list<string> the versions dropped
     */
    private function prune(): array
    {
        $versions = $this->versions();
        $lastOfEra = [];

        foreach ($versions as $version) {
            $lastOfEra[$this->eras->forPatch($version) ?? ''] = $version;
        }

        $kept = [
            ...array_slice($versions, -max(1, config()->integer('poe.data.keep_raw_patches'))),
            ...array_values($lastOfEra),
        ];

        $cutoff = now()->subHours(self::STALE_HOURS)->getTimestamp();
        $abandoned = array_filter(
            array_diff($this->directories(), $versions),
            fn (string $version): bool => (filemtime($this->path($version)) ?: 0) < $cutoff,
        );

        $dropped = array_values(array_diff([...$versions, ...$abandoned], $kept));

        foreach ($dropped as $version) {
            File::deleteDirectory($this->path($version));
        }

        return $dropped;
    }

    /**
     * @return list<string>
     */
    private function directories(): array
    {
        $names = array_map(basename(...), glob($this->root().'/*', GLOB_ONLYDIR) ?: []);

        return array_values(array_filter($names, GameDataReleases::isValidVersion(...)));
    }

    private function dataRoot(): string
    {
        return rtrim(config()->string('poe.data.releases_root'), '/');
    }
}
