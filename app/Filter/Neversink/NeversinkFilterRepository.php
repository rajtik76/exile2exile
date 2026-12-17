<?php

declare(strict_types=1);

namespace App\Filter\Neversink;

use RuntimeException;

/**
 * Reads NeverSink's filter files (<style>/<strictness>.filter): the live release synced from
 * GitHub ({@see NeversinkReleases}), else the copy vendored in resources/neversink/filters.
 * These are NeverSink's own files, used verbatim under the MIT License, and are the base every
 * generated filter starts from: with no app overrides on top, the download is byte-for-byte a
 * NeverSink filter.
 */
final readonly class NeversinkFilterRepository
{
    public function __construct(private string $basePath) {}

    public static function default(): self
    {
        return new self(app(NeversinkReleases::class)->currentPath() ?? self::vendoredPath());
    }

    public static function vendoredPath(): string
    {
        return dirname(__DIR__, 3).'/resources/neversink/filters';
    }

    /** The vendored NeverSink filter body for a style and strictness. */
    public function body(NeversinkStyle $style, NeversinkStrictness $strictness): string
    {
        $path = "{$this->basePath}/{$style->value}/{$strictness->value}.filter";

        if (! is_file($path)) {
            throw new RuntimeException("Vendored NeverSink filter is missing: {$path}");
        }

        return (string) file_get_contents($path);
    }

    /** Whether a style/strictness pair has a vendored file. */
    public function has(NeversinkStyle $style, NeversinkStrictness $strictness): bool
    {
        return is_file("{$this->basePath}/{$style->value}/{$strictness->value}.filter");
    }

    /**
     * A short fingerprint of a style's vendored files (paths and mtimes), for cache keys
     * derived from their content. Checkouts refresh mtimes, so the fingerprint changes at
     * least whenever a deploy lands - persistent caches (database/redis survive deploys)
     * then never serve data computed from previous files, at the harmless cost of a rebuild
     * per deploy. Reads one directory and stats its handful of files, so it is cheap enough
     * to derive a key from on every request.
     */
    public function version(NeversinkStyle $style): string
    {
        $files = glob("{$this->basePath}/{$style->value}/*.filter") ?: [];

        // The resolved release directory, so a swap of `current` changes the key even if the
        // new release's files happen to carry the same mtimes.
        $stamps = ['release' => realpath($this->basePath) ?: $this->basePath];

        foreach ($files as $file) {
            $stamps[$file] = filemtime($file);
        }

        return substr(md5((string) json_encode($stamps)), 0, 12);
    }
}
