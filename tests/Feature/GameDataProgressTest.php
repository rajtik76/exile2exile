<?php

use App\Jobs\StageGameData;
use App\Support\GameDataProgress;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia;

/*
 * The footer's read-out of a game-data refresh: every step of the release pipeline
 * records itself, and a step that dies without a word counts as failed.
 */

beforeEach(function () {
    $this->freezeSecond();
    Cache::flush();
});

function progress(): ?array
{
    return app(GameDataProgress::class)->current();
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
    'deploying' => [fn (GameDataProgress $progress) => $progress->deploying('1.0.0.1-20260101000000'), 29],
]);

test('a restart that has to wait overruns from the time it is due', function () {
    app(GameDataProgress::class)->deploying('1.0.0.1-20260101000000', now()->addMinutes(40));

    $this->travel(69)->minutes();
    expect(progress()['phase'])->toBe('deploying');

    $this->travel(2)->minutes();
    expect(progress()['phase'])->toBe('failed');
});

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
    fakeExtractor('aaaaaaaaaaaa');
    fakeGameDataRoot();
    Process::fake(['*' => Process::result(exitCode: 1)]);

    expect(fn () => app()->call([new StageGameData('4.5.5.0'), 'handle']))->toThrow(Exception::class);
    expect(progress())->toMatchArray(['phase' => 'failed', 'nextAt' => now()->addMinutes(15)->toIso8601String()]);
});
