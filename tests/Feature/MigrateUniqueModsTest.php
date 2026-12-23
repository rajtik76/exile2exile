<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Pob\Uniques\PobUniqueStore;
use App\Support\Planner\PlanSchema;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $mod = static fn (string $text, int $min, int $max, ?int $displayMin = null, ?int $displayMax = null): array => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [$text], 'rolls' => [['stat' => 's', 'min' => $min, 'max' => $max, 'displayMin' => $displayMin ?? $min, 'displayMax' => $displayMax ?? $max]]];

    fakeGameData(files: [
        'resources/poe2/ggpk/items.json' => ['Byrnabas' => ['icon' => 'Uniques/Byrnabas.png', 'rarity' => 'unique', 'category' => 'Belt']],
        'resources/poe2/ggpk/unique_mods.json' => [
            'UniqueIncreasedMana9' => $mod('+(40-60) to maximum Mana', 40, 60),
            'UniqueLifeRegeneration2' => $mod('(7-12) Life Regeneration per second', 420, 720, 7, 12),
            'UniqueColdResist1' => $mod('+(30-40)% to Cold Resistance', 30, 40),
            'UniqueLightningResist1' => $mod('+(30-40)% to Lightning Resistance', 30, 40),
            'UniqueAddedPhysical1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ['Adds (2-3) to (6-8) Physical Damage', '(10-20)% increased Attack Speed'], 'rolls' => [
                ['stat' => 'a', 'min' => 2, 'max' => 3, 'displayMin' => 2, 'displayMax' => 3],
                ['stat' => 'b', 'min' => 6, 'max' => 8, 'displayMin' => 6, 'displayMax' => 8],
                ['stat' => 'c', 'min' => 10, 'max' => 20, 'displayMin' => 10, 'displayMax' => 20],
            ]],
            'UniqueSpectrumLife1' => $mod('(2-3)% increased maximum Life', 2, 3),
            'UniqueSpectrumSpirit1' => $mod('+(5-10) to Spirit', 5, 10),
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
    ], 'Skysliver' => [
        'unique' => 'Skysliver',
        'base' => 'Winged Spear',
        'explicits' => [['id' => 'UniqueAddedPhysical1']],
    ], 'Grand Spectrum' => [
        'unique' => 'Grand Spectrum',
        'base' => 'Ruby',
        'explicits' => [
            ['id' => 'UniqueSpectrumLife1', 'when' => ['base' => ['Ruby']]],
            ['id' => 'UniqueSpectrumSpirit1', 'when' => ['base' => ['Emerald']]],
        ],
        'choices' => [['id' => 'base', 'label' => 'Base', 'options' => [['id' => 'Ruby', 'label' => 'Ruby', 'base' => 'Ruby'], ['id' => 'Emerald', 'label' => 'Emerald', 'base' => 'Emerald']]]],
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

test('a plan already on the definitions is left as it is', function () {
    $plan = planWithBelt('livePlan0005', sameEraPatch(), [
        'base' => ['type' => 'unique', 'id' => 'Byrnabas'],
        'uniqueMods' => [['id' => 'UniqueIncreasedMana9', 'values' => [41]]],
    ]);
    $plan->update(['schema_version' => PlanSchema::UNIQUE_DEFINITIONS_VERSION]);

    $this->artisan('planner:migrate-unique-mods')->assertSuccessful();

    expect($plan->refresh()->schema_version)->toBe(PlanSchema::UNIQUE_DEFINITIONS_VERSION)
        ->and($plan->data['sections']['single']['items']['slots']['belt']['uniqueMods'])->toBe([['id' => 'UniqueIncreasedMana9', 'values' => [41]]]);
});

test('a unique once keyed by name and base is the name, its base an option', function () {
    $plan = planWithBelt('livePlan0002', sameEraPatch(), [
        'base' => ['type' => 'unique', 'id' => 'Grand Spectrum, Emerald'],
        'uniqueMods' => [['key' => '+# to Spirit', 'values' => [7]]],
    ]);

    $this->artisan('planner:migrate-unique-mods')->assertSuccessful();

    $belt = $plan->refresh()->data['sections']['single']['items']['slots']['belt'];

    expect($belt['base'])->toBe(['type' => 'unique', 'id' => 'Grand Spectrum'])
        ->and($belt['picks'])->toBe(['base' => 'Emerald'])
        ->and($belt['uniqueMods'])->toBe([['id' => 'UniqueSpectrumSpirit1', 'values' => [7]]]);
});

test('a mod of several lines stored as one key reads every line', function () {
    $plan = planWithBelt('livePlan0003', sameEraPatch(), [
        'base' => ['type' => 'unique', 'id' => 'Skysliver'],
        'uniqueMods' => [['key' => "Adds # to # Physical Damage\n#% increased Attack Speed", 'values' => [3, 7, 15]]],
    ]);

    $this->artisan('planner:migrate-unique-mods')->assertSuccessful();

    expect($plan->refresh()->data['sections']['single']['items']['slots']['belt']['uniqueMods'])
        ->toBe([['id' => 'UniqueAddedPhysical1', 'values' => [3, 7, 15]]]);
});

test('without the definitions nothing is migrated', function () {
    File::deleteDirectory(config()->string('poe.pob_uniques.storage_path'));
    config()->set('poe.pob_uniques.manual_path', '/nonexistent/manual-uniques.json');
    $plan = planWithBelt('livePlan0004', sameEraPatch(), [
        'base' => ['type' => 'unique', 'id' => 'Byrnabas'],
        'uniqueMods' => [['key' => '+# to maximum Mana', 'values' => [43]]],
    ]);

    $this->artisan('planner:migrate-unique-mods')->assertFailed();

    expect($plan->refresh()->schema_version)->toBe(4);
});

test('opening a plan in the editor moves it onto the definitions first', function () {
    $plan = planWithBelt('livePlan0005', sameEraPatch(), [
        'base' => ['type' => 'unique', 'id' => 'Byrnabas'],
        'uniqueMods' => [['key' => '+# to maximum Mana', 'values' => [43]]],
    ]);

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->get(route('planner.edit', ['plan' => $plan->slug]))
        ->assertOk();

    expect($plan->refresh()->schema_version)->toBe(PlanSchema::CURRENT_VERSION)
        ->and($plan->data['sections']['single']['items']['slots']['belt']['uniqueMods'][0])->toBe(['id' => 'UniqueIncreasedMana9', 'values' => [43]]);
});
