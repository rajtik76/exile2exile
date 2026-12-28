<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackups;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Deletes old database backups on a schedule, so that the time limit the privacy policy
 * promises holds without a deploy too.
 */
#[Signature('poe2:prune-database-backups')]
#[Description('Delete database backups past their count or age limit')]
class PruneDatabaseBackups extends Command
{
    public function handle(DatabaseBackups $backups): int
    {
        $dropped = $backups->prune();

        foreach ($dropped as $name) {
            $this->line("removed {$name}");
        }

        $this->info(sprintf('Pruned %d database backup(s).', count($dropped)));

        return self::SUCCESS;
    }
}
