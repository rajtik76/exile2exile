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

/**
 * Refresh the local unique definitions from Path of Building's community-maintained
 * `Export/Uniques/*.lua` files, each unique's mods by GGPK mod id (schedule in
 * routes/console.php, daily - independent of the GGPK patch cycle). This is the one
 * documented exception to the project's GGPK-only rule: which unique has which mods is not
 * in GGG's own data files.
 */
#[Signature('poe2:sync-pob-uniques')]
#[Description('Refresh the cached Path of Building unique-item mods')]
class SyncPobUniques extends Command
{
    public function handle(PobUniquesGithubSource $source, PobUniqueDefinitionParser $parser, PobUniqueStore $store): int
    {
        $files = $source->listFiles();

        if ($files === []) {
            $this->error('No .lua files found - check poe.pob_uniques.repo/path/ref.');

            return self::FAILURE;
        }

        $parsed = [];
        $failed = 0;

        foreach ($files as $file) {
            try {
                $lua = $source->fetch($file['downloadUrl']);

                foreach ($parser->parse($lua) as $unique) {
                    $parsed[] = ['file' => $file['name'], 'unique' => $unique];
                }
            } catch (\Throwable $e) {
                // Isolate a per-file failure so the rest of the sync still completes - a
                // partial snapshot (missing one item class) is better than none at all.
                $failed++;
                $this->error("  Failed to sync \"{$file['name']}\": {$e->getMessage()}");
                report($e);
            }
        }

        $uniques = $this->keyById($parsed);

        if ($failed === count($files)) {
            $this->error('Every source file failed - not overwriting the last known-good snapshot.');

            return self::FAILURE;
        }

        // A parse-format mismatch upstream (a renamed prefix, a restructured block) can make
        // every file "succeed" over HTTP while yielding far fewer uniques than before - a
        // silent snapshot collapse the per-file try/catch above can't see. Refuse to overwrite
        // a healthy snapshot with a suspiciously small one; the app keeps serving the last
        // known-good data (a unique with no synced mods yet just renders without them, same
        // as before this feature existed) instead of losing most of its unique catalogue.
        $previous = $store->read();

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

        $this->info(sprintf('%d unique(s) cached from %d file(s)%s.', count($uniques), count($files), $failed > 0 ? ", {$failed} file(s) failed" : ''));
        $this->reportTextSkills($store);

        return self::SUCCESS;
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
        } catch (\Throwable $e) {
            $this->warn("  Could not resolve \"{$ref}\" to a commit sha: {$e->getMessage()}");
            report($e);

            return "{$repo}@{$ref}";
        }
    }
}
