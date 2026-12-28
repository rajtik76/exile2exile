<?php

use App\Jobs\StageGameData;
use App\Models\PatchRelease;
use App\Services\ExtractorFingerprint;
use App\Services\Poe2PatchServer;
use App\Support\GameDataProgress;
use App\Support\Poe2PatchStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

/*
 * poe2:prepare-game-data: the extraction service asks for new data when its extractor is not
 * the one the live data comes from.
 */

beforeEach(function () {
    Cache::flush();
    Queue::fake();
    fakeGameDataRoot();
});

function fakeLiveRelease(string $release, ?string $extractor): void
{
    fakeGameDataRelease($release, extractor: $extractor);
    symlink("releases/{$release}", config()->string('poe.data.releases_root').'/current');
}

function newestPatch(string $version): void
{
    PatchRelease::create(['version' => $version]);
    app(Poe2PatchStatus::class)->record($version);
}

test('live data of the shipped extractor is left alone', function () {
    fakeExtractor('aaaaaaaaaaaa');
    fakeLiveRelease('4.5.3.1.7', 'aaaaaaaaaaaa');

    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('live data of another extractor is extracted anew, once per interval and extractor', function (?string $stamped) {
    fakeLiveRelease('4.5.3.1.7', $stamped);
    newestPatch('4.5.3.1.7');

    fakeExtractor('bbbbbbbbbbbb');
    $this->artisan('poe2:prepare-game-data')->assertSuccessful();
    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    Queue::assertPushed(StageGameData::class, 1);
    expect(app(GameDataProgress::class)->current()['phase'])->toBe('queued');

    fakeExtractor('cccccccccccc');
    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    Queue::assertPushed(StageGameData::class, 2);

    $this->travel(361)->minutes();
    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    Queue::assertPushed(StageGameData::class, 3);
})->with(['another extractor' => 'aaaaaaaaaaaa', 'no stamp' => null]);

test('a web app deployed first does not use up the try of the new extractor', function () {
    fakeExtractor('bbbbbbbbbbbb');
    fakeLiveRelease('4.5.3.1.7', 'aaaaaaaaaaaa');
    newestPatch('4.5.3.2.0');
    $this->mock(Poe2PatchServer::class)->shouldReceive('currentVersion')->andReturn('4.5.3.2.0');

    $this->artisan('poe2:watch-patch')->assertSuccessful();
    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    expect(Queue::pushed(StageGameData::class)->pluck('version')->all())->toBe(['4.5.3.2.0', '4.5.3.2.0']);
});

test('the newest patch is extracted instead of the live one, unless it is on hold', function (string $newest, string $staged) {
    fakeExtractor('bbbbbbbbbbbb');
    fakeLiveRelease('4.5.3.1.7', 'aaaaaaaaaaaa');
    newestPatch($newest);

    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    expect(Queue::pushed(StageGameData::class)->pluck('version')->all())->toBe([$staged]);
})->with([
    'about to go live' => ['4.5.3.2.0', '4.5.3.2.0'],
    'on hold, its era unmapped' => ['5.0.0.1', '4.5.3.1.7'],
]);

test('nothing is asked for when the shipped extractor cannot be told', function () {
    app()->offsetUnset(ExtractorFingerprint::class);
    Process::fake(fn () => Process::result(errorOutput: 'node: not found', exitCode: 127));
    fakeLiveRelease('4.5.3.1.7', 'aaaaaaaaaaaa');

    $this->artisan('poe2:prepare-game-data')->assertFailed();

    Queue::assertNothingPushed();
});

test('a server without any live data waits for the patch watcher', function () {
    fakeExtractor('aaaaaaaaaaaa');

    $this->artisan('poe2:prepare-game-data')->assertSuccessful();

    Queue::assertNothingPushed();
});
