<?php

declare(strict_types=1);

use App\Jobs\WarmGameDataCache;
use App\Pob\IconResolver;
use App\Support\TreeDataVersion;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

test('the warm-up command builds the gem indices into the cache', function () {
    fakeGameData(files: [
        'resources/poe2/ggpk/gems.json' => ['SkillGemAlpha' => ['name' => 'Alpha', 'kind' => 'active']],
        'resources/poe2/ggpk/gem_scaling.json' => ['SkillGemAlpha' => ['name' => 'Alpha', 'levels' => [], 'qualityStats' => []]],
        'resources/poe2/ggpk/gem_requirements.json' => [],
    ]);

    $this->artisan('poe2:warm-game-data')->assertSuccessful();

    // Served from the cache alone: the source file is gone.
    Storage::disk('game-data')->delete('resources/poe2/ggpk/gem_scaling.json');
    $resolver = new IconResolver(app(Repository::class), TreeDataVersion::cacheStamp());

    expect($resolver->gemScaling('SkillGemAlpha')['name'])->toBe('Alpha');
});

test('the warm-up command builds a release directory under the stamp its data will carry once live', function () {
    fakeGameData();
    $root = fakeGameDataRoot().'/releases/4.5.5.0.staging';
    $files = [
        'public/tree/current/version.json' => ['patch' => '4.5.5.0', 'data' => 'staged'],
        'resources/poe2/ggpk/gems.json' => ['SkillGemAlpha' => ['name' => 'Alpha', 'kind' => 'active']],
        'resources/poe2/ggpk/gem_scaling.json' => ['SkillGemAlpha' => ['name' => 'Alpha', 'levels' => [], 'qualityStats' => []]],
        'resources/poe2/ggpk/gem_requirements.json' => [],
    ];

    foreach ($files as $path => $contents) {
        File::ensureDirectoryExists(dirname("{$root}/{$path}"));
        File::put("{$root}/{$path}", (string) json_encode($contents));
    }

    $this->artisan('poe2:warm-game-data', ['--root' => $root])->assertSuccessful();

    // Served from the cache alone: neither the live disk nor the release holds the file.
    File::deleteDirectory($root);
    $resolver = new IconResolver(app(Repository::class), '4.5.5.0:staged');

    expect($resolver->gemScaling('SkillGemAlpha')['name'])->toBe('Alpha');
});

test('the warm-up command never builds a release directory under the data version override', function () {
    fakeGameData();
    config()->set('poe.data_version', 'pinned');
    $root = fakeGameDataRoot().'/releases/4.5.5.0.staging';
    File::ensureDirectoryExists($root.'/public/tree/current');
    File::put($root.'/public/tree/current/version.json', (string) json_encode(['patch' => '4.5.5.0', 'data' => 'staged']));

    $this->artisan('poe2:warm-game-data', ['--root' => $root])
        ->expectsOutputToContain('4.5.5.0:staged')
        ->assertSuccessful();
});

test('the warm-up command refuses a missing release directory', function () {
    $this->artisan('poe2:warm-game-data', ['--root' => '/nonexistent/release'])->assertFailed();
});

/**
 * Runs `$read` with room for some 32 MB more than is in use, then puts the limit back. PHP
 * may take 5 MB at once as it grows its table of classes, so a tighter limit kills the process.
 */
function withLittleMemory(Closure $read): mixed
{
    $limit = ini_set('memory_limit', (string) (memory_get_usage(true) + 32 * 1024 * 1024));

    try {
        return $read();
    } finally {
        ini_set('memory_limit', (string) $limit);
    }
}

test('a request that finds the cache gone and has no memory to build it leaves that to the queue', function () {
    Queue::fake();
    Log::spy();
    fakeGameData(files: [
        'resources/poe2/ggpk/gems.json' => ['SkillGemAlpha' => ['name' => 'Alpha', 'kind' => 'active']],
        'resources/poe2/ggpk/gem_scaling.json' => ['SkillGemAlpha' => ['name' => str_repeat('a', 8 * 1024 * 1024), 'levels' => []]],
        'resources/poe2/ggpk/gem_requirements.json' => [],
    ]);
    $resolver = fn (): IconResolver => new IconResolver(app(Repository::class), TreeDataVersion::cacheStamp());

    // Two readers, one warm-up.
    expect(withLittleMemory(fn () => $resolver()->gemScaling('SkillGemAlpha')))->toBeNull()
        ->and(withLittleMemory(fn () => $resolver()->gemScaling('SkillGemAlpha')))->toBeNull();
    Queue::assertPushedTimes(WarmGameDataCache::class, 1);
    Queue::assertPushed(WarmGameDataCache::class, fn (WarmGameDataCache $job): bool => $job->archive === null);
    Log::shouldHaveReceived('log')->once()->with('error', Mockery::type('string'));

    // Nothing of it stays: the gem is there once the cache is.
    $this->artisan('poe2:warm-game-data')->assertSuccessful();
    expect(withLittleMemory(fn () => $resolver()->gemScaling('SkillGemAlpha')))->not->toBeNull();
});

test('the queue warms the cache in a process of its own, an archive by its patch', function () {
    Process::fake();

    new WarmGameDataCache()->handle();
    new WarmGameDataCache('4.4.3.1')->handle();

    Process::assertRan(fn ($process): bool => array_slice($process->command, 1) === ['artisan', 'poe2:warm-game-data']);
    Process::assertRan(fn ($process): bool => array_slice($process->command, 1) === ['artisan', 'poe2:warm-game-data', '--archive=4.4.3.1']);
});

test('the warm-up command refuses a patch no archive is kept of', function () {
    $this->artisan('poe2:warm-game-data', ['--archive' => '9.9.9.9'])->assertFailed();
});

test('a broken unique definition is reported and stops neither the warm-up nor a sync', function (string $command) {
    Exceptions::fake();
    config()->set('app.commit', str_repeat('a', 40));
    fakeGameData();
    File::ensureDirectoryExists(fakePobUniquesRoot());
    File::put(config()->string('poe.pob_uniques.manual_path'), (string) json_encode([
        'Broken' => ['unique' => 'Broken', 'base' => 'Viper Cap', 'explicits' => [], 'choices' => [['id' => 'no-options']]],
    ]));
    Http::preventStrayRequests();
    Http::fake([
        'api.github.com/repos/*/contents/*' => Http::response([['type' => 'file', 'name' => 'helmet.lua', 'download_url' => 'https://raw.example/helmet.lua']]),
        'api.github.com/repos/*/commits/*' => Http::response(['sha' => 'fakecommit123']),
        'raw.example/helmet.lua' => Http::response("return {\n[[\nConstricting Command\nViper Cap\nUniqueIncreasedLife1\n]],\n}"),
    ]);

    $this->artisan($command)->assertSuccessful();

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'The unique definitions could not be built.');
})->with(['poe2:warm-game-data', 'poe2:sync-pob-uniques']);
