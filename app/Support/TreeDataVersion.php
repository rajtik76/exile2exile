<?php

namespace App\Support;

/**
 * The PoE2 patch the app's committed game data was built from - what the planner
 * and comparison actually render, distinct from the latest version GGG has
 * released. Sourced solely from the data's own stamp
 * ({@see public/tree/current/version.json}, written by the extraction CI from the
 * version the app passed it): the data is its own single source of truth, not the
 * extractor config.
 *
 * Reads the file directly (not the `game-data` disk) because {@see stamp} runs at
 * config-load time from config/poe.php, before the Storage facade has a root.
 */
class TreeDataVersion
{
    /** The stamp when the data's own version cannot be read. */
    public const string UNVERSIONED = 'dev';

    /**
     * The raw GGG patch string the published data was built from, or null when
     * the stamp is absent or unreadable. Shown verbatim, not translated into a
     * guessed in-game version - GGG's raw build numbering doesn't map onto the
     * player-facing one predictably (see {@see Poe2PatchStatus}).
     */
    public function current(): ?string
    {
        return $this->readPatch(public_path('tree/current/version.json'));
    }

    /**
     * The stamp every derived-data cache key carries: the POE_DATA_VERSION override
     * when set, otherwise {@see stamp()} read from version.json right now. Never taken
     * from a cached config, so swapping the data in place (a same-patch re-extraction)
     * moves the key without a config rebuild. $path names another release's
     * version.json, for the stamp its data will carry once live.
     */
    public static function cacheStamp(?string $path = null): string
    {
        $override = config('poe.data_version');

        return is_string($override) && $override !== '' ? $override : self::stamp($path);
    }

    /**
     * Cache-key stamp for the committed game data: the patch the whole extraction
     * built against, joined with the fingerprint of everything it extracted (`data`:
     * the tree plus the GGPK item/gem/rune/mod JSON), so it changes whenever the
     * extracted content or its shape does - a new patch, or a re-extraction of the
     * same patch with a changed extractor. Data stamped before the fingerprint
     * existed falls back to the tree-only hash `v`. Read straight from the data's own
     * stamp so the derived-data caches version themselves; no hand-set env, and thus
     * no manual bump, is ever needed. Falls back to {@see UNVERSIONED} when absent.
     */
    public static function stamp(?string $path = null): string
    {
        $path ??= public_path('tree/current/version.json');

        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);

            if (is_array($decoded)) {
                $patch = is_string($decoded['patch'] ?? null) ? $decoded['patch'] : '';
                $hash = self::fingerprint($decoded);
                $stamp = trim("{$patch}:{$hash}", ':');

                if ($stamp !== '') {
                    return $stamp;
                }
            }
        }

        return self::UNVERSIONED;
    }

    /**
     * The extracted-data fingerprint of a decoded version.json: `data`, or the
     * tree-only `v` for data stamped before `data` existed; '' when neither is set.
     *
     * @param  array<mixed>  $decoded
     */
    public static function fingerprint(array $decoded): string
    {
        foreach (['data', 'v'] as $field) {
            if (is_string($decoded[$field] ?? null) && $decoded[$field] !== '') {
                return $decoded[$field];
            }
        }

        return '';
    }

    /** Read a `patch` string from a JSON file, or null when absent/unreadable. */
    private function readPatch(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (is_array($decoded) && isset($decoded['patch']) && is_string($decoded['patch'])) {
            return $decoded['patch'];
        }

        return null;
    }
}
