<?php

use App\Jobs\StageGameData;
use App\Services\GameDataReleases;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/*
 * The release store: staged extractions under releases/<version>, the archives of
 * finished eras, pruning, and the tarballs CI downloads.
 */

test('version validation accepts dotted patch numbers only', function (string $version, bool $valid) {
    expect(GameDataReleases::isValidVersion($version))->toBe($valid);
})->with([
    ['4.5.4.3', true],
    ['4.5.3.1.7', true],
    ['4', false],
    ['4.5.4.3.staging', false],
    ['../../etc/passwd', false],
    ['4.5;rm -rf /', false],
    ['', false],
]);

test('a release stamped with a different patch does not count as staged', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0', patch: '4.5.4.3');

    expect(app(GameDataReleases::class)->has('4.5.5.0'))->toBeFalse();
});

test('only a staged release of a configured era can be served', function (string $release, string $reason) {
    fakeGameDataRoot();
    fakeGameDataRelease('5.0.0.1');

    expect(fn () => app(GameDataReleases::class)->prepareToServe($release, null))->toThrow(RuntimeException::class, $reason);
})->with([
    'not staged' => ['4.5.5.0', 'not staged'],
    'unmapped era' => ['5.0.0.1', 'no configured game era'],
]);

test('serving a new era freezes the outgoing release by its patch, which pruning then leaves alone', function (string $outgoing) {
    $root = fakeGameDataRoot();
    $uniques = fakePobUniquesRoot();
    config()->set('poe.eras', ['4.5' => '0.5', '5.0' => '1.0']);
    fakeGameDataRelease($outgoing);
    fakeGameDataRelease('5.0.0.1');
    File::ensureDirectoryExists($uniques);
    File::put("{$uniques}/current.json", '{"uniques":{}}');
    $releases = app(GameDataReleases::class);

    $releases->prepareToServe('5.0.0.1', $outgoing);
    $releases->prune(['5.0.0.1'], keep: 0);

    expect($releases->has($outgoing))->toBeFalse()
        ->and($releases->archivedVersions())->toBe(['4.5.5.0'])
        ->and(json_decode((string) File::get("{$root}/archive/4.5.5.0/public/tree/current/version.json"), true)['patch'])->toBe('4.5.5.0')
        ->and(File::get("{$root}/archive/4.5.5.0/pob-uniques/current.json"))->toBe('{"uniques":{}}');
})->with(['4.5.5.0', '4.5.5.0-20261218103000']);

test('an era keeps a single archive: freezing it again replaces the older one', function () {
    fakeGameDataRoot();
    fakePobUniquesRoot();
    config()->set('poe.eras', ['4.5' => '0.5', '5.0' => '1.0']);
    foreach (['4.5.5.0', '4.5.5.1', '5.0.0.1', '5.0.0.2'] as $version) {
        fakeGameDataRelease($version);
    }
    $releases = app(GameDataReleases::class);

    // 0.5 -> 1.0, a rollback onto a newer 0.5 release, then 1.0 again.
    $releases->prepareToServe('5.0.0.1', '4.5.5.0');
    $releases->prepareToServe('4.5.5.1', '5.0.0.1');
    $releases->prepareToServe('5.0.0.2', '4.5.5.1');

    expect($releases->archivedVersions())->toBe(['4.5.5.1', '5.0.0.1']);
});

test('serving a release of the same era freezes nothing', function () {
    $root = fakeGameDataRoot();
    fakeGameDataRelease('4.5.4.0');
    fakeGameDataRelease('4.5.5.0');

    app(GameDataReleases::class)->prepareToServe('4.5.5.0', '4.5.4.0');

    expect(File::exists("{$root}/archive"))->toBeFalse();
});

test('pruning keeps the releases in use plus the newest others', function () {
    $root = fakeGameDataRoot();
    config()->set('poe.data.keep_releases', 1);
    $releases = app(GameDataReleases::class);

    foreach (['4.5.0.0', '4.5.1.0', '4.5.2.0', '4.5.3.0', '4.5.4.0'] as $i => $version) {
        fakeGameDataRelease($version);
        File::put($releases->tarballPath($version), 'bytes');
        // Spread mtimes so "newest" is deterministic.
        touch($releases->releasePath($version), time() - (10 - $i));
    }

    // What the app served before v1.20, for a rollback to it.
    symlink('releases/4.5.0.0', "{$root}/current");

    // Removal order is newest-first after the kept ones.
    expect($releases->prune(['4.5.2.0'])['releases'])->toBe(['4.5.3.0', '4.5.1.0'])
        ->and($releases->releases())->toBe(['4.5.0.0', '4.5.2.0', '4.5.4.0'])
        ->and(File::exists($releases->tarballPath('4.5.1.0')))->toBeFalse();
});

