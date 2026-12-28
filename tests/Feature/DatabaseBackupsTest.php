<?php

use App\Services\DatabaseBackups;
use App\Services\PostgresDatabase;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travelTo;

/*
 * When a deploy backs up the database, and how long the backups stay. PostgreSQL's own
 * tools, which make and restore them, are PostgresDatabaseTest's part.
 */

function fakeDatabaseBackup(string $name): void
{
    $root = app(DatabaseBackups::class)->root();
    File::ensureDirectoryExists($root);
    File::put("{$root}/{$name}.dump", $name);
}

/** The database, whose dump is a file saying so. */
function fakePostgres(): void
{
    test()->mock(PostgresDatabase::class)
        ->shouldReceive('dump')->andReturnUsing(fn (string $file) => File::put($file, 'the current state'))
        ->shouldReceive('restore')->andReturnNull();
}

/** Maintenance mode kept in memory: the real one would take the local site down. */
function fakeMaintenanceMode(bool $active = false): MaintenanceMode
{
    $maintenance = new class($active) implements MaintenanceMode
    {
        public function __construct(private bool $active) {}

        public function activate(array $payload): void
        {
            $this->active = true;
        }

        public function deactivate(): void
        {
            $this->active = false;
        }

        public function active(): bool
        {
            return $this->active;
        }

        public function data(): array
        {
            return [];
        }
    };
    app()->instance(MaintenanceMode::class, $maintenance);

    return $maintenance;
}

function makeMigrationPending(): void
{
    DB::table('migrations')->orderByDesc('id')->limit(1)->delete();
}

beforeEach(function () {
    fakeGameDataRoot();
    config()->set('app.commit', '529a17865e9d30c603341f9e845aa705346531a3');
    travelTo('2026-12-28 08:30:00');
    fakeMaintenanceMode();
});

test('a waiting migration is preceded by a backup named by time, commit and container', function () {
    fakePostgres();
    makeMigrationPending();

    artisan('poe2:back-up-database --pending')->assertSuccessful();

    expect(app(DatabaseBackups::class)->names())->toBe(['20261228-083000-529a17865e9d-'.gethostname()]);
});

test('nothing is backed up when no migration waits', function () {
    fakePostgres();

    artisan('poe2:back-up-database --pending')->assertSuccessful();

    expect(app(DatabaseBackups::class)->names())->toBe([]);
});

test('a container started again by a failed migration keeps its first backup, however long it loops', function () {
    fakePostgres();
    makeMigrationPending();
    $first = '20261228-023000-529a17865e9d-'.gethostname();
    fakeDatabaseBackup($first);

    artisan('poe2:back-up-database --pending')->assertSuccessful();

    expect(app(DatabaseBackups::class)->names())->toBe([$first]);
});

test('the backup of another container does not stand in for a new one', function (string $earlier) {
    fakePostgres();
    makeMigrationPending();
    fakeDatabaseBackup($earlier);

    artisan('poe2:back-up-database --pending')->assertSuccessful();

    expect(app(DatabaseBackups::class)->names())->toBe(['20261228-083000-529a17865e9d-'.gethostname(), $earlier]);
})->with([
    'the same commit deployed again' => '20261228-082500-529a17865e9d-0123456789ab',
    'another commit' => '20261228-082500-88462be38a20-0123456789ab',
]);

test('a container backs up again after a restore', function () {
    fakePostgres();
    makeMigrationPending();
    fakeDatabaseBackup('20261228-082000-529a17865e9d-'.gethostname());
    fakeDatabaseBackup('20261228-082500-88462be38a20-0123456789ab-before-restore');

    artisan('poe2:back-up-database --pending')->assertSuccessful();

    expect(app(DatabaseBackups::class)->names()[0])->toBe('20261228-083000-529a17865e9d-'.gethostname());
});

test('a failed backup fails the command and leaves no file', function () {
    test()->mock(PostgresDatabase::class)->shouldReceive('dump')->andReturnUsing(function (string $file) {
        File::put($file, 'half of it');

        throw new RuntimeException('the dump cannot be read');
    });
    makeMigrationPending();

    expect(fn () => artisan('poe2:back-up-database --pending')->run())->toThrow(RuntimeException::class)
        ->and(File::files(app(DatabaseBackups::class)->root()))->toBe([]);
});

test('the backups over the count go, the oldest first', function () {
    config()->set('poe.database_backups.keep', 2);
    foreach (['20261226-000000-aaa', '20261227-000000-bbb', '20261228-000000-ccc'] as $name) {
        fakeDatabaseBackup($name);
    }

    artisan('poe2:prune-database-backups')->assertSuccessful();

    expect(app(DatabaseBackups::class)->names())->toBe(['20261228-000000-ccc', '20261227-000000-bbb']);
});

