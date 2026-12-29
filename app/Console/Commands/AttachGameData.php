<?php

namespace App\Console\Commands;

use App\Services\Deployments;
use App\Services\GameDataReleases;
use App\Services\TreeSnapshots;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;

#[Signature('poe2:attach-game-data {--force : Replace an existing real directory with the symlink}')]
#[Description('Point this container\'s game-data paths at the release approved for its commit')]
class AttachGameData extends Command
{
    /**
     * Run once at every start of a web container. The extracted data lives outside the
     * image, on a persistent volume, and the container serves one release of it for its
     * whole life ({@see Deployments}). It fails when CI approved no release for the
     * commit, which keeps the container from going live.
     *
     * Paths already extracted in place (a local dev checkout) are left alone
     * unless --force is given, so this command cannot eat a real extraction.
     */
    public function handle(Deployments $deployments, GameDataReleases $releases, TreeSnapshots $trees): int
    {
        try {
            $deployment = $deployments->attach();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        File::ensureDirectoryExists($trees->root());

        try {
            $releases->linkEraIcons();
        } catch (RuntimeException $e) {
            $this->warn($e->getMessage());
            report($e);
        }

        $links = [
            public_path('tree/patches') => $trees->root(),
            public_path('icons/eras') => $releases->eraIconsRoot(),
        ];

        if ($deployment === null) {
            $this->warn('No game data on this server yet.');
        } else {
            $release = $releases->releasePath($deployment->release);
            $links += [
                public_path('tree/current') => "{$release}/public/tree/current",
                public_path('icons/poe2') => "{$release}/public/icons/poe2",
                resource_path('poe2/ggpk') => "{$release}/resources/poe2/ggpk",
            ];
        }

        foreach ($links as $link => $target) {
            if (! $this->link($link, $target)) {
                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    private function link(string $link, string $target): bool
    {
        if (is_link($link)) {
            File::delete($link);
        } elseif (file_exists($link)) {
            if (! $this->option('force')) {
                $this->error("{$link} exists and is not a symlink; use --force to replace it.");

                return false;
            }

            File::deleteDirectory($link);
        }

        File::ensureDirectoryExists(dirname($link));

        if (! symlink($target, $link)) {
            $this->error("Could not link {$link} -> {$target}");

            return false;
        }

        $this->info("{$link} -> {$target}");

        return true;
    }
}
