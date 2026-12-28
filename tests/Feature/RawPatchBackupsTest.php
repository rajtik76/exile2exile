<?php

use App\Jobs\BackUpRawPatch;
use App\Services\GameDataReleases;
use App\Services\RawPatchBackups;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

/*
 * The raw GGG files of past patches: which backups stay once another one succeeded. What
 * goes into a backup is raw-backup.mjs's part (tools/poe-data-extract/raw-backup.test.mjs).
 */

function fakeRawBackup(string $version, bool $finished = true): string
{
    $directory = app(RawPatchBackups::class)->path($version);
    File::ensureDirectoryExists($directory);

    if ($finished) {
        File::put("{$directory}/manifest.json", '{}');
    }

    return $directory;
}

/** The backup script, writing a finished backup of the patch it is given. */
function fakeBackupScript(): void
{
    Process::fake(function ($process) {
        fakeRawBackup($process->environment['PATCH']);

        return Process::result();
    });
}

beforeEach(function () {
    fakeGameDataRoot();
    config()->set('poe.eras', ['1.0' => '1.0', '1.1' => '1.1']);
    config()->set('poe.data.keep_raw_patches', 3);
});

test('a fourth backup drops the oldest patch, by version and not by the time of its backup', function () {
    foreach (['1.0.0.10', '1.0.0.9', '1.0.1.2'] as $version) {
        fakeRawBackup($version);
    }
    fakeBackupScript();

    expect(app(RawPatchBackups::class)->backUp('1.0.1.3'))->toBe(['1.0.0.9'])
        ->and(app(RawPatchBackups::class)->versions())->toBe(['1.0.0.10', '1.0.1.2', '1.0.1.3']);
});

test('backing up a patch again takes no other slot', function () {
    foreach (['1.0.0.1', '1.0.0.2', '1.0.0.3'] as $version) {
        fakeRawBackup($version);
    }
    fakeBackupScript();

    expect(app(RawPatchBackups::class)->backUp('1.0.0.3'))->toBe([])
        ->and(app(RawPatchBackups::class)->versions())->toBe(['1.0.0.1', '1.0.0.2', '1.0.0.3']);
});

test('the last patch of an ended era outlives four patches of the next one', function () {
    foreach (['1.0.0.1', '1.0.2.5', '1.1.0.1', '1.1.0.2', '1.1.0.3'] as $version) {
        fakeRawBackup($version);
    }
    fakeBackupScript();

    app(RawPatchBackups::class)->backUp('1.1.0.4');

    expect(app(RawPatchBackups::class)->versions())->toBe(['1.0.2.5', '1.1.0.2', '1.1.0.3', '1.1.0.4']);
});

test('a failed backup drops nothing', function () {
    foreach (['1.0.0.1', '1.0.0.2', '1.0.0.3'] as $version) {
        fakeRawBackup($version);
    }
    Process::fake(['*' => Process::result(exitCode: 1)]);

    expect(fn () => app(RawPatchBackups::class)->backUp('1.0.0.4'))->toThrow(ProcessFailedException::class)
        ->and(app(RawPatchBackups::class)->versions())->toBe(['1.0.0.1', '1.0.0.2', '1.0.0.3']);
});

test('an unfinished backup neither counts nor goes until it is a day old', function () {
    $recent = fakeRawBackup('1.0.0.8', finished: false);
    $abandoned = fakeRawBackup('1.0.0.9', finished: false);
    touch($abandoned, now()->subDays(2)->getTimestamp());
    fakeBackupScript();

    expect(app(RawPatchBackups::class)->backUp('1.0.0.1'))->toBe(['1.0.0.9'])
        ->and(app(RawPatchBackups::class)->versions())->toBe(['1.0.0.1'])
        ->and(is_dir($recent))->toBeTrue();
});

test('the command leaves the backup of the live patch to the queue worker', function () {
    fakeGameDataRelease('1.0.0.2');
    app(GameDataReleases::class)->activate('1.0.0.2');
    Process::fake();
    Queue::fake();

    $this->artisan('poe2:back-up-raw-patch')->expectsOutputToContain('1.0.0.2')->assertSuccessful();

    Queue::assertPushed(BackUpRawPatch::class, fn (BackUpRawPatch $job): bool => $job->version === '1.0.0.2');
    Process::assertNothingRan();
});

test('the command refuses a version that is no patch number', function () {
    Queue::fake();

    $this->artisan('poe2:back-up-raw-patch', ['version' => '../1.0'])->assertFailed();

    Queue::assertNothingPushed();
});
