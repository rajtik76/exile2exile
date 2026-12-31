<?php

use App\Models\BuildPlan;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Support\GameEra;
use App\Support\Planner\PlanSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => fakeGameData());

test('normalize gives a v5 plan no character level', function () {
    $data = PlanSchema::normalize(['sections' => [PlanSchema::SINGLE_KEY => ['gems' => ['groups' => [['id' => 'g1', 'gems' => [['type' => 'gem', 'id' => 'SkillGemArc']]]]]]]], 5);

    expect($data['sections'][PlanSchema::SINGLE_KEY]['gems'])
        ->characterLevel->toBeNull()
        ->groups->toHaveCount(1);
});

test('normalize takes a draft with an empty slot', function () {
    $data = PlanSchema::normalize(['sections' => [PlanSchema::SINGLE_KEY => [
        'items' => ['slots' => ['helmet' => null]],
        'gems' => ['groups' => [['id' => 'g1', 'gems' => [['type' => 'gem', 'id' => 'SkillGemArc']]]]],
    ]]], 7);

    expect($data['sections'][PlanSchema::SINGLE_KEY]['items']['slots'])->toBe([]);
});

test('the command stores the live plans of an older version in the current one, the data by ids alone', function () {
    fakeGameData();
    $plan = BuildPlan::create(['slug' => 'old-plan', 'title' => 'Old', 'edit_token' => 'token', 'game_patch' => app(GameEra::class)->livePatchOrFail(), 'schema_version' => 8, 'data' => PlanSchema::normalize(['mode' => 'single', 'sections' => ['single' => ['gems' => ['groups' => [['id' => 'g', 'gems' => [['type' => 'gem', 'id' => 'SkillGemArc']]]]]]]], 9)]);
    $changedAt = $plan->updated_at;

    // Data by names: nothing may be stored.
    $this->artisan('planner:upgrade-plans')->assertFailed();
    expect($plan->refresh()->schema_version)->toBe(8);

    Storage::disk('game-data')->put('resources/poe2/ggpk/gems.json', (string) json_encode(['Metadata/Items/Gems/SkillGemArc' => ['name' => 'Arc', 'kind' => 'active']]));
    app()->forgetInstance(IconResolver::class);
    Cache::flush();
    $this->travel(1)->hours();

    $this->artisan('planner:upgrade-plans', ['--dry-run' => true])->expectsOutput('Would upgrade 1 plan(s).')->assertSuccessful();
    expect($plan->refresh()->schema_version)->toBe(8);

    $this->artisan('planner:upgrade-plans')->expectsOutput('Upgraded 1 plan(s).')->assertSuccessful();

    expect($plan->refresh()->schema_version)->toBe(PlanSchema::CURRENT_VERSION)
        ->and($plan->data['sections']['single']['gems']['groups'][0]['gems'][0]['id'])->toBe('Metadata/Items/Gems/SkillGemArc')
        ->and($plan->updated_at->equalTo($changedAt))->toBeTrue();
});

test('the command keeps what an author saves while it runs', function () {
    Storage::disk('game-data')->put('resources/poe2/ggpk/gems.json', (string) json_encode(['Metadata/Items/Gems/SkillGemArc' => ['name' => 'Arc', 'kind' => 'active']]));
    app()->forgetInstance(IconResolver::class);
    Cache::flush();
    $data = PlanSchema::normalize(['mode' => 'single', 'description' => 'Before'], 9);
    $plans = array_map(static fn (string $slug): BuildPlan => BuildPlan::create(['slug' => $slug, 'title' => 'Old', 'edit_token' => $slug, 'game_patch' => app(GameEra::class)->livePatchOrFail(), 'schema_version' => 8, 'data' => $data]), ['first-plan', 'second-plan']);
    $isSaved = false;

    // The author of the second saves it once the command has read the first.
    BuildPlan::retrieved(function (BuildPlan $plan) use ($plans, $data, &$isSaved): void {
        if ($plan->is($plans[0]) && ! $isSaved) {
            $isSaved = true;
            BuildPlan::query()->whereKey($plans[1]->id)->toBase()->update(['data' => json_encode([...$data, 'description' => 'After'])]);
        }
    });

    $this->artisan('planner:upgrade-plans')->expectsOutput('Upgraded 2 plan(s).')->assertSuccessful();

    expect($plans[1]->fresh())
        ->schema_version->toBe(PlanSchema::CURRENT_VERSION)
        ->data->toHaveKey('description', 'After');
});

