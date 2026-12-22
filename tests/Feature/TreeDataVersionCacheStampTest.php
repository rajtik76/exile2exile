<?php

use App\Services\GameDataDirectories;
use App\Support\TreeDataVersion;
use Illuminate\Support\Facades\File;

/** A fresh temp dir under this test's own root, removed after each test. */
function stampTestDir(string $name): string
{
    return storage_path('framework/testing/tree-data-version/'.$name.'-'.uniqid());
}

/** Point the app's public path at a temp dir holding a stamped tree, and return the dir. */
function stampedPublicPath(array $stamp): string
{
    $public = stampTestDir('public');
    File::ensureDirectoryExists($public.'/tree/current');
    File::put($public.'/tree/current/version.json', (string) json_encode($stamp));
    app()->usePublicPath($public);

    return $public;
}

afterEach(function () {
    File::deleteDirectory(storage_path('framework/testing/tree-data-version'));
});

test('the cache stamp is read from version.json at runtime, so swapped data moves it', function () {
    config()->set('poe.data_version', null);
    $public = stampedPublicPath(['v' => 'tree11111111', 'data' => 'data22222222', 'patch' => '0.5.5.10']);

    expect(TreeDataVersion::cacheStamp())->toBe('0.5.5.10:data22222222');

    // A same-patch re-extraction swaps the data in place; no config rebuild follows.
    File::put($public.'/tree/current/version.json', (string) json_encode(['v' => 'tree11111111', 'data' => 'data33333333', 'patch' => '0.5.5.10']));

    expect(TreeDataVersion::cacheStamp())->toBe('0.5.5.10:data33333333');
});

test('the POE_DATA_VERSION override wins over the stamp', function () {
    stampedPublicPath(['v' => 'tree11111111', 'data' => 'data22222222', 'patch' => '0.5.5.10']);
    config()->set('poe.data_version', 'forced');

    expect(TreeDataVersion::cacheStamp())->toBe('forced');
});

test('a published tree stamp carries the extracted-data fingerprint', function () {
    $dir = stampTestDir('tree');
    File::ensureDirectoryExists($dir);
    File::put($dir.'/version.json', (string) json_encode(['v' => 'tree11111111', 'data' => 'data22222222', 'extractor' => 'extr33333333', 'patch' => '0.5.5.10']));

    expect(app(GameDataDirectories::class)->treeStamp($dir))
        ->toBe(['patch' => '0.5.5.10', 'hash' => 'tree11111111', 'data' => 'data22222222', 'extractor' => 'extr33333333']);
});

test('a tree stamp from before the fingerprint falls back to the tree hash for its data', function () {
    $dir = stampTestDir('tree');
    File::ensureDirectoryExists($dir);
    File::put($dir.'/version.json', (string) json_encode(['v' => 'tree11111111', 'patch' => '0.5.5.10']));

    expect(app(GameDataDirectories::class)->treeStamp($dir)['data'])->toBe('tree11111111');
});
