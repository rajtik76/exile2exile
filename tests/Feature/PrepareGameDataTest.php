<?php

use App\Jobs\ReturnExtractionService;
use App\Jobs\StageGameData;
use App\Jobs\TriggerContractRun;
use App\Models\PatchRelease;
use App\Services\ExtractorFingerprint;
use App\Services\GameDataReleases;
use App\Services\Poe2PatchServer;
use App\Services\ReleaseValidations;
use App\Support\GameDataProgress;
use App\Support\Poe2PatchStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

/*
 * poe2:prepare-game-data: what the extraction service does next for its commit. The site
 * runs commit a..., the service commit b... unless a test says otherwise.
 */

beforeEach(function () {
    $this->freezeSecond();
    Cache::flush();
    Queue::fake();
    fakeGameDataRoot();
    fakeExtractor('aaaaaaaaaaaa');
    config()->set('app.commit', commitOf('b'));
});

function fakeLiveRelease(string $release, ?string $extractor = 'aaaaaaaaaaaa'): void
{
    fakeGameDataRelease($release, extractor: $extractor);
    fakeDeployment($release);
}

function newestPatch(string $version): void
{
    PatchRelease::create(['version' => $version]);
    app(Poe2PatchStatus::class)->record($version);
}

function stagedPatches(): array
{
    return Queue::pushed(StageGameData::class)->pluck('version')->all();
}

test('a new commit asks for a check with the live data, quietly when its extractor built it', function (string $extractor, ?string $phase) {
    fakeExtractor($extractor);
    fakeLiveRelease('4.5.3.1.7');

    $this->artisan('poe2:prepare-game-data')->assertSuccessful();
    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    expect(stagedPatches())->toBe(['4.5.3.1.7'])
        ->and(app(GameDataProgress::class)->current()['phase'] ?? null)->toBe($phase);
})->with([
    'the same extractor' => ['aaaaaaaaaaaa', null],
    'another extractor' => ['bbbbbbbbbbbb', 'queued'],
]);

test('each commit has a try of its own, and another one once the interval is over', function () {
    fakeLiveRelease('4.5.3.1.7');
    $this->artisan('poe2:prepare-game-data');

    config()->set('app.commit', commitOf('c'));
    $this->artisan('poe2:prepare-game-data');
    expect(stagedPatches())->toHaveCount(2);

    $this->travel(361)->minutes();
    $this->artisan('poe2:prepare-game-data');
    expect(stagedPatches())->toHaveCount(3);
});

test('a web app asking for the patch does not use up the try of the service', function () {
    fakeLiveRelease('4.5.3.1.7');
    newestPatch('4.5.3.2.0');
    $this->mock(Poe2PatchServer::class)->shouldReceive('currentVersion')->andReturn('4.5.3.2.0');

    $this->artisan('poe2:watch-patch')->assertSuccessful();
    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    expect(stagedPatches())->toBe(['4.5.3.2.0', '4.5.3.2.0']);
});

test('a new commit is checked with the newest patch, unless that is on hold', function (string $newest, string $staged) {
    fakeLiveRelease('4.5.3.1.7');
    newestPatch($newest);

    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    expect(stagedPatches())->toBe([$staged]);
})->with([
    'about to go live' => ['4.5.3.2.0', '4.5.3.2.0'],
    'on hold, its era unmapped' => ['5.0.0.1', '4.5.3.1.7'],
]);

test('a commit that fails with the newest patch is tried with the live one, then gives way', function () {
    fakeLiveRelease('4.5.3.1.7');
    newestPatch('4.5.3.2.0');
    $validations = app(ReleaseValidations::class);

    $validations->reject(commitOf('b'), '4.5.3.2.0');
    $this->artisan('poe2:prepare-game-data');
    expect(stagedPatches())->toBe(['4.5.3.1.7']);
    Queue::assertNotPushed(ReturnExtractionService::class);

    $validations->reject(commitOf('b'), '4.5.3.1.7');
    $this->artisan('poe2:prepare-game-data');
    $this->artisan('poe2:prepare-game-data');

    expect(stagedPatches())->toHaveCount(1);
    Queue::assertPushed(ReturnExtractionService::class, 1);
    Queue::assertPushed(fn (ReturnExtractionService $job): bool => $job->from === commitOf('b') && $job->to === commitOf('a'));
});

test('a commit whose data could not be downloaded stays, and is tried again hours later', function () {
    fakeLiveRelease('4.5.3.1.7');
    newestPatch('4.5.3.2.0');
    $validations = app(ReleaseValidations::class);

    $this->artisan('poe2:prepare-game-data');
    $validations->postpone(commitOf('b'), '4.5.3.2.0');
    $this->artisan('poe2:prepare-game-data');
    expect(stagedPatches())->toBe(['4.5.3.2.0', '4.5.3.1.7']);

    $validations->postpone(commitOf('b'), '4.5.3.1.7');
    $this->artisan('poe2:prepare-game-data');
    expect(stagedPatches())->toHaveCount(2);

    $this->travel(361)->minutes();
    $this->artisan('poe2:prepare-game-data');
    expect(stagedPatches())->toBe(['4.5.3.2.0', '4.5.3.1.7', '4.5.3.2.0']);
    Queue::assertNotPushed(ReturnExtractionService::class);
});

