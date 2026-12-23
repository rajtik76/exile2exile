<?php

use App\Console\Commands\WatchPoe2Patch;
use App\Jobs\StageGameData;
use App\Jobs\TriggerContractRun;
use App\Jobs\WarmGameDataCache;
use App\Services\ExtractorFingerprint;
use App\Services\GameDataReleases;
use App\Support\GameDataProgress;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia;

/*
 * The footer's read-out of a game-data refresh: every step of the release pipeline
 * records itself, and a step that dies without a word counts as failed.
 */

beforeEach(function () {
    $this->freezeSecond();
    Cache::flush();
    config()->set('poe.data.activate_token', 'secret-token');
});

function progress(): ?array
{
    return app(GameDataProgress::class)->current();
}

function shippedExtractor(string $fingerprint): void
{
    test()->mock(ExtractorFingerprint::class, function ($mock) use ($fingerprint): void {
        $mock->shouldReceive('current')->andReturn($fingerprint);
        $mock->shouldReceive('isOutdated')->andReturnUsing(fn (?string $stamped): bool => $stamped !== $fingerprint);
    });
}

test('nothing is shown while no refresh runs', function () {
    expect(progress())->toBeNull();
});

test('every page carries the refresh', function () {
    app(GameDataProgress::class)->extracting();

    $this->get(route('planner.create'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('dataProgress', ['phase' => 'extracting', 'since' => now()->toIso8601String(), 'nextAt' => null]));
});

test('a phase that overruns counts as failed, with the next try of the watcher', function (Closure $record, int $minutes) {
    $progress = app(GameDataProgress::class);
    $retryAt = now()->addHours(6);
    $progress->queued(now(), $retryAt);
    $record($progress);

    $this->travel($minutes)->minutes();
    expect(progress()['phase'])->not->toBe('failed');

    $this->travel(2)->minutes();
    expect(progress())->toMatchArray(['phase' => 'failed', 'nextAt' => $retryAt->toIso8601String()]);
})->with([
    'queued' => [fn () => null, 14],
    'extracting' => [fn (GameDataProgress $progress) => $progress->extracting(), 39],
    'checking' => [fn (GameDataProgress $progress) => $progress->checking('1.0.0.1-20260101000000'), 29],
]);

test('an outcome is shown for a while only', function () {
    app(GameDataProgress::class)->updated();
    expect(progress()['phase'])->toBe('updated');
    $this->travel(61)->minutes();
    expect(progress())->toBeNull();

    app(GameDataProgress::class)->failed(now()->addMinutes(15));
    expect(progress()['nextAt'])->toBe(now()->addMinutes(15)->toIso8601String());
    $this->travel(16)->minutes();
    expect(progress())->toMatchArray(['phase' => 'failed', 'nextAt' => null]);
    $this->travel(1)->days();
    expect(progress())->toBeNull();
});

test('a failed extraction says when it is tried again', function () {
    fakeGameDataRoot();
    Process::fake(['*' => Process::result(exitCode: 1)]);

    expect(fn () => app()->call([new StageGameData('4.5.5.0'), 'handle']))->toThrow(Exception::class);
    expect(progress())->toMatchArray(['phase' => 'failed', 'nextAt' => now()->addMinutes(15)->toIso8601String()]);
});

test('the refresh waits for CI once CI was asked, and not where it is not configured', function () {
    Http::fake();
    config()->set('services.github.token', 'token');
    app()->call([new TriggerContractRun('4.5.5.0', 'cafe'), 'handle']);
    expect(progress()['phase'])->toBe('checking');

    config()->set('services.github.token', '');
    app()->call([new TriggerContractRun('4.5.5.0', 'cafe'), 'handle']);
    expect(progress())->toBeNull();
});

test('a release that never gets to CI is a failed refresh', function () {
    app(GameDataProgress::class)->extracting();
    new WarmGameDataCache()->failed();
    expect(progress()['phase'])->toBe('extracting');

    new WarmGameDataCache('/some/release')->failed();
    expect(progress()['phase'])->toBe('failed');
});

test('activation ends the refresh', function () {
    Bus::fake([WarmGameDataCache::class]);
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0');
    app(GameDataProgress::class)->checking('4.5.5.0');

    $this->withToken('secret-token')->postJson('/api/data/activate', ['release' => '4.5.5.0'])->assertOk();

    expect(progress()['phase'])->toBe('updated');
});

test('CI rejects the release it was asked to check, no other', function () {
    app(GameDataProgress::class)->checking('4.5.5.0-20260101000000');

    $this->withToken('secret-token')->postJson('/api/data/reject', ['release' => '4.5.4.0'])
        ->assertOk()->assertJson(['status' => 'ignored']);
    expect(progress()['phase'])->toBe('checking');

    $this->withToken('secret-token')->postJson('/api/data/reject', ['release' => '4.5.5.0-20260101000000'])
        ->assertOk()->assertJson(['status' => 'rejected']);
    expect(progress()['phase'])->toBe('failed');
});

test('a rejection needs the token', function () {
    app(GameDataProgress::class)->checking('4.5.5.0');

    $this->withToken('wrong')->postJson('/api/data/reject', ['release' => '4.5.5.0'])->assertUnauthorized();

    expect(progress()['phase'])->toBe('checking');
});

test('a deploy with another extractor announces the re-extraction, once it is not tried yet', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0', extractor: 'aaaaaaaaaaaa');
    app(GameDataReleases::class)->activate('4.5.5.0');

    shippedExtractor('aaaaaaaaaaaa');
    $this->artisan('poe2:announce-extraction')->assertSuccessful();
    expect(progress())->toBeNull();

    shippedExtractor('bbbbbbbbbbbb');
    $this->artisan('poe2:announce-extraction')->assertSuccessful();
    expect(progress())->toMatchArray(['phase' => 'queued', 'nextAt' => now()->addMinutes(5)->toIso8601String()]);

    app(GameDataProgress::class)->clear();
    Cache::put(WatchPoe2Patch::retryKey('4.5.5.0', app(ExtractorFingerprint::class)), 'tried');
    $this->artisan('poe2:announce-extraction')->assertSuccessful();
    expect(progress())->toBeNull();
});
