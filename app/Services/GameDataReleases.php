<?php

namespace App\Services;

use App\Pob\Uniques\PobUniqueStore;
use App\Support\GameEra;
use App\Support\TreeDataVersion;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * The on-disk store of extracted game-data releases.
 *
 * Layout (under the configured root, storage/game-data by default):
 *
 *   releases/<release>/             one full extraction output, repo-relative
 *                                   layout inside (public/tree/current,
 *                                   public/icons/poe2, resources/poe2/ggpk)
 *   releases/<release>.tar.gz       the same release packed for CI to download
 *   releases/<version>.staging/     an extraction in progress
 *   validations/                    see ReleaseValidations
 *   deployments/                    see Deployments
 *   current -> releases/<release>   what the app served before v1.20, only read since
 *   archive/<version>/              the last release a finished game era was served
 *                                   on, frozen (with the PoB unique mods) when a
 *                                   container starts with the next era. Named
 *                                   by patch, so its era is derived like a
 *                                   build's; one archive per era, never pruned
 *   trees/<patch>/                  see TreeSnapshots
 *   raw/, cache/                    see RawPatchBackups
 *   previous-builds/                see docker/keep-build-assets.sh
 *   era-icons/<patch>               link to an archive's icons, served as /icons/eras/<patch>
 *
 * A release is named `<version>-<extraction time>`, so re-extracting a patch that is
 * already live stages a new release next to it, never over it, and goes live the same
 * way a new patch does. A bare `<version>` is a release staged before that naming.
 *
 * Which release a container serves is its own matter ({@see Deployments}): its
 * public/tree/current, public/icons/poe2 and resources/poe2/ggpk link straight into the
 * release from its first start on, so no request ever sees a mix of two.
 */
class GameDataReleases
{
    /** How long a staging directory may sit untouched before it counts as abandoned. */
    private const int STALE_STAGING_HOURS = 24;

    public function __construct(
        private readonly GameEra $eras,
        private readonly PobUniqueStore $uniques,
        private readonly TreeSnapshots $trees,
        private readonly GameDataDirectories $directories,
    ) {}

    /**
     * Accepts dotted patch versions like "4.5.4.3". Also the path-safety gate:
     * everything else (traversal attempts, ".staging" leftovers) is rejected
     * before a version ever becomes part of a filesystem path.
     */
    public static function isValidVersion(string $version): bool
    {
        return preg_match('/^\d+(\.\d+){1,8}$/', $version) === 1;
    }

    /** A release name: a valid version, optionally followed by its extraction time. Also the path-safety gate. */
    public static function isValidRelease(string $release): bool
    {
        return preg_match('/^\d+(\.\d+){1,8}(-\d{14})?$/', $release) === 1;
    }

    /** The patch version a release was extracted from. */
    public static function versionOf(string $release): string
    {
        return explode('-', $release, 2)[0];
    }

    /** When a release was extracted, as a string that sorts by time; '' when its name does not tell. */
    public static function extractedAt(string $release): string
    {
        return explode('-', $release, 2)[1] ?? '';
    }

    /** A fresh release name for an extraction of the version finishing now. */
    public static function newRelease(string $version): string
    {
        return $version.'-'.now()->utc()->format('YmdHis');
    }

    public function root(): string
    {
        return rtrim(config()->string('poe.data.releases_root'), '/');
    }

    public function releasePath(string $release): string
    {
        return $this->root()."/releases/{$release}";
    }

    /** Extraction builds here first; the dir is renamed to a new release on success. */
    public function stagingPath(string $version): string
    {
        return $this->releasePath($version).'.staging';
    }

    public function tarballPath(string $release): string
    {
        return $this->releasePath($release).'.tar.gz';
    }

    /** Where the frozen release of a finished game era lives, named by its patch. */
    public function archivePath(string $version): string
    {
        return $this->root()."/archive/{$version}";
    }

    /**
     * The archived releases, as patch versions.
     *
     * @return list<string>
     */
    public function archivedVersions(): array
    {
        $versions = array_map(basename(...), glob($this->root().'/archive/*', GLOB_ONLYDIR) ?: []);

        return array_values(array_filter($versions, self::isValidVersion(...)));
    }

    public function eraIconsRoot(): string
    {
        return $this->root().'/era-icons';
    }

    public function eraIconWebBase(string $version): string
    {
        return "/icons/eras/{$version}";
    }

