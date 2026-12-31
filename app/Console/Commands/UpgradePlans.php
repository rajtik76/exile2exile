<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BuildPlan;
use App\Pob\IconResolver;
use App\Support\Planner\PlanSchema;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Stores every live-era plan of an older schema version in the current one. A plan is upgraded
 * whenever it is read, so this only tidies the database. No migration: that runs while the
 * previous container still serves, whose code cannot read what this writes. A plan of an older
 * era stays as it is, read by its own archived data.
 */
#[Signature('planner:upgrade-plans {--dry-run : Report what would change without saving}')]
#[Description('Store the plans of older schema versions in the current one, after a deploy')]
class UpgradePlans extends Command
{
    public function handle(IconResolver $icons): int
    {
        // Data from before it was keyed by the game's ids would leave the names in for good.
        if ($icons->gemId('SkillGemArc') === null || ! str_contains((string) $icons->gemId('SkillGemArc'), '/')) {
            $this->error('The live game data is not keyed by the ids of the game.');

            return self::FAILURE;
        }

        $upgraded = 0;

        foreach (BuildPlan::query()->where('schema_version', '<', PlanSchema::CURRENT_VERSION)->pluck('id') as $id) {
            $upgraded += (int) DB::transaction(fn (): bool => $this->upgrade($id));
        }

        $this->info(sprintf('%s %d plan(s).', $this->option('dry-run') ? 'Would upgrade' : 'Upgraded', $upgraded));

        return self::SUCCESS;
    }

    /**
     * Reads the plan again under a lock: its author may have saved it since the command began.
     */
    private function upgrade(int $id): bool
    {
        $plan = BuildPlan::query()->lockForUpdate()->find($id);

        // One from before the unique definitions has its own way there (LegacyUniqueMods).
        if ($plan === null
            || $plan->schema_version >= PlanSchema::CURRENT_VERSION
            || $plan->schema_version < PlanSchema::UNIQUE_DEFINITIONS_VERSION
            || ! $plan->isFromCurrentEra()) {
            return false;
        }

        if (! $this->option('dry-run')) {
            $plan->data = PlanSchema::normalize($plan->data, $plan->schema_version);
            $plan->schema_version = PlanSchema::CURRENT_VERSION;
            // Nobody edited it, so its date stays. Its savedVersion() changes: an author with an
            // unsaved draft is asked once which of the two to keep.
            BuildPlan::withoutTimestamps(static fn (): bool => $plan->saveQuietly());
        }

        return true;
    }
}
