<?php

use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\EquippedItem;
use App\Support\GameEra;
use App\Support\Planner\PobPlanMapper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A jewel in a passive tree was stored as text alone before the jewel editor, which opened
 * empty for it. Each gets the item its text describes, read as an import reads it; the text
 * stays as it is, and so does a jewel an import would keep as text. Plans and
 * trees of an older era are left alone: they are read-only, and the live data is not theirs.
 */
return new class extends Migration
{
    public function up(): void
    {
        $eras = app(GameEra::class);
        $mapper = app(PobPlanMapper::class);

        DB::table('build_plans')->orderBy('id')->each(function (object $plan) use ($eras, $mapper): void {
            $data = json_decode((string) $plan->data, true);

            if (! $eras->isLive($plan->game_patch) || ! is_array($data) || ! is_array($data['sections'] ?? null)) {
                return;
            }

            $restored = $data;

            foreach ($data['sections'] as $key => $section) {
                if (is_array($section) && is_array($section['tree']['allocation'] ?? null)) {
                    $restored['sections'][$key]['tree']['allocation'] = $this->restored($section['tree']['allocation'], $mapper);
                }
            }

            if ($restored !== $data) {
                DB::table('build_plans')->where('id', $plan->id)->update(['data' => json_encode($restored, JSON_THROW_ON_ERROR)]);
            }
        });

        DB::table('shared_trees')->orderBy('id')->each(function (object $tree) use ($eras, $mapper): void {
            $build = json_decode((string) $tree->build, true);

            if (! $eras->isLive($tree->game_patch) || ! is_array($build)) {
                return;
            }

            $restored = $this->restored($build, $mapper);

            if ($restored !== $build) {
                DB::table('shared_trees')->where('id', $tree->id)->update(['build' => json_encode($restored, JSON_THROW_ON_ERROR)]);
            }
        });
    }

    /**
     * The allocation with an item on each jewel that has none.
     *
     * @param  array<array-key, mixed>  $allocation
     * @return array<array-key, mixed>
     */
    private function restored(array $allocation, PobPlanMapper $mapper): array
    {
        $jewels = is_array($allocation['jewels'] ?? null) ? $allocation['jewels'] : [];
        $texts = array_filter($jewels, static fn (mixed $jewel): bool => is_array($jewel)
            && ! isset($jewel['item'])
            && is_string($jewel['rarity'] ?? null)
            && is_string($jewel['baseType'] ?? null)
            && is_array($jewel['mods'] ?? null));

        if ($texts === []) {
            return $allocation;
        }

        $read = $mapper->treeJewels(new BuildSnapshot(
            level: 1,
            class: '',
            ascendancy: null,
            classId: 0,
            treeVersion: '',
            passiveNodes: is_array($allocation['allocated'] ?? null) ? array_values(array_filter($allocation['allocated'], is_int(...))) : [],
            skillGroups: [],
            items: [],
            jewels: $jewels,
            jewelItems: array_map(static fn (array $jewel): EquippedItem => new EquippedItem(
                slot: 'Jewel',
                rarity: $jewel['rarity'],
                name: is_string($jewel['name'] ?? null) ? $jewel['name'] : '',
                baseType: $jewel['baseType'],
                itemLevel: null,
                implicitsCount: 0,
                // A modifier of more lines is one text.
                mods: explode("\n", implode("\n", array_filter($jewel['mods'], is_string(...)))),
            ), $texts),
        ));

        foreach (array_keys($texts) as $node) {
            if (isset($read[$node]['item'])) {
                $allocation['jewels'][$node]['item'] = $read[$node]['item'];
            }
        }

        return $allocation;
    }
};