    /**
     * Only the icons of an archive are published, never its data files, so each
     * archive gets its own link to its icon directory.
     */
    public function linkEraIcons(): void
    {
        File::ensureDirectoryExists($this->eraIconsRoot());
        $archived = $this->archivedVersions();

        foreach (glob($this->eraIconsRoot().'/*') ?: [] as $link) {
            if (is_link($link) && ! in_array(basename($link), $archived, true)) {
                @unlink($link);
            }
        }

        foreach ($archived as $version) {
            $link = $this->eraIconsRoot()."/{$version}";

            if (! is_link($link) && ! @symlink("../archive/{$version}/public/icons/poe2", $link)) {
                throw new RuntimeException("could not publish the icons of archived release {$version}");
            }
        }
    }

    public function checksumPath(string $release): string
    {
        return $this->tarballPath($release).'.sha256';
    }

    /** The fingerprint of the extractor that built a staged release, or null when unknown. */
    public function extractorOf(string $release): ?string
    {
        return $this->stamp($this->releasePath($release))['extractor'] ?? null;
    }

    /** The release the app served through the `current` link before v1.20, or null. */
    public function linkedRelease(): ?string
    {
        $release = basename((string) @readlink($this->root().'/current'));

        return $this->has($release) ? $release : null;
    }

    /** True when the release is fully staged: dir present and stamped with its version. */
    public function has(string $release): bool
    {
        return self::isValidRelease($release)
            && $this->stampedPatch($this->releasePath($release)) === self::versionOf($release);
    }

    /** The newest fully staged release of a version, or null when none is. */
    public function latestRelease(string $version): ?string
    {
        $releases = array_filter(
            $this->releases(),
            fn (string $release): bool => self::versionOf($release) === $version && $this->has($release),
        );

        usort($releases, strnatcmp(...));

        return $releases === [] ? null : end($releases);
    }

    /**
     * What has to happen before a container serves the release.
     *
     * A release must belong to a configured game era (see `poe.eras`), since every
     * build saved on it is stamped with that era. When it starts a new era, the
     * outgoing release is frozen first, so the builds of the ending era keep their data.
     *
     * @param  ?string  $outgoing  the release the site serves until then
     */
    public function prepareToServe(string $release, ?string $outgoing): void
    {
        if (! $this->has($release)) {
            throw new RuntimeException("release {$release} is not staged");
        }

        $era = $this->eras->forPatch(self::versionOf($release));

        if ($era === null) {
            throw new RuntimeException("release {$release} belongs to no configured game era");
        }

        if ($outgoing !== null && $this->has($outgoing)) {
            $this->freezeOutgoingEra($outgoing, $era);
        }

        $this->captureTree($release);
    }

    /**
     * Pack a staged release into its tarball and write the sha256 sidecar.
     *
     * The archive keeps the repo-relative layout (public/..., resources/...),
     * so CI untars it straight into a checkout and the Contract suite finds the
     * data on its usual paths.
     *
     * @return string the tarball's sha256 checksum
     */
    public function pack(string $release): string
    {
        if (! $this->has($release)) {
            throw new RuntimeException("release {$release} is not staged");
        }

        Process::timeout(600)
            ->run(['tar', '-czf', $this->tarballPath($release), '-C', $this->releasePath($release), 'public', 'resources'])
            ->throw();

        $checksum = hash_file('sha256', $this->tarballPath($release));

        if ($checksum === false) {
            throw new RuntimeException("tarball missing after pack: {$this->tarballPath($release)}");
        }

        file_put_contents($this->checksumPath($release), $checksum."\n");

        return $checksum;
    }

    /** The stored checksum of a packed release, or null when it was never packed. */
    public function checksum(string $release): ?string
    {
        $raw = @file_get_contents($this->checksumPath($release));

        return $raw === false ? null : (trim($raw) ?: null);
    }

    /**
     * Delete stale releases, keeping the ones in use plus the $keep newest others.
     * A release's tarball and checksum go with it.
     *
     * Two kinds of leftover are swept alongside them, because neither is
     * reachable by version name and nothing else would ever remove them: the
     * staging dir of an extraction that died before its rename, and a tarball
     * whose release directory is already gone.
     *
     * @param  list<string>  $inUse  releases a deployment serves, waits for or may go back to
     * @return array{releases: list<string>, staging: list<string>, artifacts: list<string>}
     */
    public function prune(array $inUse, ?int $keep = null): array
    {
        $keep ??= config()->integer('poe.data.keep_releases');
        $candidates = [];

        foreach (array_diff($this->releases(), $inUse, [$this->linkedRelease()]) as $release) {
            $candidates[$release] = filemtime($this->releasePath($release)) ?: 0;
        }

        arsort($candidates);
        $removed = [];

        foreach (array_slice(array_keys($candidates), $keep) as $release) {
            File::deleteDirectory($this->releasePath($release));
            @unlink($this->tarballPath($release));
            @unlink($this->checksumPath($release));
            $removed[] = $release;
        }

        return [
            'releases' => $removed,
            'staging' => $this->pruneStaleStaging(),
            'artifacts' => $this->pruneOrphanedArtifacts(),
        ];
    }

