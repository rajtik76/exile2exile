<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Bundled game-data version
    |--------------------------------------------------------------------------
    |
    | Optional override for the stamp the decode/reference/icon/mod caches key on
    | (normally unset). Without it the stamp is read at runtime from the data's own
    | version.json - the extraction patch + the fingerprint of everything extracted
    | (App\Support\TreeDataVersion::cacheStamp()) - so any change to the extracted
    | data moves it, with no manual bump and no config rebuild.
    |
    */

    'data_version' => env('POE_DATA_VERSION'),

    /*
    |--------------------------------------------------------------------------
    | Game eras
    |--------------------------------------------------------------------------
    |
    | Raw GGG patch prefix => the player-facing game era its data belongs to.
    | Maintained by hand on purpose: GGG's raw build numbering does not map onto
    | the player-facing version predictably, so an era change is a human call,
    | never derived. Every saved tree and plan stores the raw patch it was last
    | saved on and its era is derived through this map, so correcting an entry
    | re-files every build at once. A release whose patch matches no prefix
    | here is neither extracted nor served. The first container with a release of
    | a new era freezes the outgoing one under releases_root/archive/<patch> (one
    | archive per era), so older builds keep the data of their own era. The
    | longest matching prefix wins; the last
    | entry is the newest era. An entry is the bare era label, or
    | ['era' => ..., 'name' => ...] to carry the name GGG gave the era.
    |
    */

    'eras' => [
        '4.5' => ['era' => '0.5', 'name' => 'Return of the Ancients'],
        // GGG renumbered its raw builds mid-era (4.5.5.4 -> 0.5.5.4), same data.
        '0.5' => ['era' => '0.5', 'name' => 'Return of the Ancients'],
        '1.0' => ['era' => '1.0', 'name' => 'Conquerors of Wraeclast'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Game-data releases (staged extraction + validated deploys)
    |--------------------------------------------------------------------------
    |
    | Data is extracted into releases/<version>-<time> under this root. CI downloads
    | the staged release as a tarball, runs the Contract suite of a commit on it, and
    | reports the verdict (bearer-token protected). A container of the web app starts
    | with the newest release approved for its commit and keeps it; red tests mean no
    | deploy.
    |
    */

    'data' => [
        'releases_root' => env('POE_DATA_RELEASES_ROOT') ?: storage_path('game-data'),

        // Shared secret for CI's verdicts (POST /api/data/approve and reject); empty disables both.
        'activate_token' => env('POE_DATA_ACTIVATE_TOKEN', ''),

        // Commits that served the site last, whose releases and caches stay for a rollback.
        // No fewer than the images Coolify keeps.
        'keep_deployments' => 5,

        // The newest releases kept on top of those in use when pruning.
        'keep_releases' => (int) env('POE_DATA_KEEP_RELEASES', 2),

        // Patches whose raw GGG files stay backed up, about 1.6 GB each. The last patch
        // of every game era stays on top of these.
        'keep_raw_patches' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Database backups before migrations
    |--------------------------------------------------------------------------
    |
    | A deploy that is about to migrate backs up the database first, next to the
    | game-data releases. The last `keep` backups stay, for `keep_days` at most:
    | the privacy policy names that limit, so change both together.
    |
    */

    'database_backups' => [
        'keep' => 10,
        'keep_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Economy data (poe2scout)
    |--------------------------------------------------------------------------
    |
    | Live market prices for the loot-filter generator. Prices are not game data
    | and cannot come from GGPK, so poe2scout is the approved external source (it
    | covers currency + uniques only - rare items carry no market index). Their
    | data moves in 6-hour blocks, so the sync refreshes on that cadence and the
    | request path reads only the locally-cached snapshot, never the API.
    |
    */

    'economy' => [
        'base_url' => env('POE2SCOUT_BASE_URL', 'https://api.poe2scout.com'),

        'realm' => env('POE2SCOUT_REALM', 'poe2'),

        // Push-monitor URL (e.g. Uptime Kuma) the economy sync pings once it has refreshed
        // prices; a run poe2scout did not answer withholds it, so a lasting outage raises
        // the monitor's alarm instead of an exception. Blank = off.
        'heartbeat_url' => env('POE2SCOUT_SYNC_HEARTBEAT_URL'),

        // poe2scout asks sustained clients to identify themselves with a contactable
        // User-Agent (their README); it is not an auth credential. The default tags the
        // app environment onto the version so non-production traffic (e.g. local dev)
        // identifies itself as such - "ExileToExile/1.0-local (…)" - while production
        // stays clean. An explicit POE2SCOUT_USER_AGENT overrides the whole string.
        'user_agent' => env('POE2SCOUT_USER_AGENT', sprintf(
            'ExileToExile/1.0%s (+%s; contact: %s)',
            env('APP_ENV', 'production') === 'production' ? '' : '-'.env('APP_ENV', 'local'),
            env('APP_URL'),
            env('CONTACT_EMAIL')
        )),

        'timeout' => 15,

        // Page size for the paginated ByCategory endpoints.
        'per_page' => 250,

        // Safety cap so a runaway Pages count can't loop forever.
        'max_pages' => 200,

        // Leagues to sync. Empty = auto (the current softcore league, resolved from
        // the API's IsCurrent flag). Set explicit canonical league names (the API's
        // `Value`, e.g. "Runes of Aldur") to override, comma-separated. Each name is
        // trimmed, so surrounding spaces after a comma are tolerated.
        'leagues' => array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) env('POE2SCOUT_LEAGUES', '')),
        ), static fn (string $league): bool => $league !== '')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Path of Building unique-item mods (documented GGPK exception)
    |--------------------------------------------------------------------------
    |
    | Unique item explicit mods are not in GGG's .dat files - the game composes
    | them at runtime. PoB's community-maintained Data/Uniques/*.lua files are the
    | one approved non-GGPK source. Synced on its own
    | daily cadence, independent of the GGPK patch/release cycle, into a directory
    | outside the releases so a new patch never wipes it.
    |
    */

    'pob_uniques' => [
        'repo' => env('POB_UNIQUES_REPO', 'PathOfBuildingCommunity/PathOfBuilding-PoE2'),

        'path' => env('POB_UNIQUES_PATH', 'src/Export/Uniques'),

        // PathOfBuildingCommunity/PathOfBuilding-PoE2's default branch is "dev", not "main".
        'ref' => env('POB_UNIQUES_REF', 'dev'),

        // Outside storage/game-data/releases on purpose: a new release must never touch
        // this. Same persistent volume, own
        // directory, own atomic write (see PobUniqueStore).
        'storage_path' => env('POB_UNIQUES_STORAGE_PATH') ?: storage_path('game-data/pob-uniques'),

        // The hand-kept list laid over the synced snapshot, for uniques PoB lacks or has
        // wrong (see ManualUniqueStore). In the repo, so it ships with a deploy.
        'manual_path' => resource_path('manual-uniques.json'),

        // Push-monitor URL (e.g. Uptime Kuma) pinged after a successful sync; the
        // scheduler in routes/console.php only wires the ping when this is set, so a
        // failed or skipped run withholds it and the monitor raises the alarm. Blank = off.
        'heartbeat_url' => env('POB_UNIQUES_SYNC_HEARTBEAT_URL'),

        // Safety floor: refuse to overwrite the snapshot if the newly parsed unique count
        // drops by more than this fraction versus the last known-good one (an upstream
        // format change silently starving the parser must fail loud, not ship a gutted
        // catalogue). 0.5 = more than half missing aborts the sync.
        'max_drop_ratio' => (float) env('POB_UNIQUES_MAX_DROP_RATIO', 0.5),
    ],

    /*
    |--------------------------------------------------------------------------
    | NeverSink filter releases
    |--------------------------------------------------------------------------
    |
    | The loot filters start from NeverSink's own files. The copy vendored in
    | resources/neversink is the fallback; poe2:sync-neversink fetches each new
    | GitHub release, checks every style and strictness, and only then points
    | `current` at it. Lives on the persistent game-data volume, outside the
    | game-data release swap.
    |
    */

    'neversink' => [
        'repo' => env('NEVERSINK_REPO', 'NeverSinkDev/NeverSink-Filter-for-PoE2'),

        'storage_path' => env('NEVERSINK_STORAGE_PATH') ?: storage_path('game-data/neversink'),

        // Releases kept besides the live one, for a manual rollback.
        'keep_releases' => (int) env('NEVERSINK_KEEP_RELEASES', 2),

        // Refuse a release whose file lost more than this fraction of the live one's blocks.
        'max_block_drop_ratio' => (float) env('NEVERSINK_MAX_BLOCK_DROP_RATIO', 0.3),

        // Push-monitor URL pinged after a successful check. Blank = off.
        'heartbeat_url' => env('NEVERSINK_SYNC_HEARTBEAT_URL'),
    ],

];
