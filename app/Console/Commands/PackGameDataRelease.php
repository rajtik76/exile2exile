<?php

namespace App\Console\Commands;

use App\Services\GameDataReleases;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('poe2:pack-release {release : The staged release to pack, e.g. 4.5.4.3-20261218103000}')]
#[Description('Pack a staged game-data release into its CI download tarball')]
class PackGameDataRelease extends Command
{
    /**
     * Repair tool: rebuilds the tarball + sha256 sidecar from a release dir that
     * is already on disk, for when the archive went missing (a prune bug, a
     * cleaned volume). Staging a release packs it automatically.
     */
    public function handle(GameDataReleases $releases): int
    {
        $release = (string) $this->argument('release');

        if (! GameDataReleases::isValidRelease($release)) {
            $this->error("Invalid release: {$release}");

            return self::FAILURE;
        }

        if (! $releases->has($release)) {
            $this->error("Release {$release} is not staged under {$releases->releasePath($release)}.");

            return self::FAILURE;
        }

        $checksum = $releases->pack($release);

        $this->info("Packed {$releases->tarballPath($release)}");
        $this->info("sha256: {$checksum}");

        return self::SUCCESS;
    }
}
