<?php

use App\Enums\ValidationVerdict;
use App\Jobs\BackUpRawPatch;
use App\Jobs\SendDiscordUnmappedEraNotification;
use App\Jobs\StageGameData;
use App\Jobs\TriggerContractRun;
use App\Services\ExtractionRequests;
use App\Services\ExtractorFingerprint;
use App\Services\GameDataReleases;
use App\Services\ReleaseValidations;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

/*
 * StageGameData: extract into releases/<version>.staging, publish it as the
 * release, pack a tarball, and dispatch CI validation.
 */

function fakeRefreshData(): void
{
    Process::fake(function ($process) {
        if ($process->command[0] === 'npm') {
            $out = $process->environment['DATA_OUT'];
            File::ensureDirectoryExists($out.'/public/tree/current');
            File::put($out.'/public/tree/current/version.json', (string) json_encode([
                'v' => 'stub', 'patch' => $process->environment['PATCH'],
            ]));
        }

        if ($process->command[0] === 'tar') {
            File::put($process->command[2], 'tarball-bytes');
        }

        return Process::result();
    });
}

beforeEach(fn () => fakeExtractor('aaaaaaaaaaaa'));

test('staging a new version extracts, packs and dispatches CI validation', function () {
    fakeGameDataRoot();
    fakeRefreshData();
    Bus::fake([TriggerContractRun::class]);

    app()->call([new StageGameData('4.5.5.0'), 'handle']);

    $releases = app(GameDataReleases::class);
    $release = $releases->latestRelease('4.5.5.0');

    expect($release)->toStartWith('4.5.5.0-')
        ->and($releases->checksum($release))->not->toBeNull();

    Bus::assertDispatched(TriggerContractRun::class, fn ($job) => $job->release === $release);
});

test('an extraction works from the persistent raw files and has them backed up on the queue of the least urgent jobs', function () {
    $root = fakeGameDataRoot();
    fakeRefreshData();
    Queue::fake([BackUpRawPatch::class, TriggerContractRun::class]);

    app()->call([new StageGameData('4.5.5.0'), 'handle']);

    Process::assertRan(fn ($process) => $process->command[0] === 'npm'
        && $process->environment['GGPK_CACHE_DIR'] === "{$root}/cache"
        && $process->environment['GGPK_RAW_DIR'] === "{$root}/raw");
    Queue::assertPushedOn('raw-backups', BackUpRawPatch::class, fn (BackUpRawPatch $job): bool => $job->version === '4.5.5.0');
});

test('an extraction that hangs is given up before the worker is killed over the job', function () {
    fakeGameDataRoot();
    fakeRefreshData();
    Bus::fake();
    $job = new StageGameData('4.5.5.0');

    app()->call($job->handle(...));

    Process::assertRan(fn ($process) => $process->command[0] === 'npm' && $process->timeout <= $job->timeout - 300);
});

test('a release staged by a run that died is still backed up', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0', extractor: 'aaaaaaaaaaaa');
    File::put(app(GameDataReleases::class)->checksumPath('4.5.5.0'), "old-checksum\n");
    Process::fake();
    Queue::fake([BackUpRawPatch::class, TriggerContractRun::class]);

    app()->call([new StageGameData('4.5.5.0'), 'handle']);

    Process::assertDidntRun(fn ($process) => $process->command[0] === 'npm');
    Queue::assertPushed(BackUpRawPatch::class, 1);
});

test('a failed extraction asks for no backup of the raw files', function () {
    fakeGameDataRoot();
    Process::fake(['*' => Process::result(exitCode: 1)]);
    Queue::fake([BackUpRawPatch::class]);

    expect(fn () => app()->call([new StageGameData('4.5.5.0'), 'handle']))->toThrow(ProcessFailedException::class);

    Queue::assertNotPushed(BackUpRawPatch::class);
});

test('a patch of no configured game era is held before anything is extracted, with one discord notice', function () {
    fakeGameDataRoot();
    Process::fake();
    Bus::fake([TriggerContractRun::class, SendDiscordUnmappedEraNotification::class]);
    $releases = app(GameDataReleases::class);

    // The watcher nudges a patch that is not live every few hours.
    app()->call([new StageGameData('5.0.0.1'), 'handle']);
    app()->call([new StageGameData('5.0.0.1'), 'handle']);

    Process::assertNothingRan();
    expect($releases->has('5.0.0.1'))->toBeFalse();
    Bus::assertNotDispatched(TriggerContractRun::class);
    Bus::assertDispatchedTimes(SendDiscordUnmappedEraNotification::class, 1);
});

test('the unmapped-era discord notice names the patch and what to do', function () {
    config()->set('services.discord.patch_webhook', 'https://discord.com/api/webhooks/1/abc');
    Http::fake();

    new SendDiscordUnmappedEraNotification('5.0.0.1')->handle();

    Http::assertSent(fn ($request) => $request->url() === 'https://discord.com/api/webhooks/1/abc'
        && str_contains($request['embeds'][0]['description'], '**5.0.0.1**')
        && str_contains($request['embeds'][0]['description'], 'poe.eras'));
});

test('staging an already-staged version without force skips extraction and reuses the checksum', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0', extractor: 'aaaaaaaaaaaa');
    $releases = app(GameDataReleases::class);
    File::put($releases->checksumPath('4.5.5.0'), "old-checksum\n");
    Process::fake();
    Bus::fake([TriggerContractRun::class]);

    app()->call([new StageGameData('4.5.5.0'), 'handle']);

    Process::assertDidntRun(fn ($process) => $process->command[0] === 'npm');
    Bus::assertDispatched(TriggerContractRun::class, fn ($job) => $job->checksum === 'old-checksum');
});

