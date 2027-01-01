<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Pob\IconResolver;
use App\Pob\Uniques\ManualUniqueStore;
use App\Pob\Uniques\PobUniqueDefinitionParser;
use App\Pob\Uniques\PobUniquesGithubSource;
use App\Pob\Uniques\PobUniqueStore;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;
use Throwable;

/**
 * Refresh the local unique definitions from Path of Building's community-maintained
 * `Export/Uniques/*.lua` files, each unique's mods by GGPK mod id (schedule in
 * routes/console.php, daily - independent of the GGPK patch cycle). This is the one
 * documented exception to the project's GGPK-only rule: which unique has which mods is not
 * in GGG's own data files.
 */
#[Signature('poe2:sync-pob-uniques {--complete : Fail without writing anything when any file could not be synced}')]
#[Description('Refresh the cached Path of Building unique-item mods')]
class SyncPobUniques extends Command
{
    /**
     * How long to wait before each new try of the files GitHub was down for, all of them at once.
     *
     * @var list<int>
     */
    private const array OUTAGE_DELAYS_SECONDS = [10, 20, 30];

    public function handle(PobUniquesGithubSource $source, PobUniqueDefinitionParser $parser, PobUniqueStore $store): int
    {
        $files = $source->listFiles();

        if ($files === []) {
            $this->error('No .lua files found - check poe.pob_uniques.repo/path/ref.');

            return self::FAILURE;
        }

        [$parsed, $failures] = $this->syncFiles($files, $source, $parser);

        foreach (self::OUTAGE_DELAYS_SECONDS as $delay) {
            $unavailable = array_intersect_key($files, array_filter($failures, PobUniquesGithubSource::isOutage(...)));

            if ($unavailable === []) {
                break;
            }

            $this->warn(sprintf('  %d file(s) unavailable, trying again in %d s.', count($unavailable), $delay));
            Sleep::for($delay)->seconds();

            [$parsedLater, $failedAgain] = $this->syncFiles($unavailable, $source, $parser);
            $parsed += $parsedLater;
            $failures = $failedAgain + array_diff_key($failures, $unavailable);
        }

        // A per-file failure is isolated so the rest of the sync still completes: the uniques
        // of the failed one are kept from the last snapshot below.
        foreach ($failures as $index => $e) {
            $this->error("  Failed to sync \"{$files[$index]['name']}\": {$e->getMessage()}");
            $this->record("PoB uniques of \"{$files[$index]['name']}\" were not synced.", $e);
        }

        $failed = count($failures);
        // In the order of the files, whichever try got them: of a name twice the first is kept.
        ksort($parsed);
        $uniques = $this->keyById(array_merge(...$parsed));

        if ($failed === count($files)) {
            $this->error('Every source file failed - not overwriting the last known-good snapshot.');

            return self::FAILURE;
        }

        if ($failed > 0 && $this->option('complete')) {
            $this->error("{$failed} of ".count($files).' source files failed, most likely an outage at GitHub. Nothing was written - try again later.');

            return self::FAILURE;
        }

        $previous = $store->read();
        $kept = 0;

        // Which file a unique came from is not kept, so every one missing now is taken for
        // the failed file's. One removed upstream goes with the next sync without failures.
        if ($failed > 0) {
            $synced = count($uniques);
            $uniques += $previous['uniques'] ?? [];
            $kept = count($uniques) - $synced;
        }

        // A parse-format mismatch upstream (a renamed prefix, a restructured block) can make
        // every file "succeed" over HTTP while yielding far fewer uniques than before - a
        // silent snapshot collapse the per-file try/catch above can't see. Refuse to overwrite
        // a healthy snapshot with a suspiciously small one; the app keeps serving the last
        // known-good data (a unique with no synced mods yet just renders without them, same
        // as before this feature existed) instead of losing most of its unique catalogue.
        if ($previous !== null && $previous['uniques'] !== []) {
            $maxDropRatio = config()->float('poe.pob_uniques.max_drop_ratio');
            $minAcceptable = (int) ceil(count($previous['uniques']) * (1 - $maxDropRatio));

            if (count($uniques) < $minAcceptable) {
                $this->error(sprintf(
                    'Parsed only %d unique(s), down from %d in the last snapshot (more than %d%% dropped) - not overwriting.',
                    count($uniques),
                    count($previous['uniques']),
                    (int) ($maxDropRatio * 100),
                ));

                return self::FAILURE;
            }
        }

        $ref = $this->resolveSourceRef($source);
        $store->write($uniques, $ref);

        $this->info(sprintf('%d unique(s) cached from %d file(s)%s.', count($uniques), count($files), $failed > 0 ? ", {$failed} file(s) failed, {$kept} unique(s) kept from the last sync" : ''));

        try {
            $this->reportTextSkills($store);
        } catch (Throwable $e) {
            report(new RuntimeException('The synced unique definitions could not be read.', previous: $e));
        }

        // The shared resolver may hold the definitions from before this sync.
        $this->laravel->forgetInstance(IconResolver::class);
        $this->laravel->make(IconResolver::class)->warmUniques();

        return self::SUCCESS;
    }

