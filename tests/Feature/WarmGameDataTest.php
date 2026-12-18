<?php

declare(strict_types=1);

use App\Jobs\WarmGameDataCache;
use App\Pob\IconResolver;
use App\Support\TreeDataVersion;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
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

test('the warm-up job runs the command in its own process', function () {
    Process::fake();

    (new WarmGameDataCache)->handle();

    Process::assertRan(fn (PendingProcess $process): bool => in_array('poe2:warm-game-data', (array) $process->command, true));
});

test('the warm-up job passes a release directory on to the command', function () {
    Process::fake();

    new WarmGameDataCache('/releases/4.5.5.0.staging')->handle();

    Process::assertRan(fn (PendingProcess $process): bool => in_array('--root=/releases/4.5.5.0.staging', (array) $process->command, true));
});
