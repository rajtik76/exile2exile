<?php

use App\Services\PostgresDatabase;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Support\Facades\Process;

function postgresDatabase(): PostgresDatabase
{
    return new PostgresDatabase(new PostgresConnection(fn () => null, 'poe', '', [
        'driver' => 'pgsql', 'host' => 'db', 'port' => 5432, 'username' => 'poe_user', 'password' => 'secret',
    ]));
}

test('the password reaches the tools through the environment only', function () {
    Process::fake();

    postgresDatabase()->dump('/backups/a.dump');

    Process::assertRan(fn ($process) => $process->command[0] === 'pg_dump'
        && $process->environment['PGPASSWORD'] === 'secret'
        && $process->environment['PGDATABASE'] === 'poe'
        && ! str_contains(implode(' ', $process->command), 'secret'));
});

test('a dump that cannot be read back is a failed one', function () {
    Process::fake(fn ($process) => Process::result(exitCode: $process->command[0] === 'pg_restore' ? 1 : 0));

    expect(fn () => postgresDatabase()->dump('/backups/a.dump'))->toThrow(ProcessFailedException::class);
});

test('a dump that cannot be read never touches the database', function () {
    Process::fake(fn ($process) => Process::result(exitCode: $process->command[0] === 'pg_restore' ? 1 : 0));

    expect(fn () => postgresDatabase()->restore('/backups/a.dump'))->toThrow(ProcessFailedException::class);

    Process::assertNotRan(fn ($process) => $process->command[0] === 'psql');
});

test('another database than PostgreSQL is refused', function () {
    Process::fake();
    $database = new PostgresDatabase(new SQLiteConnection(fn () => null, ':memory:', '', ['driver' => 'sqlite']));

    expect(fn () => $database->dump('/backups/a.dump'))->toThrow(RuntimeException::class, 'Only a PostgreSQL database');
    Process::assertNothingRan();
});
