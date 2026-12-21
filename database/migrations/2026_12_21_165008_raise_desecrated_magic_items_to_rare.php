<?php

use App\Pob\ModCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A plan stored an item's rarity read off its mod count, so a rare of one or two mods,
 * a desecrated one among them, was stored magic. The rarity is now the author's, and
 * desecration goes on a rare item only: such an item, or a jewel in its sockets, is
 * raised to rare, so validation and a plan's conversion to a newer era keep its
 * desecrated mod. Plans of every era: the mods are read by the live catalogue, which
 * converts them.
 */
return new class extends Migration
{
    public function up(): void
    {
        $catalogue = app(ModCatalogue::class);

        DB::table('build_plans')->orderBy('id')->each(function (object $plan) use ($catalogue): void {
            $data = json_decode((string) $plan->data, true);

            if (! is_array($data) || ! is_array($data['sections'] ?? null)) {
                return;
            }

            $raised = $data;

            foreach ($data['sections'] as $sectionKey => $section) {
                foreach (is_array($section['items']['slots'] ?? null) ? $section['items']['slots'] : [] as $slot => $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $item = $this->raised($item, $catalogue);

                    foreach (is_array($item['jewels'] ?? null) ? $item['jewels'] : [] as $index => $jewel) {
                        if (is_array($jewel)) {
                            $item['jewels'][$index] = $this->raised($jewel, $catalogue);
                        }
                    }

                    $raised['sections'][$sectionKey]['items']['slots'][$slot] = $item;
                }
            }

            if ($raised !== $data) {
                DB::table('build_plans')->where('id', $plan->id)->update(['data' => json_encode($raised, JSON_THROW_ON_ERROR)]);
            }
        });
    }

    /**
     * The item, rare where it is magic with a desecrated mod.
     *
     * @param  array<array-key, mixed>  $item
     * @return array<array-key, mixed>
     */
    private function raised(array $item, ModCatalogue $catalogue): array
    {
        if (($item['rarity'] ?? null) !== 'magic' || ! is_array($item['stats'] ?? null)) {
            return $item;
        }

        $ids = array_values(array_filter(array_map(
            static fn (mixed $stat): ?string => is_array($stat) && is_string($stat['modId'] ?? null) ? $stat['modId'] : null,
            $item['stats'],
        )));

        return $catalogue->hasDesecrated($ids) ? ['rarity' => 'rare'] + $item : $item;
    }
};
