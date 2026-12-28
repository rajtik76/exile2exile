<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\RawPatchBackups;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Backs up the raw GGG files of a patch after its extraction, whatever becomes of the
 * release: a red Contract run may be the app's fault, and the files are gone from GGG's
 * servers a few patches later.
 *
 * It has a queue of its own, which the extraction service turns to only when it has nothing
 * to stage, so a slow download does not hold the release back. A retry goes on from the files the last
 * try downloaded.
 */
class BackUpRawPatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** Over the backup script's own timeout ({@see RawPatchBackups::backUp()}). */
    public int $timeout = 660;

    public function __construct(public string $version)
    {
        $this->onQueue('raw-backups');
    }

    /**
     * Seconds to wait between retries.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [300, 900, 3600];
    }

    public function handle(RawPatchBackups $backups): void
    {
        $backups->backUp($this->version);
    }
}
