<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BuildPlan;
use App\Pob\IconResolver;
use App\Pob\Uniques\UniquePicks;
use App\Support\Planner\Matching\UniqueModMatcher;
use App\Support\Planner\PlanSchema;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * One-off: the live era's plans saved before schema v5 move their uniques to the unique
 * definitions (see UniqueCatalog). A unique's stored text lines (`{key, values}`, a line
 * with its numbers blanked) are filled back in and read off by its definition
 * ({@see UniqueModMatcher}): its mods by GGPK mod id at raw values, a mod no line shows at
 * the top of its range. Its PoB variant pick becomes its options picked. The plan is then
 * stored at the current schema version.
 *
 * Run after `poe2:sync-pob-uniques` has written the definitions: without them every mod
 * goes to the top of its range. Plans of older eras are left as they are: their uniques
 * are not on the live definitions. Idempotent: a plan already at the current version is
 * skipped.
 *
 * Never run against production without approval - see the project's CLAUDE.md.
 */
#[Signature('planner:migrate-unique-mods {--dry-run : Report what would change without saving}')]
#[Description('Move stored plans\' unique mods from PoB text lines to definition mod ids')]
class MigrateUniqueMods extends Command
{
    public function handle(IconResolver $icons, UniqueModMatcher $matcher): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $plans = 0;
        $uniques = 0;

        BuildPlan::query()->where('schema_version', '<', PlanSchema::CURRENT_VERSION)->orderBy('id')->chunkById(50, function ($chunk) use ($icons, $matcher, $dryRun, &$plans, &$uniques): void {
            foreach ($chunk as $plan) {
                /** @var BuildPlan $plan */
                if (! $plan->isFromCurrentEra()) {
                    continue;
                }

                $data = $plan->data;

                foreach (is_array($data['sections'] ?? null) ? $data['sections'] : [] as $sectionKey => $section) {
                    foreach (is_array($section['items']['slots'] ?? null) ? $section['items']['slots'] : [] as $slotKey => $item) {
                        if (! is_array($item) || ($item['base']['type'] ?? null) !== 'unique' || ! is_string($item['base']['id'] ?? null)) {
                            continue;
                        }

                        $key = $icons->uniqueKey($item['base']['id']);
                        $definition = $icons->uniqueDefinition($key);
                        $picks = $definition !== null ? UniquePicks::valid(UniquePicks::fromStoredVariant($item['variant'] ?? null), $definition) : [];
                        $lines = array_map(self::filledLine(...), array_filter(is_array($item['uniqueMods'] ?? null) ? $item['uniqueMods'] : [], is_array(...)));
                        $result = $matcher->match($key, $picks, array_values($lines));

                        $data['sections'][$sectionKey]['items']['slots'][$slotKey] = ['base' => ['type' => 'unique', 'id' => $key], 'uniqueMods' => $result['mods'], 'picks' => $picks] + $item;
                        unset($data['sections'][$sectionKey]['items']['slots'][$slotKey]['variant']);
                        $uniques++;

                        foreach ($result['unmatched'] as $line) {
                            $this->line("  {$plan->slug} {$key}: no mod shows \"{$line}\", left at the top of its range");
                        }
                    }
                }

                $plans++;

                if (! $dryRun) {
                    $plan->data = PlanSchema::normalize($data, $plan->schema_version);
                    $plan->schema_version = PlanSchema::CURRENT_VERSION;
                    $plan->save();
                }
            }
        });

        $this->info(sprintf('%s %d plan(s), %d unique item(s).', $dryRun ? 'Would migrate' : 'Migrated', $plans, $uniques));

        return self::SUCCESS;
    }

    /**
     * A stored v4 line, its `#`s filled with its values as the game shows them.
     *
     * @param  array<string, mixed>  $mod
     */
    private static function filledLine(array $mod): string
    {
        $values = is_array($mod['values'] ?? null) ? array_values($mod['values']) : [];
        $index = 0;

        return (string) preg_replace_callback('/#/', static function () use ($values, &$index): string {
            $value = $values[$index++] ?? null;

            return is_numeric($value) ? rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') : '#';
        }, is_string($mod['key'] ?? null) ? $mod['key'] : '');
    }
}