test('a line that stays text through the upgrade keeps the tags and marks Path of Building gave it', function () {
    Storage::disk('game-data')->put('resources/poe2/ggpk/items.json', (string) json_encode(['Rings/Iron' => ['name' => 'Iron Ring', 'rarity' => 'normal', 'itemClass' => 'Ring', 'gearCategory' => 'Ring', 'modDomain' => 'Item', 'tags' => ['ring', 'default']]]));
    Storage::disk('game-data')->put('resources/poe2/ggpk/mods.json', (string) json_encode([[
        'id' => 'RingLife1', 'name' => 'Hale', 'domain' => 'Item', 'group' => 'Life', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'],
        'rolls' => [['stat' => 'base_maximum_life', 'min' => 5, 'max' => 10]], 'families' => ['Life'], 'spawnWeights' => [['tag' => 'ring', 'weight' => 1], ['tag' => 'default', 'weight' => 0]],
    ]]));
    app()->forgetInstance(IconResolver::class);
    app()->forgetInstance(ModCatalogue::class);
    Cache::flush();

    $stats = PlanSchema::normalize(['mode' => 'single', 'sections' => ['single' => ['items' => ['slots' => ['ring1' => ['rarity' => 'rare', 'base' => ['type' => 'base', 'id' => 'Iron Ring'], 'stats' => [
        ['modId' => null, 'text' => '+7 to maximum Life', 'tags' => ['life']],
        ['modId' => null, 'text' => 'A line no mod has', 'tags' => ['mana', 'caster'], 'crafted' => true],
    ]]]]]]], 8)['sections']['single']['items']['slots']['ring1']['stats'];

    expect(array_column($stats, 'modId'))->toBe(['RingLife1', null])
        ->and($stats[1])->toMatchArray(['text' => 'A line no mod has', 'tags' => ['mana', 'caster'], 'crafted' => true]);
});

test('a unique keeps the name of the base it turned into where the data has no id of it', function () {
    $item = PlanSchema::normalize(['mode' => 'single', 'sections' => ['single' => ['items' => ['slots' => ['gloves' => ['base' => ['type' => 'unique', 'id' => 'Gone Grip'], 'wornAs' => 'Fists of Gone Stone', 'runeforgedBase' => "Runefather's Gone Cap"]]]]]], 8)['sections']['single']['items']['slots']['gloves'];

    expect($item)->toMatchArray(['wornAs' => 'Fists of Gone Stone', 'runeforgedBase' => "Runefather's Gone Cap"]);
});

test('a draft past what a plan may hold is refused before it is read', function (array $sections) {
    $this->postJson(route('planner.drafts.upgrade'), ['schemaVersion' => 8, 'plan' => ['mode' => 'single', 'sections' => $sections]])->assertUnprocessable();
})->with([
    'too many lines on an item' => [['single' => ['items' => ['slots' => ['ring1' => ['stats' => array_fill(0, 21, ['text' => '+7 to maximum Life'])]]]]]],
    'a line that is none' => [['single' => ['items' => ['slots' => ['ring1' => ['stats' => ['+7 to maximum Life']]]]]]],
    'too many slots' => [['single' => ['items' => ['slots' => array_fill(0, 40, ['stats' => []])]]]],
    'too many phases' => [array_fill(0, 100, ['items' => []])],
]);

test('a draft keeps the texts of the Config tab as Path of Building has them', function () {
    $this->postJson(route('planner.drafts.upgrade'), ['schemaVersion' => 8, 'plan' => ['mode' => 'single', 'sections' => ['single' => ['config' => ['inputs' => ['customMods' => 'ends with a space ']]]]]])
        ->assertOk()
        ->assertJsonPath('plan.sections.single.config.inputs.customMods', 'ends with a space ');
});
