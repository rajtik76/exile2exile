<?php

declare(strict_types=1);

namespace App\Services;

use App\Pob\GameData\GameDataStore;
use App\Pob\GemRequirements;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\Uniques\PobUniqueStore;
use App\Support\GameEra;
use App\Tree\CachedTreeIndex;
use App\Tree\ClassCatalog;
use App\Tree\TreeIndex;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Builds the catalogues a saved build of a finished game era is resolved against.
 */
class ArchivedGameData
{
    public function __construct(
        private readonly GameDataReleases $releases,
        private readonly GameEra $eras,
        private readonly TreeSnapshots $trees,
        private readonly GameDataDirectories $directories,
        private readonly Cache $cache,
    ) {}

    /**
     * Null when the patch belongs to the live era, to no era, or to an era whose
     * release or passive tree was never archived.
     */
    public function forPatch(string $gamePatch): ?ArchivedCatalogues
    {
        $era = $this->eras->forPatch($gamePatch);

        if ($era === null || $this->eras->isLive($gamePatch)) {
            return null;
        }

        $archive = $this->archiveOf($era);
        $treePatch = $this->trees->forPatch($gamePatch);

        if ($archive === null || $treePatch === null) {
            return null;
        }

        $root = $this->releases->archivePath($archive);
        $disk = Storage::build(['driver' => 'local', 'root' => $root, 'throw' => false, 'report' => false]);
        $fingerprint = $this->directories->treeStamp($root.'/public/tree/current')['data'] ?? '';
        $version = "archive:{$archive}:{$fingerprint}";

        return new ArchivedCatalogues(
            gameEra: $era,
            eraName: $this->eras->nameOf($era),
            treePatch: $treePatch,
            treeVersion: $this->trees->version($treePatch),
            icons: new IconResolver(
                pobUniqueStore: new PobUniqueStore($root.'/pob-uniques'),
                gemRequirements: new GemRequirements(disk: $disk),
                store: new GameDataStore($this->cache, $version, $disk, $this->releases->eraIconWebBase($archive), $archive),
            ),
            mods: new ModCatalogue($this->cache, $version, $disk),
            classes: new ClassCatalog($disk),
            tree: $this->treeIndex($treePatch),
        );
    }

    /**
     * The passive tree of a finished era and the names of its classes: all a shared tree
     * needs, so its era's release need not have been archived. Null without either.
     *
     * @return array{tree: TreeIndex, classes: ClassCatalog}|null
     */
    public function treeForPatch(string $gamePatch): ?array
    {
        $treePatch = $this->trees->forPatch($gamePatch);

        if ($treePatch === null) {
            return null;
        }

        $disk = $this->treeDisk($treePatch);
        // A snapshot from before the class catalog was published beside the tree has none.
        $classes = $disk->exists('classes.json')
            ? new ClassCatalog($disk, 'classes.json')
            : $this->forPatch($gamePatch)?->classes;

        return $classes === null ? null : ['tree' => $this->treeIndex($treePatch), 'classes' => $classes];
    }

    private function treeIndex(string $treePatch): TreeIndex
    {
        return new CachedTreeIndex(
            $this->cache,
            "archive:{$treePatch}:{$this->trees->version($treePatch)}",
            'data.json',
            $this->treeDisk($treePatch),
        );
    }

    private function treeDisk(string $treePatch): Filesystem
    {
        return Storage::build(['driver' => 'local', 'root' => $this->trees->path($treePatch), 'throw' => false, 'report' => false]);
    }

    private function archiveOf(string $era): ?string
    {
        foreach ($this->releases->archivedVersions() as $archive) {
            if ($this->eras->forPatch($archive) === $era) {
                return $archive;
            }
        }

        return null;
    }
}