test('force re-extracts the live version into a release of its own, leaving the live one untouched', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0');
    $releases = app(GameDataReleases::class);
    File::put($releases->checksumPath('4.5.5.0'), "old-checksum\n");
    fakeRefreshData();
    Bus::fake([TriggerContractRun::class]);

    app()->call([new StageGameData('4.5.5.0', force: true), 'handle']);

    $release = $releases->latestRelease('4.5.5.0');

    expect($release)->toStartWith('4.5.5.0-')
        ->and($releases->has('4.5.5.0'))->toBeTrue()
        ->and($releases->checksum('4.5.5.0'))->toBe('old-checksum')
        ->and($releases->checksum($release))->toBe(hash('sha256', 'tarball-bytes'));

    Bus::assertDispatched(TriggerContractRun::class, fn ($job) => $job->release === $release);
});

test('nothing of an extraction goes to the queues of the web app', function () {
    fakeGameDataRoot();
    fakeRefreshData();
    Queue::fake();

    StageGameData::dispatch('4.5.5.0');
    app()->call([new StageGameData('4.5.5.0'), 'handle']);

    Queue::assertPushedOn('extraction', StageGameData::class);
    Queue::assertPushedOn('extraction', TriggerContractRun::class);
    Queue::assertPushedOn('raw-backups', BackUpRawPatch::class);
});

test('a shipped extractor of unknown fingerprint neither extracts nor reuses a release', function () {
    app()->offsetUnset(ExtractorFingerprint::class);
    fakeGameDataRoot();
    fakeGameDataRelease('4.5.5.0', extractor: 'aaaaaaaaaaaa');
    Process::fake(['*' => Process::result(exitCode: 127)]);
    Bus::fake();

    expect(fn () => app()->call([new StageGameData('4.5.5.0'), 'handle']))
        ->toThrow(RuntimeException::class, 'fingerprint');

    Process::assertDidntRun(fn ($process) => $process->command[0] === 'npm');
    Bus::assertNothingDispatched();
});

test('an invalid version refuses to run', function () {
    fakeGameDataRoot();
    Process::fake();
    Bus::fake([TriggerContractRun::class]);

    expect(fn () => app()->call([new StageGameData('../evil'), 'handle']))
        ->toThrow(RuntimeException::class, 'invalid version');

    Process::assertNothingRan();
    Bus::assertNotDispatched(TriggerContractRun::class);
});

test('an extraction out of tries counts against the commit that ran it', function () {
    fakeGameDataRoot();
    config()->set('app.commit', commitOf('b'));

    new StageGameData('4.5.5.0')->failed();

    expect(app(ReleaseValidations::class)->verdictOnPatch(commitOf('b'), '4.5.5.0'))->toBe(ValidationVerdict::Rejected);
});

test('an extraction that could not download its files does not count against the commit', function (string $output, ValidationVerdict $verdict) {
    fakeGameDataRoot();
    config()->set('app.commit', commitOf('b'));
    Process::fake(['*' => Process::result(errorOutput: $output, exitCode: 1)]);
    $job = new StageGameData('4.5.5.0');

    try {
        app()->call($job->handle(...));
    } catch (ProcessFailedException $exception) {
        $job->failed($exception);
    }

    expect(app(ReleaseValidations::class)->verdictOnPatch(commitOf('b'), '4.5.5.0'))->toBe($verdict);
})->with([
    'no connection' => ["[TypeError: fetch failed] {\n  [cause]: Error: getaddrinfo ENOTFOUND github.com", ValidationVerdict::Postponed],
    'the CDN is down' => ['Error: CDN 503 _.index.bin', ValidationVerdict::Postponed],
    'the CDN does not serve the file yet' => ['Error: CDN 403 Folders/art.bundle.bin', ValidationVerdict::Postponed],
    'the CDN stalls' => ['Error: CDN timeout _.index.bin: no data for 30000 ms', ValidationVerdict::Postponed],
    'the patch has no such file' => ['Error: CDN 404 Folders/art.bundle.bin', ValidationVerdict::Rejected],
    'the extractor cannot read the data' => ['Error: mod sources that do not fit the data', ValidationVerdict::Rejected],
]);

test('a job of another commit is dropped when this one asked for the patch itself, unless it came by hand', function (bool $byHand, int $jobs) {
    fakeGameDataRoot();
    Queue::fake();
    config()->set('app.commit', commitOf('a'));
    $job = new StageGameData('4.5.5.0', byHand: $byHand);
    config()->set('app.commit', commitOf('b'));
    app(ExtractionRequests::class)->retry('4.5.5.0', commitOf('b'));

    app()->call($job->handle(...));

    Queue::assertPushed(StageGameData::class, $jobs);
})->with(['the watcher' => [false, 1], 'by hand' => [true, 2]]);

test('a job of another commit starts over, with all of its tries', function (string $method) {
    fakeGameDataRoot();
    Process::fake();
    config()->set('app.commit', commitOf('a'));
    $job = new StageGameData('4.5.5.0', force: true);
    config()->set('app.commit', commitOf('b'));
    Queue::fake();

    app()->call($job->{$method}(...));

    Process::assertNothingRan();
    Queue::assertPushedOn('extraction', StageGameData::class, fn (StageGameData $next): bool => $next->version === '4.5.5.0'
        && $next->force
        && $next->commit === commitOf('b'));
    expect(app(ReleaseValidations::class)->verdictOnPatch(commitOf('b'), '4.5.5.0'))->toBeNull();
})->with(['handle', 'failed']);