    /**
     * @param  array<int, array{name: string, downloadUrl: string}>  $files
     * @return array{array<int, list<array{file: string, unique: array<string, mixed>}>>, array<int, Throwable>} the parsed uniques and the failures, by the file's index
     */
    private function syncFiles(array $files, PobUniquesGithubSource $source, PobUniqueDefinitionParser $parser): array
    {
        $parsed = [];
        $failures = [];

        foreach ($files as $index => $file) {
            try {
                $parsed[$index] = [];

                foreach ($parser->parse($source->fetch($file['downloadUrl'])) as $unique) {
                    $parsed[$index][] = ['file' => $file['name'], 'unique' => $unique];
                }
            } catch (Throwable $e) {
                unset($parsed[$index]);
                $failures[$index] = $e;
            }
        }

        return [$parsed, $failures];
    }

    /**
     * Report the "Grants Skill" lines the definitions keep as text: a skill no gem has, or
     * several gems a mod grants (Storm Caster), which the planner can only name. Read off a
     * resolver of its own over an in-memory cache: the shared one may hold the snapshot before
     * this sync, and the sync runs where no cache store is set up (the data-contract CI).
     * Without any cache each unique would decode the game data again.
     */
    private function reportTextSkills(PobUniqueStore $store): void
    {
        $icons = new IconResolver(cache: new Repository(new ArrayStore), pobUniqueStore: $store, manualUniqueStore: new ManualUniqueStore);
        $lines = [];

        foreach ($icons->uniqueDefinitions() as $key => $definition) {
            foreach ([...$definition['implicits'] ?? [], ...$definition['explicits'] ?? []] as $line) {
                if (str_starts_with((string) ($line['text'] ?? ''), 'Grants Skill:')) {
                    $lines[] = "{$key}: {$line['text']}";
                }
            }
        }

        if ($lines !== []) {
            $this->warn('Skills no single gem stands for, shown by name only:');
            array_map(fn (string $line) => $this->warn("  {$line}"), $lines);
            Log::warning('PoB unique skills no single gem stands for', ['lines' => $lines]);
        }
    }

    /**
     * Key the parsed definitions by the unique's name; a name twice keeps the first.
     *
     * @param  list<array{file: string, unique: array<string, mixed>}>  $parsed
     * @return array<string, array<string, mixed>>
     */
    private function keyById(array $parsed): array
    {
        $uniques = [];

        foreach ($parsed as ['file' => $file, 'unique' => $unique]) {
            $name = (string) $unique['unique'];

            if (isset($uniques[$name])) {
                $this->warn("  Duplicate unique \"{$name}\" (in {$file}) - keeping the first.");

                continue;
            }

            $uniques[$name] = $unique;
        }

        return $uniques;
    }

    /**
     * The exact commit the synced data came from, so a bad value can be traced back - falls
     * back to the mutable "repo@ref" label if the lookup itself fails, since that failure
     * alone should not abort an otherwise-successful sync.
     */
    private function resolveSourceRef(PobUniquesGithubSource $source): string
    {
        $repo = config()->string('poe.pob_uniques.repo');
        $ref = config()->string('poe.pob_uniques.ref');

        try {
            return "{$repo}@{$source->resolveRef()}";
        } catch (Throwable $e) {
            $this->warn("  Could not resolve \"{$ref}\" to a commit sha: {$e->getMessage()}");
            $this->record("The commit of the PoB uniques at \"{$ref}\" was not found out.", $e);

            return "{$repo}@{$ref}";
        }
    }

    /** GitHub being down is expected and only logged, anything else is reported. */
    private function record(string $message, Throwable $e): void
    {
        if (PobUniquesGithubSource::isOutage($e)) {
            Log::warning($message, ['error' => $e->getMessage()]);
        } else {
            report($e);
        }
    }
}
