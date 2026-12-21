<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Pob\Uniques\PobUniqueStore;
use App\Support\Planner\PlanSchema;

beforeEach(function () {
    $mod = static fn (string $text, int $min, int $max, ?int $displayMin = null, ?int $displayMax = null): array => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [$text], 'rolls' => [['stat' => 's', 'min' => $min, 'max' => $max, 'displayMin' => $displayMin ?? $min, 'displayMax' => $displayMax ?? $max]]];

    fakeGameData(files: [
        'resources/poe2/ggpk/items.json' => ['Byrnabas' => ['icon' => 'Uniques/Byrnabas.png', 'rarity' => 'unique', 'category' => 'Belt']],
        'resources/poe2/ggpk/unique_mods.json' => [
            'UniqueIncreasedMana9' => $mod('+(40-60) to maximum Mana', 40, 60),
            'UniqueLifeRegeneration2' => $mod('(7-12) Life Regeneration per second', 420, 720, 7, 12),
            'UniqueColdResist1' => $mod('+(30-40)% to Cold Resistance', 30, 40),
            'UniqueLightningResist1' => $mod('+(30-40)% to Lightning Resistance', 30, 40),
        ],
    ]);
    fakePobUniquesRoot();
    app(PobUniqueStore::class)->write(['Byrnabas' => [
        'unique' => 'Byrnabas',
        'base' => 'Wide Belt',
        'explicits' => [
            ['id' => 'UniqueIncreasedMana9'],
            ['id' => 'UniqueLightningResist1', 'when' => ['group1' => ['1']]],
            ['id' => 'UniqueColdResist1', 'when' => ['group1' => ['2']]],
            ['id' => 'UniqueLifeRegeneration2'],
        ],
        'choices' => [['id' => 'group1', 'label' => 'Variant', 'options' => [['id' => '1', 'label' => 'Lightning'], ['id' => '2', 'label' => 'Cold']]]],
    ]], 'repo@sha');
});

/**
 * @param  array<string, mixed>  $belt
 */
function planWithBelt(string $slug, string $patch, array $belt): BuildPlan
{
    $data = PlanSchema::blank();
    $data['sections']['single']['items']['slots']['belt'] = $belt;

    return BuildPlan::create(['slug' => $slug, 'edit_token' => str_repeat('a', 64), 'title' => 'Plan', 'schema_version' => 4, 'data' => $data, 'game_patch' => $patch]);
}

test('a live plan reads its unique\'s stored lines back as mods by id, its variant as its option', function () {
    $plan = planWithBelt('livePlan0001', sameEraPatch(), [
        'base' => ['type' => 'unique', 'id' => 'Byrnabas'],
        'variant' => ['version' => 3, 'groups' => [1 => 2]],
        'uniqueMods' => [
            ['key' => '+# to maximum Mana', 'values' => [43]],
            ['key' => '+#% to Cold Resistance', 'values' => [35]],
            ['key' => 'Cannot be Chilled', 'values' => []],
        ],
    ]);

    $this->artisan('planner:migrate-unique-mods')->assertSuccessful();

    $plan->refresh();
    $belt = $plan->data['sections']['single']['items']['slots']['belt'];

    expect($plan->schema_version)->toBe(PlanSchema::CURRENT_VERSION)
        ->and($belt['picks'])->toBe(['group1' => '2'])
        ->and($belt)->not->toHaveKey('variant')
        // A mod no stored line shows keeps the top of its range.
        ->and($belt['uniqueMods'])->toBe([
            ['id' => 'UniqueIncreasedMana9', 'values' => [43]],
            ['id' => 'UniqueColdResist1', 'values' => [35]],
            ['id' => 'UniqueLifeRegeneration2', 'values' => [720]],
        ]);
});

test('a plan of an older era is left as it is', function () {
    $plan = planWithBelt('oldPlan00001', olderEraPatch(), [
        'base' => ['type' => 'unique', 'id' => 'Byrnabas'],
        'uniqueMods' => [['key' => '+# to maximum Mana', 'values' => [43]]],
    ]);

    $this->artisan('planner:migrate-unique-mods')->assertSuccessful();

    expect($plan->refresh()->schema_version)->toBe(4)
        ->and($plan->data['sections']['single']['items']['slots']['belt']['uniqueMods'])->toBe([['key' => '+# to maximum Mana', 'values' => [43]]]);
});
