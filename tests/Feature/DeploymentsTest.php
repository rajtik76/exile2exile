<?php

declare(strict_types=1);

use App\Jobs\RestartWebApp;
use App\Services\Deployments;
use App\Services\GameDataReleases;
use App\Services\ReleaseValidations;
use App\Support\GameDataProgress;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;

/*
 * Which release a container of the web app serves, what the site serves as a whole, and
 * what has to stay on disk for it.
 */

beforeEach(function () {
    $this->freezeSecond();
    Cache::flush();
    $this->root = fakeGameDataRoot();
    fakePobUniquesRoot();
    config()->set('app.commit', commitOf('a'));
    $this->base = storage_path('framework/testing/attach-'.getmypid());
    File::deleteDirectory($this->base);
    app()->setBasePath($this->base);
    app()->usePublicPath($this->base.'/public');
});

function approve(string $release, string $commit = 'a'): void
{
    fakeGameDataRelease($release);
    app(ReleaseValidations::class)->approve(commitOf($commit), $release);
}

test('a container attaches the newest extraction approved for its commit', function () {
    approve('4.5.5.4-20261218103000');
    approve('0.5.5.4-20261219103000');
    approve('0.5.5.5-20261220103000', commit: 'b');

    $this->artisan('poe2:attach-game-data')->assertSuccessful();

    $release = "{$this->root}/releases/0.5.5.4-20261219103000";
    expect(readlink($this->base.'/public/tree/current'))->toBe("{$release}/public/tree/current")
        ->and(readlink($this->base.'/public/icons/poe2'))->toBe("{$release}/public/icons/poe2")
        ->and(readlink($this->base.'/resources/poe2/ggpk'))->toBe("{$release}/resources/poe2/ggpk")
        ->and(app(Deployments::class)->own()->commit)->toBe(commitOf('a'));
});

test('the patch approved last wins, even when the other one was extracted later', function () {
    approve('4.5.5.0-20261218103000');
    $this->travel(6)->hours();
    approve('4.5.6.0-20261218100000');

    expect(app(ReleaseValidations::class)->approvedRelease(commitOf('a')))->toBe('4.5.6.0-20261218100000');
});

test('of one patch the newest extraction wins, whichever was approved last', function () {
    approve('4.5.5.0-20261218113000');
    $this->travel(1)->hours();
    approve('4.5.5.0-20261218103000');

    expect(app(ReleaseValidations::class)->approvedRelease(commitOf('a')))->toBe('4.5.5.0-20261218113000');
});

test('a container that starts again keeps its release, whatever was approved meanwhile', function () {
    approve('4.5.5.0-20261218103000');
    $this->artisan('poe2:attach-game-data')->assertSuccessful();
    approve('4.5.5.0-20261219103000');
    app(ReleaseValidations::class)->reject(commitOf('a'), '4.5.5.0-20261218103000');

    $this->artisan('poe2:attach-game-data')->assertSuccessful();

    expect(readlink($this->base.'/public/tree/current'))->toContain('4.5.5.0-20261218103000');
});

test('a container without approved data does not start', function (Closure $given) {
    approve('4.5.5.0', commit: 'b');
    $given();

    $this->artisan('poe2:attach-game-data')->assertFailed();

    expect(app(Deployments::class)->own())->toBeNull()
        ->and(file_exists($this->base.'/public/tree/current'))->toBeFalse();
})->with([
    'nothing for its commit' => [fn () => null],
    'only a rejected release' => [fn () => app(ReleaseValidations::class)->reject(commitOf('a'), '4.5.5.0')],
    'its release gone from the disk' => [fn () => app(ReleaseValidations::class)->approve(commitOf('a'), '4.5.4.0')],
    'commit unknown' => [fn () => config()->set('app.commit', 'unknown')],
]);

test('the first deploy takes over the release the app served before', function () {
    fakeGameDataRelease('4.5.5.0');
    symlink('releases/4.5.5.0', "{$this->root}/current");

    expect(app(Deployments::class)->serving()->release)->toBe('4.5.5.0');
    $this->artisan('poe2:attach-game-data')->assertSuccessful();

    expect(app(Deployments::class)->own()->release)->toBe('4.5.5.0')
        ->and(app(ReleaseValidations::class)->approvedRelease(commitOf('a')))->toBe('4.5.5.0');
});

test('a server without any data starts, so that it can get its first', function () {
    $this->artisan('poe2:attach-game-data')->assertSuccessful();

    expect(app(Deployments::class)->serving())->toBeNull();
});

test('real directories are replaced only with --force', function () {
    approve('4.5.5.0');
    File::ensureDirectoryExists($this->base.'/public/tree/current');

    $this->artisan('poe2:attach-game-data')->assertFailed();
    expect(is_link($this->base.'/public/tree/current'))->toBeFalse();

    $this->artisan('poe2:attach-game-data', ['--force' => true])->assertSuccessful();
    expect(is_link($this->base.'/public/tree/current'))->toBeTrue();
});

test('the site serves the container started last among the living ones', function (array $new, string $serving) {
    fakeDeployment('4.5.4.0', commitOf('a'), 'old', now()->subDay());
    fakeDeployment('4.5.5.0', commitOf('b'), 'new', now()->subMinutes(10), ...$new);

    expect(app(Deployments::class)->servingVersion())->toBe($serving);
})->with([
    'both alive' => [[], '4.5.5.0'],
    'the new one still starting' => [['seenAt' => false], '4.5.4.0'],
    'the new one removed' => [fn (): array => ['seenAt' => now()->subMinutes(4)], '4.5.4.0'],
]);

