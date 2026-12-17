<?php

declare(strict_types=1);

namespace App\Filter\Neversink;

use App\Support\AtomicSymlink;
use Illuminate\Support\Facades\File;
use PharData;
use PharFileInfo;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * The on-disk store of NeverSink filter releases synced from GitHub.
 *
 * Layout (under poe.neversink.storage_path):
 *
 *   releases/<tag>/<style>/<strictness>.filter   one release, laid out like resources/neversink/filters
 *   releases/<tag>/VERSION                       the release tag
 *   releases/<tag>.staging/                      a release being unpacked and checked
 *   current -> releases/<tag>                    the live release, swapped atomically
 */
final class NeversinkReleases
{
    /** How long a staging directory may sit untouched before it counts as abandoned. */
    private const int STALE_STAGING_HOURS = 24;

    /** Root filter of a strictness: the DEFAULT style. */
    private const string ROOT_FILTER = "/^NeverSink's filter 2 - (\d-[A-Z-]+)\.filter$/";

    /** A STYLE variant's filter: `(STYLE) AURA/NeverSink's filter 2 - 0-SOFT (aura) .filter`. */
    private const string STYLE_FILTER = "/^\(STYLE\) ([A-Z]+)\/NeverSink's filter 2 - (\d\-[A-Z-]+) \([a-z]+\) \.filter$/";

    /** Also the path-safety gate: only such a tag ever becomes part of a path. */
    public static function isValidTag(string $tag): bool
    {
        return preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/', $tag) === 1;
    }

    public function root(): string
    {
        return rtrim(config()->string('poe.neversink.storage_path'), '/');
    }

    /** The live release's filters directory, or null while none has been synced. */
    public function currentPath(): ?string
    {
        $link = $this->currentLink();

        return is_dir($link) ? $link : null;
    }

    public function currentTag(): ?string
    {
        return $this->tagOf($this->currentLink());
    }

    public function releasePath(string $tag): string
    {
        return $this->root().'/releases/'.$this->safeTag($tag);
    }

    public function stagingPath(string $tag): string
    {
        return $this->releasePath($tag).'.staging';
    }

    /**
     * Unpack the filters of a GitHub source archive into the tag's staging directory: the
     * styles and strictness levels the app knows, plus NeverSink's LICENSE. Everything else
     * in the archive is skipped.
     *
     * @return string the staging directory
     *
     * @throws RuntimeException when the archive cannot be read
     */
    public function stage(string $tag, string $archivePath): string
    {
        $staging = $this->stagingPath($tag);
        File::deleteDirectory($staging);
        File::ensureDirectoryExists($staging);

        try {
            $archive = new PharData($archivePath);
        } catch (\Throwable $e) {
            throw new RuntimeException("Could not read the NeverSink archive: {$e->getMessage()}", previous: $e);
        }

        $prefix = 'phar://'.$archivePath.'/';

        /** @var PharFileInfo $entry */
        foreach (new RecursiveIteratorIterator($archive) as $entry) {
            $inArchive = substr($entry->getPathname(), strlen($prefix));
            // The archive's top directory is "<repo>-<tag>/".
            $relative = explode('/', $inArchive, 2)[1] ?? '';
            $target = $this->targetFor($relative);

            if ($target === null) {
                continue;
            }

            File::ensureDirectoryExists(dirname("{$staging}/{$target}"));
            File::put("{$staging}/{$target}", $entry->getContent());
        }

        File::put("{$staging}/VERSION", $tag);

        return $staging;
    }

    /** Move a checked staging directory into place and point `current` at it. */
    public function promote(string $tag): void
    {
        $staging = $this->stagingPath($tag);

        if ($this->tagOf($staging) !== $tag) {
            throw new RuntimeException("NeverSink release {$tag} is not staged");
        }

        $release = $this->releasePath($tag);

        $live = realpath($this->currentLink());

        if ($live !== false && realpath($release) === $live) {
            throw new RuntimeException("NeverSink release {$tag} is already live");
        }

        File::deleteDirectory($release);

        if (is_dir($release) || ! @rename($staging, $release)) {
            throw new RuntimeException("could not move the staged NeverSink release {$tag} into place");
        }

        AtomicSymlink::point($this->currentLink(), 'releases/'.$this->safeTag($tag));
    }

    public function discard(string $tag): void
    {
        File::deleteDirectory($this->stagingPath($tag));
    }

    /**
     * Drop releases past the rollback window (never the live one) and staging directories
     * no sync is writing to any more.
     *
     * @return list<string> the removed release and staging directory names
     */
    public function prune(?int $keep = null): array
    {
        $keep ??= config()->integer('poe.neversink.keep_releases');
        $current = realpath($this->currentLink());
        $candidates = [];
        $removed = [];
        $cutoff = now()->subHours(self::STALE_STAGING_HOURS)->getTimestamp();

        foreach (glob($this->root().'/releases/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (str_ends_with($dir, '.staging')) {
                if ((filemtime($dir) ?: 0) <= $cutoff) {
                    File::deleteDirectory($dir);
                    $removed[] = basename($dir);
                }

                continue;
            }

            if (realpath($dir) !== $current) {
                $candidates[$dir] = filemtime($dir) ?: 0;
            }
        }

        arsort($candidates);

        foreach (array_slice(array_keys($candidates), $keep) as $dir) {
            File::deleteDirectory($dir);
            $removed[] = basename($dir);
        }

        return $removed;
    }

    /** Where an archive entry goes in a release, or null for an entry the app does not use. */
    private function targetFor(string $relative): ?string
    {
        if ($relative === 'LICENSE') {
            return 'LICENSE';
        }

        if (preg_match(self::ROOT_FILTER, $relative, $root) === 1) {
            return $this->filterPath(NeversinkStyle::Default->value, $root[1]);
        }

        if (preg_match(self::STYLE_FILTER, $relative, $styled) === 1) {
            return $this->filterPath(strtolower($styled[1]), $styled[2]);
        }

        return null;
    }

    private function filterPath(string $style, string $strictness): ?string
    {
        $knownStyle = NeversinkStyle::tryFrom($style);
        $knownStrictness = NeversinkStrictness::tryFrom(strtolower($strictness));

        if ($knownStyle === null || $knownStrictness === null) {
            return null;
        }

        return "{$knownStyle->value}/{$knownStrictness->value}.filter";
    }

    private function tagOf(string $directory): ?string
    {
        $file = "{$directory}/VERSION";

        if (! is_file($file)) {
            return null;
        }

        $tag = trim((string) file_get_contents($file));

        return self::isValidTag($tag) ? $tag : null;
    }

    private function safeTag(string $tag): string
    {
        if (! self::isValidTag($tag)) {
            throw new RuntimeException("invalid NeverSink release tag: {$tag}");
        }

        return $tag;
    }

    private function currentLink(): string
    {
        return $this->root().'/current';
    }
}