    /**
     * Drop staging directories no extraction is writing to any more. A live run
     * touches its own for the few minutes it takes, so the age cutoff is what
     * separates a dead one from a run in flight.
     *
     * @return list<string>
     */
    private function pruneStaleStaging(): array
    {
        $cutoff = now()->subHours(self::STALE_STAGING_HOURS)->getTimestamp();
        $removed = [];

        foreach (glob($this->root().'/releases/*.staging', GLOB_ONLYDIR) ?: [] as $dir) {
            if ((filemtime($dir) ?: 0) > $cutoff) {
                continue;
            }

            File::deleteDirectory($dir);
            $removed[] = basename($dir);
        }

        return $removed;
    }

    /**
     * Drop tarballs whose release directory is gone. Nothing serves them: the
     * download endpoint only answers for a version that is still staged.
     *
     * @return list<string>
     */
    private function pruneOrphanedArtifacts(): array
    {
        $removed = [];

        foreach (glob($this->root().'/releases/*.tar.gz') ?: [] as $tarball) {
            if (is_dir($this->releasePath(basename($tarball, '.tar.gz')))) {
                continue;
            }

            @unlink($tarball);
            @unlink($tarball.'.sha256');
            $removed[] = basename($tarball);
        }

        return $removed;
    }

    /**
     * Freeze the outgoing release under archive/<version> when the release about to
     * be served belongs to a different era. The copy is hard-linked, so it costs next to
     * no disk while the release itself is still kept, and it survives the release
     * being pruned later. The PoB unique mods ride along, since they sit outside
     * releases.
     *
     * One archive per era: any other archive whose patch belongs to the same era is
     * removed once the new one is in place, so the store never piles up archives and
     * an era always keeps the last release that was live in it - even after a
     * rollback across eras.
     */
    private function freezeOutgoingEra(string $outgoing, string $incomingEra): void
    {
        $patch = self::versionOf($outgoing);
        $outgoingEra = $this->eras->forPatch($patch);

        if ($outgoingEra === null || $outgoingEra === $incomingEra) {
            return;
        }

        $target = $this->archivePath($patch);
        $staging = $target.'.staging';

        File::deleteDirectory($staging);
        $this->directories->mirror($this->releasePath($outgoing), $staging);

        if (is_file($this->uniques->path())) {
            File::ensureDirectoryExists($staging.'/pob-uniques');
            File::copy($this->uniques->path(), $staging.'/pob-uniques/current.json');
        }

        File::deleteDirectory($target);

        if (! @rename($staging, $target)) {
            throw new RuntimeException("could not freeze release {$outgoing} of era {$outgoingEra}");
        }

        foreach ($this->archivedVersions() as $version) {
            if ($version !== $patch && $this->eras->forPatch($version) === $outgoingEra) {
                File::deleteDirectory($this->archivePath($version));
            }
        }

        // Unpublished icons only leave old guides without art; the release must still go live.
        try {
            $this->linkEraIcons();
        } catch (Throwable $e) {
            report(new RuntimeException("Icons of archived release {$outgoing} were not published.", previous: $e));
        }
    }

    /**
     * A missing snapshot only costs old trees of this patch their exact tree (they fall
     * back to their era's newest one), so it must never keep a validated patch offline.
     */
    private function captureTree(string $release): void
    {
        try {
            $this->trees->capture($this->releasePath($release).'/public/tree/current');
        } catch (Throwable $e) {
            report(new RuntimeException("Passive tree of release {$release} was not snapshotted.", previous: $e));
        }
    }

    /**
     * The release directories by name, staged fully or not.
     *
     * @return list<string>
     */
    public function releases(): array
    {
        $releases = array_map(basename(...), glob($this->root().'/releases/*', GLOB_ONLYDIR) ?: []);

        return array_values(array_filter($releases, self::isValidRelease(...)));
    }

    /**
     * The cache stamp each release's data carries ({@see TreeDataVersion::stamp()}).
     *
     * @return list<string>
     */
    public function releaseStamps(): array
    {
        $stamps = array_map(
            fn (string $release): string => TreeDataVersion::stamp($this->releasePath($release).'/public/tree/current/version.json'),
            $this->releases(),
        );

        return array_values(array_unique(array_diff($stamps, [TreeDataVersion::UNVERSIONED])));
    }

    private function stampedPatch(string $releasePath): ?string
    {
        return $this->stamp($releasePath)['patch'] ?? null;
    }

    /**
     * @return array{patch: string, hash: string, data: string, extractor: ?string}|null
     */
    private function stamp(string $releasePath): ?array
    {
        return $this->directories->treeStamp($releasePath.'/public/tree/current');
    }
}