test('no backup reaches the age limit before the next daily run, not even the last one', function () {
    fakeDatabaseBackup('20261129-082900-aaa');
    fakeDatabaseBackup('20261129-083100-bbb');

    artisan('poe2:prune-database-backups')->assertSuccessful();

    expect(app(DatabaseBackups::class)->names())->toBe(['20261129-083100-bbb']);
});

test('a file left by a killed backup goes after a day', function () {
    $root = app(DatabaseBackups::class)->root();
    File::ensureDirectoryExists($root);
    foreach (['old' => now()->subDays(2), 'recent' => now()->subHour()] as $name => $time) {
        File::put("{$root}/{$name}.dump.partial", '');
        touch("{$root}/{$name}.dump.partial", $time->getTimestamp());
    }

    artisan('poe2:prune-database-backups')->assertSuccessful();

    expect(array_map(basename(...), glob("{$root}/*")))->toBe(['recent.dump.partial']);
});

test('an old backup that cannot be deleted fails the daily run, not a deploy', function () {
    fakePostgres();
    makeMigrationPending();
    // Deleting a file never removes a directory.
    File::ensureDirectoryExists(app(DatabaseBackups::class)->root().'/20261101-000000-aaa.dump');

    expect(fn () => artisan('poe2:prune-database-backups')->run())
        ->toThrow(RuntimeException::class, '20261101-000000-aaa.dump');

    artisan('poe2:back-up-database --pending')->assertSuccessful();
});

test('a restore first backs up the state it replaces', function () {
    fakeDatabaseBackup('20261227-120000-88462be38a20');
    $root = app(DatabaseBackups::class)->root();
    $database = test()->mock(PostgresDatabase::class);
    $database->shouldReceive('dump')->once()->globally()->ordered()
        ->andReturnUsing(fn (string $file) => File::put($file, 'the current state'));
    $database->shouldReceive('restore')->once()->globally()->ordered()
        ->with("{$root}/20261227-120000-88462be38a20.dump");

    artisan('poe2:restore-database 20261227-120000-88462be38a20 --force')->assertSuccessful();

    expect(app(DatabaseBackups::class)->names())->toBe([
        '20261228-083000-529a17865e9d-'.gethostname().'-before-restore',
        '20261227-120000-88462be38a20',
    ]);
});

test('nobody can save while a restore runs, and the site comes back even when it fails', function () {
    fakeDatabaseBackup('20261227-120000-88462be38a20');
    $maintenance = fakeMaintenanceMode();
    $down = [];
    $database = test()->mock(PostgresDatabase::class);
    $database->shouldReceive('dump')->andReturnUsing(function (string $file) use ($maintenance, &$down) {
        $down['dump'] = $maintenance->active();
        File::put($file, 'the current state');
    });
    $database->shouldReceive('restore')->andReturnUsing(function () use ($maintenance, &$down) {
        $down['restore'] = $maintenance->active();

        throw new RuntimeException('the restore failed');
    });

    expect(fn () => artisan('poe2:restore-database 20261227-120000-88462be38a20 --force')->run())
        ->toThrow(RuntimeException::class, 'the restore failed')
        ->and($down)->toBe(['dump' => true, 'restore' => true])
        ->and($maintenance->active())->toBeFalse();
});

test('a site that was down before a restore stays down', function () {
    fakePostgres();
    fakeDatabaseBackup('20261227-120000-88462be38a20');
    $maintenance = fakeMaintenanceMode(active: true);

    artisan('poe2:restore-database 20261227-120000-88462be38a20 --force')->assertSuccessful();

    expect($maintenance->active())->toBeTrue();
});

test('a restore that is not confirmed changes nothing', function () {
    fakeDatabaseBackup('20261227-120000-88462be38a20');
    test()->mock(PostgresDatabase::class)->shouldNotReceive('dump', 'restore');

    artisan('poe2:restore-database 20261227-120000-88462be38a20')
        ->expectsConfirmation('Replace the whole database with 20261227-120000-88462be38a20? Everything saved since is lost.', 'no')
        ->assertFailed();
});

test('an unknown backup is refused', function () {
    fakeDatabaseBackup('20261227-120000-88462be38a20');
    test()->mock(PostgresDatabase::class)->shouldNotReceive('dump', 'restore');

    artisan('poe2:restore-database ../current --force')
        ->expectsOutput('20261227-120000-88462be38a20')
        ->assertFailed();
});
