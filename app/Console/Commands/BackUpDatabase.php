<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackups;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Backs up the database. A starting container runs it with --pending right before
 * `migrate`, and does not migrate when it fails.
 */
#[Signature('poe2:back-up-database {--pending : Only when migrations wait to run}')]
#[Description('Back up the database to the persistent volume')]
class BackUpDatabase extends Command
{
    public function handle(DatabaseBackups $backups): int
    {
        $name = $this->option('pending') ? $backups->createBeforeMigrations() : $backups->create();

        if ($name === null) {
            $this->info('No migrations wait to run, nothing to back up.');

            return self::SUCCESS;
        }

        // An old backup that cannot be deleted is reported, but is no reason to stop a deploy.
        rescue(fn () => $backups->prune());
        $this->info("Database backup: {$name}");

        return self::SUCCESS;
    }
}
