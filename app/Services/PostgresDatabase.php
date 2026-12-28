<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Dumps the app's PostgreSQL database to a file and brings it back, with PostgreSQL's own
 * tools. They have to be of the server's major version: older ones refuse to dump it, and
 * what newer ones restore can hold settings the server does not know.
 */
class PostgresDatabase
{
    private const int DUMP_TIMEOUT_SECONDS = 60;

    private const int RESTORE_TIMEOUT_SECONDS = 300;

    /** Drops the tables a later migration added too, which the dump knows nothing about. */
    private const string DROP_TABLES = <<<'SQL'
        DO $$ DECLARE t record; BEGIN
            FOR t IN SELECT schemaname, tablename FROM pg_tables WHERE schemaname = 'public' LOOP
                EXECUTE format('DROP TABLE %I.%I CASCADE', t.schemaname, t.tablename);
            END LOOP;
        END $$
        SQL;

    public function __construct(private readonly Connection $connection) {}

    /**
     * Dump the whole database and read the dump back, so a damaged one fails here.
     */
    public function dump(string $file): void
    {
        $this->tool(self::DUMP_TIMEOUT_SECONDS)->run(['pg_dump', '--format=custom', "--file={$file}"])->throw();
        $this->tool(self::DUMP_TIMEOUT_SECONDS)->run(['pg_restore', '--file=/dev/null', $file])->throw();
    }

    /**
     * Replace everything in the database with the dump, all of it or nothing.
     */
    public function restore(string $file): void
    {
        $sql = "{$file}.sql";

        try {
            $this->tool(self::RESTORE_TIMEOUT_SECONDS)
                ->run(['pg_restore', '--no-owner', '--no-privileges', "--file={$sql}", $file])
                ->throw();

            $this->tool(self::RESTORE_TIMEOUT_SECONDS)
                ->run([
                    'psql', '--no-psqlrc', '--quiet', '--single-transaction', '--set=ON_ERROR_STOP=1',
                    '--command='.self::DROP_TABLES, "--file={$sql}",
                ])
                ->throw();
        } finally {
            File::delete($sql);
        }
    }

    /** The credentials go through the environment: arguments show up in the process list. */
    private function tool(int $timeout): PendingProcess
    {
        if ($this->connection->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Only a PostgreSQL database can be backed up and restored.');
        }

        return Process::timeout($timeout)->env([
            'PGHOST' => (string) $this->connection->getConfig('host'),
            'PGPORT' => (string) $this->connection->getConfig('port'),
            'PGDATABASE' => $this->connection->getDatabaseName(),
            'PGUSER' => (string) $this->connection->getConfig('username'),
            'PGPASSWORD' => (string) $this->connection->getConfig('password'),
            'PGSSLMODE' => (string) ($this->connection->getConfig('sslmode') ?? 'prefer'),
            'PGCONNECT_TIMEOUT' => '10',
        ]);
    }
}