test('while no container runs, the one seen last counts', function () {
    fakeDeployment('4.5.4.0', container: 'rolled-back', startedAt: now()->subHour(), seenAt: now()->subMinutes(10));
    fakeDeployment('4.5.5.0', container: 'broken', startedAt: now()->subMinutes(50), seenAt: now()->subMinutes(40));

    expect(app(Deployments::class)->servingVersion())->toBe('4.5.4.0');
});

test('the first sign of life of a container with new data ends the refresh', function (string $previous, ?string $phase) {
    approve('4.5.5.0');
    fakeDeployment($previous, commitOf('b'), 'old');
    $deployments = app(Deployments::class);
    $deployments->attach();

    $deployments->beat();

    expect(app(GameDataProgress::class)->current()['phase'] ?? null)->toBe($phase)
        ->and($deployments->serving()->commit)->toBe(commitOf('a'));
})->with([
    'new data' => ['4.5.4.0', 'updated'],
    'the same data' => ['4.5.5.0', null],
]);

test('a container looks once for data approved while it was starting, when its deploy is over', function () {
    Queue::fake();
    approve('4.5.5.0');
    $deployments = app(Deployments::class);
    $deployments->attach();
    $this->travel(2)->minutes();
    approve('4.5.6.0');

    $deployments->beat();
    $deployments->beat();

    expect($deployments->waitingRelease())->toBe('4.5.6.0');
    Queue::assertPushed(RestartWebApp::class, 1);
    Queue::assertPushed(fn (RestartWebApp $job): bool => $job->delay->equalTo(now()->addMinutes(8)));
});

test('of a commit restarted patch after patch only the last release stays', function () {
    config()->set('poe.data.keep_releases', 0);

    foreach (['4.5.3.0' => 30, '4.5.4.0' => 20, '4.5.5.0' => 10] as $release => $days) {
        fakeGameDataRelease($release);
        fakeDeployment($release, container: "web-{$days}", startedAt: now()->subDays($days), seenAt: $days === 10 ? now() : now()->subDays($days - 10));
    }

    $this->artisan('poe2:prune-game-data')->assertSuccessful();

    expect(app(GameDataReleases::class)->releases())->toBe(['4.5.5.0']);
});

test('pruning spares what serves, starts, waits for its deploy or may come back', function () {
    config()->set('poe.data.keep_releases', 0);
    config()->set('poe.data.keep_deployments', 2);

    foreach (['4.5.0.0', '4.5.1.0', '4.5.2.0', '4.5.3.0', '4.5.4.0', '4.5.5.0'] as $release) {
        fakeGameDataRelease($release);
    }

    $gone = now()->subDays(2);
    fakeDeployment('4.5.0.0', commitOf('0'), 'forgotten', now()->subDays(40), $gone);
    fakeDeployment('4.5.1.0', commitOf('1'), 'draining', now()->subDays(30));
    fakeDeployment('4.5.2.0', commitOf('2'), 'rollback', now()->subDays(20), $gone);
    fakeDeployment('4.5.3.0', commitOf('3'), 'serving', now()->subDays(10));
    $validations = app(ReleaseValidations::class);
    $validations->ask(commitOf('4'), '4.5.4.0');
    $validations->reject(commitOf('5'), '4.5.5.0');

    $this->artisan('poe2:prune-game-data')
        ->expectsOutput('removed 4.5.0.0')
        ->expectsOutput('removed 4.5.5.0')
        ->assertSuccessful();

    expect(app(GameDataReleases::class)->releases())->toBe(['4.5.1.0', '4.5.2.0', '4.5.3.0', '4.5.4.0'])
        ->and(File::exists("{$this->root}/deployments/forgotten.json"))->toBeFalse()
        ->and(File::exists("{$this->root}/deployments/rollback.json"))->toBeTrue();
});

test('deploys that never got healthy do not push out what a rollback needs', function () {
    config()->set('poe.data.keep_releases', 0);
    config()->set('poe.data.keep_deployments', 2);

    foreach (['4.5.0.0', '4.5.1.0', '4.5.2.0', '4.5.3.0'] as $release) {
        fakeGameDataRelease($release);
    }

    fakeDeployment('4.5.0.0', commitOf('0'), 'rollback', now()->subDays(20), now()->subDays(10));
    fakeDeployment('4.5.1.0', commitOf('1'), 'serving', now()->subDays(10));
    fakeDeployment('4.5.2.0', commitOf('2'), 'broken', now()->subDays(3), seenAt: false);
    fakeDeployment('4.5.3.0', commitOf('0'), 'broken-too', now()->subDays(2), seenAt: false);

    $this->artisan('poe2:prune-game-data')->assertSuccessful();

    expect(app(GameDataReleases::class)->releases())->toBe(['4.5.0.0', '4.5.1.0']);
});

test('old verdicts go, except those of the commits deployed last', function () {
    approve('4.5.5.0', commit: 'a');
    approve('4.5.5.0', commit: 'b');
    fakeDeployment('4.5.5.0', commitOf('a'), seenAt: now()->addDays(31));

    $this->travel(31)->days();
    $this->artisan('poe2:prune-game-data')->assertSuccessful();

    $validations = app(ReleaseValidations::class);
    expect($validations->approvedAt(commitOf('a')))->not->toBeNull()
        ->and($validations->approvedAt(commitOf('b')))->toBeNull();
});