test('pruning clears staging dirs an extraction abandoned, leaving a live run alone', function () {
    fakeGameDataRoot();
    $releases = app(GameDataReleases::class);

    File::ensureDirectoryExists($releases->stagingPath('4.5.4.0'));
    File::ensureDirectoryExists($releases->stagingPath('4.5.5.1'));
    // An extraction that died days ago, versus one writing right now.
    touch($releases->stagingPath('4.5.4.0'), now()->subDays(3)->getTimestamp());

    expect($releases->prune([])['staging'])->toBe(['4.5.4.0.staging'])
        ->and(File::isDirectory($releases->stagingPath('4.5.4.0')))->toBeFalse()
        ->and(File::isDirectory($releases->stagingPath('4.5.5.1')))->toBeTrue();
});

test('pruning clears a tarball whose release directory is gone', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0');
    $releases = app(GameDataReleases::class);

    File::put($releases->tarballPath('4.5.4.0'), 'bytes');
    File::put($releases->checksumPath('4.5.4.0'), 'checksum');
    File::put($releases->tarballPath('4.5.5.0'), 'bytes');

    expect($releases->prune(['4.5.5.0'])['artifacts'])->toBe(['4.5.4.0.tar.gz'])
        ->and(File::exists($releases->tarballPath('4.5.4.0')))->toBeFalse()
        ->and(File::exists($releases->checksumPath('4.5.4.0')))->toBeFalse()
        ->and(File::exists($releases->tarballPath('4.5.5.0')))->toBeTrue();
});

test('packing a staged release writes the tarball checksum sidecar', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0');
    $releases = app(GameDataReleases::class);

    // tar is faked; the tarball it would produce is planted by the fake.
    Process::fake(function ($process) use ($releases) {
        if ($process->command[0] === 'tar') {
            File::put($releases->tarballPath('4.5.5.0'), 'tarball-bytes');
        }

        return Process::result();
    });

    $checksum = $releases->pack('4.5.5.0');

    expect($checksum)->toBe(hash('sha256', 'tarball-bytes'))
        ->and($releases->checksum('4.5.5.0'))->toBe($checksum);

    Process::assertRan(fn ($process) => $process->command === [
        'tar', '-czf', $releases->tarballPath('4.5.5.0'),
        '-C', $releases->releasePath('4.5.5.0'),
        'public', 'resources',
    ]);
});

/*
 * The tarball download - how CI gets the release to test.
 */

test('a packed release tarball downloads with its exact bytes', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0');
    File::put(app(GameDataReleases::class)->tarballPath('4.5.5.0'), 'tarball-bytes');

    $response = $this->get('/api/data/releases/4.5.5.0.tar.gz')
        ->assertOk()
        ->assertDownload('4.5.5.0.tar.gz');

    expect(file_get_contents($response->baseResponse->getFile()->getPathname()))->toBe('tarball-bytes');
});

test('an unknown release tarball 404s', function () {
    fakeGameDataRoot();

    $this->get('/api/data/releases/4.5.5.0.tar.gz')->assertNotFound();
});

/*
 * Operator tooling.
 */

test('poe2:pack-release rebuilds a missing tarball from the release dir', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0');
    $releases = app(GameDataReleases::class);

    Process::fake(function ($process) use ($releases) {
        if ($process->command[0] === 'tar') {
            File::put($releases->tarballPath('4.5.5.0'), 'tarball-bytes');
        }

        return Process::result();
    });

    $this->artisan('poe2:pack-release', ['release' => '4.5.5.0'])->assertSuccessful();

    expect($releases->checksum('4.5.5.0'))->toBe(hash('sha256', 'tarball-bytes'));
});

test('poe2:pack-release fails for a version that is not staged', function () {
    fakeGameDataRoot();
    Process::fake();

    $this->artisan('poe2:pack-release', ['release' => '4.5.5.0'])->assertFailed();

    Process::assertNothingRan();
});

test('poe2:restage-data dispatches StageGameData for an explicit version, unforced', function () {
    fakeGameDataRoot();
    Bus::fake();

    $this->artisan('poe2:restage-data', ['version' => '4.5.5.0'])->assertSuccessful();

    Bus::assertDispatched(StageGameData::class, fn ($job) => $job->version === '4.5.5.0' && $job->force === false);
});

test('poe2:restage-data --force dispatches StageGameData with force set', function () {
    fakeGameDataRoot();
    Bus::fake();

    $this->artisan('poe2:restage-data', ['version' => '4.5.5.0', '--force' => true])->assertSuccessful();

    Bus::assertDispatched(StageGameData::class, fn ($job) => $job->version === '4.5.5.0' && $job->force === true);
});

test('poe2:restage-data defaults to the currently live version when none is given', function () {
    fakeGameDataRoot();
    fakeDeployment('4.5.5.0');
    Bus::fake();

    $this->artisan('poe2:restage-data')->assertSuccessful();

    Bus::assertDispatched(StageGameData::class, fn ($job) => $job->version === '4.5.5.0');
});

test('poe2:restage-data fails when no version is given and nothing is live', function () {
    fakeGameDataRoot();
    Bus::fake();

    $this->artisan('poe2:restage-data')->assertFailed();

    Bus::assertNotDispatched(StageGameData::class);
});

test('poe2:restage-data rejects a malformed version', function () {
    fakeGameDataRoot();
    Bus::fake();

    $this->artisan('poe2:restage-data', ['version' => '../evil'])->assertFailed();

    Bus::assertNotDispatched(StageGameData::class);
});
