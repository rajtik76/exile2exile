<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\BackUpRawPatch;
use App\Services\Deployments;
use App\Services\GameDataReleases;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Queues the backup of a patch's raw GGG files by hand, e.g. after the job every extraction
 * queues ran out of tries. The patch's download cache must still be there. The queue worker
 * does the work, as folders made by root here would be closed to its later backups.
 */
#[Signature('poe2:back-up-raw-patch {version? : Patch version, the live one if omitted}')]
#[Description('Back up the raw GGG files of an extracted patch')]
class BackUpRawPatchFiles extends Command
{
    public function handle(Deployments $deployments): int
    {
        $version = (string) ($this->argument('version') ?: $deployments->servingVersion());

        if (! GameDataReleases::isValidVersion($version)) {
            $this->error($version === '' ? 'No version given and no live release to default to.' : "Invalid version: {$version}");

            return self::FAILURE;
        }

        BackUpRawPatch::dispatch($version);

        $this->info("Dispatched BackUpRawPatch for {$version}");

        return self::SUCCESS;
    }
}
