<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\TriggerContractRun;
use App\Pob\GameData\GameDataStore;
use App\Pob\GemRequirements;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\Uniques\ManualUniqueStore;
use App\Pob\Uniques\PobUniqueStore;
use App\Services\ArchivedGameData;
use App\Support\TreeDataVersion;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Builds every derived game-data index into the cache, so no web request ever builds
 * one: splitting the gem scaling index per gem decodes the whole multi-MB file once,
 * too close to the web workers' memory limit. Run at container start for the live
 * data, and with --root for a release before it goes live ({@see TriggerContractRun});
 * a no-op once the cache is warm.
 */
#[Signature('poe2:warm-game-data {--root= : Release directory to build from, under the stamp its data will carry once live}
    {--archive= : Patch of an archived release to build for instead}')]
#[Description('Build the derived game-data indices into the cache')]
class WarmGameData extends Command
{
    /** Headroom for decoding the largest data file, well above the web workers' limit. */
    private const string MEMORY_LIMIT = '1G';

    public function handle(Cache $cache, ArchivedGameData $archives): int
    {
        ini_set('memory_limit', self::MEMORY_LIMIT);

        $archive = $this->option('archive');

        if (is_string($archive) && $archive !== '') {
            $catalogues = $archives->forPatch($archive);

            if ($catalogues === null) {
                $this->error("No archived release of patch {$archive}.");

                return self::FAILURE;
            }

            $catalogues->icons->warm();
            $catalogues->mods->warm();
            $this->info("Game-data caches warm for the archive of {$archive}.");

            return self::SUCCESS;
        }

        $root = $this->option('root');

        if (is_string($root) && $root !== '') {
            if (! is_dir($root)) {
                $this->error("No release directory at {$root}.");

                return self::FAILURE;
            }

            // Never the POE_DATA_VERSION override: that would write unvalidated data under the live keys.
            $stamp = TreeDataVersion::stamp($root.'/public/tree/current/version.json');
            $disk = Storage::build(['driver' => 'local', 'root' => $root, 'throw' => false, 'report' => false]);

            $icons = new IconResolver(
                pobUniqueStore: app(PobUniqueStore::class),
                gemRequirements: new GemRequirements(disk: $disk),
                store: new GameDataStore($cache, $stamp, $disk),
                manualUniqueStore: app(ManualUniqueStore::class),
            );
            $mods = new ModCatalogue($cache, $stamp, $disk);
        } else {
            $stamp = TreeDataVersion::cacheStamp();
            $icons = app(IconResolver::class);
            $mods = app(ModCatalogue::class);
        }

        $icons->warm();
        $mods->warm();

        $this->info("Game-data caches warm for {$stamp}.");

        return self::SUCCESS;
    }
}