test('a patch just released is left to spread before it is extracted', function (int $age, int $wait) {
    fakeLiveRelease('4.5.3.1.7');
    newestPatch('4.5.3.2.0');
    $this->travel($age)->minutes();

    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    Queue::assertPushed(fn (StageGameData $job): bool => $job->version === '4.5.3.2.0' && $job->delay->equalTo(now()->addMinutes($wait)));
})->with(['released 3 minutes ago' => [3, 7], 'released an hour ago' => [60, 0]]);

test('an approved commit waits for its deploy, and gives way when the site runs another one after all', function () {
    fakeLiveRelease('4.5.3.1.7');
    app(ReleaseValidations::class)->approve(commitOf('b'), '4.5.3.1.7');

    $this->artisan('poe2:prepare-game-data');
    Queue::assertNothingPushed();

    $this->travel(61)->minutes();
    $this->artisan('poe2:prepare-game-data');
    Queue::assertPushed(ReturnExtractionService::class, 1);
});

test('the newest patch can be asked for again once the commit of the site is back, not before', function () {
    fakeLiveRelease('4.5.3.1.7');
    newestPatch('4.5.3.2.0');
    $this->mock(Poe2PatchServer::class)->shouldReceive('currentVersion')->andReturn('4.5.3.2.0');
    $this->artisan('poe2:watch-patch');
    app(ReleaseValidations::class)->reject(commitOf('b'), '4.5.3.2.0');
    app(ReleaseValidations::class)->reject(commitOf('b'), '4.5.3.1.7');

    $this->artisan('poe2:prepare-game-data');
    $this->artisan('poe2:watch-patch');
    expect(stagedPatches())->toHaveCount(1);

    config()->set('app.commit', commitOf('a'));
    $this->artisan('poe2:prepare-game-data');
    $this->artisan('poe2:watch-patch');
    expect(stagedPatches())->toHaveCount(2);

    $this->artisan('poe2:prepare-game-data');
    $this->artisan('poe2:watch-patch');
    expect(stagedPatches())->toHaveCount(2);
});

test('the commit the site runs has nothing to prepare', function (bool $newPatch) {
    config()->set('app.commit', commitOf('a'));
    fakeLiveRelease('4.5.3.1.7');

    if ($newPatch) {
        newestPatch('4.5.3.2.0');
    }

    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    Queue::assertNothingPushed();
})->with(['on the newest patch' => false, 'a new patch the watcher asks for' => true]);

test('a patch just staged is not asked for again while CI has yet to be asked', function () {
    config()->set('app.commit', commitOf('a'));
    fakeLiveRelease('4.5.3.1.7');
    newestPatch('4.5.3.2.0');
    fakeGameDataRelease('4.5.3.2.0', extractor: 'aaaaaaaaaaaa');
    File::put(app(GameDataReleases::class)->checksumPath('4.5.3.2.0'), "cafe\n");

    app()->call(new StageGameData('4.5.3.2.0')->handle(...));
    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    Queue::assertPushed(TriggerContractRun::class, 1);
    Queue::assertNotPushed(StageGameData::class);
});

test('the commit the site runs catches up', function (string $liveExtractor, bool $staged, string $asked) {
    config()->set('app.commit', commitOf('a'));
    fakeLiveRelease('4.5.3.1.7', $liveExtractor);

    if ($staged) {
        newestPatch('4.5.3.2.0');
        fakeGameDataRelease('4.5.3.2.0', extractor: 'aaaaaaaaaaaa');
    }

    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    expect(stagedPatches())->toBe([$asked]);
})->with([
    'on data of another extractor' => ['bbbbbbbbbbbb', false, '4.5.3.1.7'],
    'on a patch extracted while it was being deployed' => ['aaaaaaaaaaaa', true, '4.5.3.2.0'],
]);

test('nothing is asked for without a known extractor and commit', function (Closure $break) {
    fakeLiveRelease('4.5.3.1.7');
    $break();

    $this->artisan('poe2:prepare-game-data')->assertFailed();

    Queue::assertNothingPushed();
})->with([
    'extractor' => [function (): void {
        app()->offsetUnset(ExtractorFingerprint::class);
        Process::fake(fn () => Process::result(errorOutput: 'node: not found', exitCode: 127));
    }],
    'commit' => [fn () => config()->set('app.commit', 'unknown')],
]);

test('a server without any live data waits for the patch watcher', function () {
    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    Queue::assertNothingPushed();
});
