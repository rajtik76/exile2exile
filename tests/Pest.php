<?php

use App\Services\ExtractorFingerprint;
use App\Services\GameDataReleases;
use App\Services\TreeSnapshots;
use App\Support\GameEra;
use App\Tree\ClassCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

// All three suites get a fresh database: Feature tests mock everything external,
// Contract tests run against REAL extracted game data (never mocked), guarding that
// the data has the structure, icons, affixes and tree the app needs (CI downloads
// the served or freshly staged release for them, see data-contract.yml), and Browser
// tests render pages whose nav reads the patch status from the database.
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser', 'Contract');

// No Feature test may spawn a real OS process (e.g. the game-data extractor). Every
// process must be faked; an un-faked one throws instead of running for real.
beforeEach(fn () => Process::preventStrayProcesses())->in('Feature');

/**
 * Fake the `game-data` disk and seed just what a test needs, so nothing depends on
 * the real (gitignored) GGPK extract. $files maps a project-relative path to its
 * contents (arrays are JSON-encoded); $icons touch empty files under public/icons/poe2
 * so IconResolver's presence check passes.
 *
 * @param  array<string, string|array<mixed>>  $files
 * @param  list<string>  $icons
 */
function fakeGameData(array $files = [], array $icons = []): void
{
    $disk = Storage::fake('game-data');

    foreach ($files as $path => $contents) {
        $disk->put($path, is_string($contents) ? $contents : (string) json_encode($contents));
    }

    foreach ($icons as $icon) {
        $disk->put('public/icons/poe2/'.$icon, '');
    }
}

/**
 * Fake the `game-data` disk with a real class catalog - tree-extractor's classes.json
 * for 1.0, kept in tests/Fixtures - plus $files, for tests that import real PoB exports.
 *
 * @param  array<string, mixed>  $files
 */
function fakeClassCatalog(array $files = []): void
{
    fakeGameData([ClassCatalog::PATH => (string) file_get_contents(__DIR__.'/Fixtures/classes.json')] + $files);
}

/**
 * One class of the tree extract's classes.json (see {@see ClassCatalog}), for
 * seeding `ClassCatalog::PATH` through {@see fakeGameData}. $ascendancies maps GGG's
 * internal id to the display name, which is also the ascendancy's id.
 *
 * @param  array<string, string>  $ascendancies
 * @return array<string, mixed>
 */
function catalogClass(int $id, string $name, array $ascendancies = []): array
{
    $slug = fn (string $value): string => trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-');

    return [
        'id' => $id,
        'name' => $name,
        'portrait' => 'portrait-'.strtolower($name),
        'ascendancies' => array_map(
            fn (string $internalId, string $ascendancy): array => [
                'id' => $ascendancy,
                'name' => $ascendancy,
                'internalId' => $internalId,
                'portrait' => 'ascendancy-'.$slug($ascendancy),
            ],
            array_keys($ascendancies),
            array_values($ascendancies),
        ),
    ];
}

/**
 * Point the game-data releases root at a throwaway per-process dir and return it.
 * The dir is wiped up front, so tests always start from an empty release store.
 */
function fakeGameDataRoot(): string
{
    $root = storage_path('framework/testing/game-data-'.getmypid());
    File::deleteDirectory($root);
    config()->set('poe.data.releases_root', $root);

    return $root;
}

/**
 * Point the PoB unique-mods store at a throwaway per-process dir and return it. The dir is
 * wiped up front, same idiom as {@see fakeGameDataRoot} - a shared fixed path here would
 * race across --parallel's separate worker processes (each own PobUniqueStore write/delete
 * stomping on another's mid-test).
 */
function fakePobUniquesRoot(): string
{
    $root = storage_path('framework/testing/pob-uniques-'.getmypid());
    File::deleteDirectory($root);
    config()->set('poe.pob_uniques.storage_path', $root);
    config()->set('poe.pob_uniques.manual_path', $root.'/manual-uniques.json');

    return $root;
}

/**
 * Drop a minimal staged release (just its version.json stamp) into the fake
 * releases root, so GameDataReleases::has() sees it.
 */
function fakeGameDataRelease(string $release, ?string $patch = null, ?string $extractor = null): void
{
    $dir = config()->string('poe.data.releases_root')."/releases/{$release}/public/tree/current";
    File::ensureDirectoryExists($dir);
    File::put($dir.'/version.json', (string) json_encode([
        'v' => substr(hash('sha256', $release), 0, 12),
        'patch' => $patch ?? GameDataReleases::versionOf($release),
        'extractor' => $extractor,
    ]));
}

/** A full commit hash made of one repeated character. */
function commitOf(string $character): string
{
    return str_repeat($character, 40);
}

/** Record a container of the web app: by default one that serves the site right now. */
function fakeDeployment(string $release, ?string $commit = null, string $container = 'web', ?DateTimeInterface $startedAt = null, DateTimeInterface|false|null $seenAt = null, array $schemas = []): void
{
    $dir = config()->string('poe.data.releases_root').'/deployments';
    File::ensureDirectoryExists($dir);
    File::put("{$dir}/{$container}.json", (string) json_encode([
        'commit' => $commit ?? commitOf('a'),
        'release' => $release,
        'startedAt' => ($startedAt ?? now()->subDay())->format(DATE_ATOM),
        'seenAt' => $seenAt === false ? null : ($seenAt ?? now())->format(DATE_ATOM),
        'schemas' => $schemas,
    ]));
}

/** Have the app ship an extractor of this fingerprint. */
function fakeExtractor(string $fingerprint): void
{
    test()->partialMock(ExtractorFingerprint::class)
        ->shouldReceive('current')
        ->andReturn($fingerprint);
}

/**
 * Write a published passive tree (data.json, version.json and one atlas) under `$dir`,
 * stamped with `$patch`, the layout a release's public/tree/current carries.
 */
function fakePublishedTree(string $dir, string $patch, string $data = '{"nodes":{}}', string $atlas = 'atlas', ?string $hash = null): string
{
    File::ensureDirectoryExists($dir.'/assets');
    File::put($dir.'/data.json', $data);
    File::put($dir.'/assets/skills.webp', $atlas);
    File::put($dir.'/version.json', (string) json_encode(['v' => $hash ?? substr(hash('sha256', $patch), 0, 12), 'patch' => $patch]));

    return $dir;
}

/**
 * Capture a passive tree snapshot of `$patch` in the fake releases root, so an
 * archived tree of that patch can be drawn.
 */
function fakeTreeSnapshot(string $patch): void
{
    $source = fakePublishedTree(config()->string('poe.data.releases_root')."/sources/{$patch}", $patch);

    app(TreeSnapshots::class)->capture($source);
}

/**
 * A patch of the live game era other than the live patch itself (a later hotfix of
 * it), for stamping a build that belongs to the live era without being on its patch.
 * An extra segment keeps it under the live patch's era prefix, even when the live
 * patch is the bare prefix of the data-less suites.
 */
function sameEraPatch(): string
{
    return app(GameEra::class)->livePatchOrFail().'.7';
}

/**
 * Map an older game era ("0.4", patches "4.4.*") ahead of the configured live one and
 * return a patch of it, for stamping a build that is not of the live era.
 */
function olderEraPatch(): string
{
    config()->set('poe.eras', ['4.4' => '0.4', ...config()->array('poe.eras')]);

    return '4.4.3.1';
}

// The heaviest build pages render two passive-tree canvases at once and flake under
// the parallel run's 5s assertion timeout. A higher ceiling only hits genuinely slow
// cases (assertions wait for the condition), not the happy path.
pest()->browser()->timeout(20_000);
