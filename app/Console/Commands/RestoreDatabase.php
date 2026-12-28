<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackups;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Brings the database back to one of its backups, by hand only: everything saved since the
 * backup is lost. The code that made the damage must no longer run, or its next start
 * migrates again.
 */
#[Signature('poe2:restore-database {backup? : Name of the backup, lists them if omitted} {--force : Do not ask}')]
#[Description('Replace the database with one of its backups')]
class RestoreDatabase extends Command
{
    public function handle(DatabaseBackups $backups): int
    {
        $name = $this->argument('backup');
        $names = $backups->names();

        if (! in_array($name, $names, true)) {
            $this->line($names === [] ? 'There are no database backups.' : implode(PHP_EOL, $names));

            if ($name === null) {
                return self::SUCCESS;
            }

            $this->error("There is no database backup named {$name}.");

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Replace the whole database with {$name}? Everything saved since is lost.")) {
            return self::FAILURE;
        }

        $replaced = $backups->restore($name);

        $this->info("Restored {$name}. The replaced state is backed up as {$replaced}.");

        return self::SUCCESS;
    }
}
