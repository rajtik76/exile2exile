<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BuildPlan;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\Upgrades\LegacyUniqueMods;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * One-off: the live era's plans saved before schema v5 move their uniques onto the unique
 * definitions ({@see LegacyUniqueMods}) and are stored at the current schema version.
 *
 * Refuses to run without the definitions (run `poe2:sync-pob-uniques` first): every
 * stored roll would be lost. A plan naming a unique no definition has is left as it is and
 * reported. Plans of older eras are left as they are. Idempotent: a plan already on
 * them is skipped.
 *
 * Never run against production without approval - see the project's CLAUDE.md.
 */
#[Signature('planner:migrate-unique-mods {--dry-run : Report what would change without saving}')]
#[Description('Move stored plans\' unique mods from PoB text lines to definition mod ids')]
class MigrateUniqueMods extends Command
{
    public function handle(LegacyUniqueMods $legacy): int
    {
        if (! $legacy->ready()) {
            $this->error('No unique definitions are loaded - run poe2:sync-pob-uniques first.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $plans = 0;
        $uniques = 0;

        BuildPlan::query()->where('schema_version', '<', PlanSchema::UNIQUE_DEFINITIONS_VERSION)->orderBy('id')->chunkById(50, function ($chunk) use ($legacy, $dryRun, &$plans, &$uniques): void {
            foreach ($chunk as $plan) {
                /** @var BuildPlan $plan */
                if (! $plan->isFromCurrentEra()) {
                    continue;
                }

                $result = $legacy->convert($plan->data);

                if ($result === null) {
                    $this->warn("  {$plan->slug}: a unique has no definition - left as it is.");

                    continue;
                }

                foreach ($result['unmatched'] as $line) {
                    $this->line("  {$plan->slug} {$line}: no mod shows it, left at the top of its range");
                }

                $plans++;
                $uniques += $result['uniques'];

                if (! $dryRun) {
                    $plan->data = PlanSchema::normalize($result['data'], $plan->schema_version);
                    $plan->schema_version = PlanSchema::CURRENT_VERSION;
                    $plan->save();
                }
            }
        });

        $this->info(sprintf('%s %d plan(s), %d unique item(s).', $dryRun ? 'Would migrate' : 'Migrated', $plans, $uniques));

        return self::SUCCESS;
    }
}
