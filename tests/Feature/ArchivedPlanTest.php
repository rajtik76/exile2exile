<?php

use App\Models\BuildPlan;
use App\Services\GameDataReleases;
use App\Services\TreeSnapshots;
use App\Support\Planner\PlanSchema;
use App\Tree\ClassCatalog;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

/*
 * A guide from a finished game era is shown with that era's archived items, gems and
 * passive tree, and converted onto the live data only when asked.
 */

/**
 * @return list<array<string, mixed>>
 */
function archivedPlanMods(int $lifeMin, int $lifeMax, bool $withOldMod, string $strengthTag, string $lifeAltFamily): array
{
    $mods = [
        ['id' => 'LifeAlt1', 'name' => 'Sturdy', 'domain' => 'Item', 'group' => 'LifeAlt', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 1, 'max' => 3]], 'families' => [$lifeAltFamily], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]]],
        ['id' => 'Strength1', 'name' => 'of the Brute', 'domain' => 'Item', 'group' => 'Strength', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to Strength'], 'rolls' => [['stat' => 'strength', 'min' => 4, 'max' => 8]], 'families' => ['Strength'], 'spawnWeights' => [['tag' => $strengthTag, 'weight' => 1000]]],
        ['id' => 'IncreasedLife1', 'name' => 'Hale', 'domain' => 'Item', 'group' => 'IncreasedLife', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => $lifeMin, 'max' => $lifeMax]], 'families' => ['IncreasedLife'], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]]],
    ];

    if ($withOldMod) {
        $mods[] = ['id' => 'OldMod1', 'name' => 'of Yore', 'domain' => 'Item', 'group' => 'Old', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to Old Stat'], 'rolls' => [['stat' => 'old', 'min' => 1, 'max' => 5]], 'families' => ['Old'], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]]];
    }

    return $mods;
}

/**
 * @return array<string, mixed>
 */
function archivedThornguard(): array
{
    return ['syncedAt' => '2026-01-01T00:00:00Z', 'sourceRef' => 'test', 'uniques' => [
        'Thornguard' => ['unique' => 'Thornguard', 'base' => 'Strider Vest', 'explicits' => [['id' => 'UniqueIncreasedLife1']]],
    ]];
}

/**
 * @return array<string, mixed>
 */
function thornguardLifeMod(int $min, int $max): array
{
    return ['UniqueIncreasedLife1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ["+({$min}-{$max}) to maximum Life"], 'rolls' => [['stat' => 'base_maximum_life', 'min' => $min, 'max' => $max]]]];
}

/**
 * Live data knows the circlet, Alpha and a re-ranged life mod; the 0.4 archive also
 * knows an old hat, Beta, a mod that is gone now and the Witch's Hexblade ascendancy.
 */
function archivedEraPlan(): BuildPlan
{
    $root = fakeGameDataRoot();
    config()->set('poe.eras', ['4.4' => ['era' => '0.4', 'name' => 'Old Days'], '4.5' => '0.5']);

    $circlet = ['icon' => 'Helmets/Circlet.png', 'itemClass' => 'Helmet', 'gearCategory' => 'Helmet', 'modDomain' => 'Item', 'tags' => ['helmet']];
    $thornguard = ['icon' => 'Uniques/Thornguard.png', 'rarity' => 'unique', 'category' => 'Body Armour'];
    $uniques = fakePobUniquesRoot();
    File::ensureDirectoryExists($uniques);
    File::put("{$uniques}/current.json", (string) json_encode(archivedThornguard()));
    $alpha = ['name' => 'Alpha', 'icon' => 'Skills/Alpha.png', 'color' => 'b', 'kind' => 'active'];

    fakeGameData(files: [
        'resources/poe2/ggpk/items.json' => ['Gilded Circlet' => $circlet, 'Thornguard' => $thornguard],
        'resources/poe2/ggpk/gems.json' => ['SkillGemAlpha' => [...$alpha, 'type' => 'active', 'maxLevel' => 10, 'maxQuality' => 20]],
        'resources/poe2/ggpk/mods.json' => archivedPlanMods(10, 20, false, 'body_armour', 'IncreasedLife'),
        'resources/poe2/ggpk/unique_mods.json' => thornguardLifeMod(60, 90),
        ClassCatalog::PATH => [catalogClass(0, 'Witch', ['Witch2' => 'Blood Mage'])],
    ]);

    $archive = "{$root}/archive/4.4.3.1";
    $archived = [
        'resources/poe2/ggpk/items.json' => ['Gilded Circlet' => $circlet, 'Thornguard' => $thornguard, 'Old Hat' => ['icon' => 'Armours/Hat.png', 'itemClass' => 'Body Armour', 'gearCategory' => 'Body Armour', 'modDomain' => 'Item', 'tags' => ['body_armour']]],
        'resources/poe2/ggpk/gems.json' => ['SkillGemAlpha' => $alpha, 'SkillGemBeta' => ['name' => 'Beta', 'icon' => 'Skills/Beta.png', 'color' => 'r', 'kind' => 'active']],
        'resources/poe2/ggpk/mods.json' => archivedPlanMods(5, 15, true, 'default', 'LifeAlt'),
        'pob-uniques/current.json' => archivedThornguard(),
        'resources/poe2/ggpk/unique_mods.json' => thornguardLifeMod(80, 120),
        'public/tree/current/data.json' => ['nodes' => [], 'classes' => []],
        ClassCatalog::PATH => [catalogClass(0, 'Witch', ['Witch2' => 'Blood Mage', 'Witch9' => 'Hexblade'])],
        'public/tree/current/version.json' => ['v' => 'oldhash', 'patch' => '4.4.3.1'],
        'public/icons/poe2/Helmets/Circlet.png' => '',
    ];

    foreach ($archived as $path => $contents) {
        File::ensureDirectoryExists(dirname("{$archive}/{$path}"));
        File::put("{$archive}/{$path}", is_string($contents) ? $contents : (string) json_encode($contents));
    }

    fakeTreeSnapshot('4.4.3.1');

    $data = PlanSchema::blank();
    $data['tabs'] = PlanSchema::baseTabs();
    $data['build'] = ['className' => 'Witch', 'ascendId' => 'Witch9'];
    $data['sections']['act-1']['items']['slots'] = [
        'helmet' => ['base' => ['type' => 'base', 'id' => 'Gilded Circlet'], 'stats' => [
            ['modId' => 'IncreasedLife1', 'text' => '+7 to maximum Life', 'values' => [7]],
            ['modId' => 'OldMod1', 'text' => '+3 to Old Stat', 'values' => [3]],
            ['modId' => 'Strength1', 'text' => '+5 to Strength', 'values' => [5]],
            ['modId' => 'LifeAlt1', 'text' => '+2 to maximum Life', 'values' => [2]],
        ]],
        'body' => ['base' => ['type' => 'base', 'id' => 'Old Hat']],
    ];
    $data['sections']['act-2']['items']['slots'] = [
        'body' => ['base' => ['type' => 'unique', 'id' => 'Thornguard'], 'uniqueMods' => [['id' => 'UniqueIncreasedLife1', 'values' => [110]]]],
    ];
    $data['sections']['single']['items']['slots'] = [
        'body' => ['base' => ['type' => 'base', 'id' => 'Old Hat']],
    ];
    $data['sections']['act-1']['gems']['groups'] = [
        ['id' => 'g-1', 'gems' => [['type' => 'gem', 'id' => 'SkillGemAlpha'], ['type' => 'gem', 'id' => 'SkillGemBeta']]],
    ];

    return BuildPlan::create([
        'slug' => 'oldPlan0001',
        'edit_token' => str_repeat('a', 64),
        'title' => 'Old Witch',
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => PlanSchema::canonicalize($data),
        'game_patch' => '4.4.3.1',
    ]);
}

test('a guide from a finished era is shown with its archived catalogues and tree', function () {
    $plan = archivedEraPlan();

    $this->get(route('planner.show', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('planner/show')
            ->where('archive', [
                'gameEra' => '0.4',
                'eraName' => 'Old Days',
                'treePatch' => '4.4.3.1',
                'treeVersion' => app(TreeSnapshots::class)->version('4.4.3.1'),
            ])
            ->where('references.base:Old Hat.name', 'Old Hat')
            ->where('references.base:Gilded Circlet.icon', '/icons/eras/4.4.3.1/Helmets/Circlet.png')
            ->where('references.gem:SkillGemBeta.name', 'Beta')
            ->has('mods.OldMod1')
            ->where('meta.title', 'Old Witch (PoE2 0.4)')
            // Named by the archive's own class catalog: the live one has no Hexblade.
            ->where('ascendancyName', 'Hexblade')
        );
});

test('the source of a skill in a plan from before version 8 is read off the archive of its era', function () {
    $plan = archivedEraPlan();
    $archive = app(GameDataReleases::class)->archivePath('4.4.3.1').'/resources/poe2/ggpk';

    foreach (['items' => ['Old Hat', ['grantedSkills' => [['gem' => 'SkillGemBeta', 'name' => 'Beta', 'source' => 'implicit']]]], 'gems' => ['SkillGemBeta', ['origins' => ['item']]]] as $file => [$key, $added]) {
        $data = json_decode((string) File::get("{$archive}/{$file}.json"), true);
        $data[$key] = [...$data[$key], ...$added];
        File::put("{$archive}/{$file}.json", (string) json_encode($data));
    }

    $data = $plan->data;
    $data['sections']['act-1']['gems']['groups'] = [['id' => 'g-1', 'gems' => [['type' => 'gem', 'id' => 'SkillGemBeta']]]];
    $plan->update(['data' => $data, 'schema_version' => 7]);

    $this->get(route('planner.show', $plan))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('plan.sections.act-1.gems.groups.0.source', ['type' => 'item', 'slot' => 'body']));
});

test('a guide whose era was never archived falls back to the stand-in', function () {
    fakeGameDataRoot();
    config()->set('poe.eras', ['4.4' => '0.4', '4.5' => '0.5']);
    $plan = BuildPlan::create(['slug' => 'oldPlan0002', 'edit_token' => str_repeat('a', 64), 'title' => 'Old', 'schema_version' => PlanSchema::CURRENT_VERSION, 'data' => PlanSchema::blank(), 'game_patch' => '4.4.3.1']);

    $this->get(route('planner.show', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('archived-build'));
});

test('converting a guide maps it onto the live data and drops what no longer fits, with a report', function () {
    $plan = archivedEraPlan();

    $this->get(route('planner.convert', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('planner/edit')
            ->where('mode', 'create')
            ->where('slug', null)
            ->where('title', 'Old Witch')
            ->where('plan.sections.act-1.items.slots.helmet.stats.0.text', '+10 to maximum Life')
            ->where('plan.sections.act-1.items.slots.helmet.stats.0.values', [10])
            ->has('plan.sections.act-1.items.slots.helmet.stats', 1)
            ->missing('plan.sections.act-1.items.slots.body')
            ->missing('plan.sections.single.items.slots.body')
            ->where('plan.sections.act-2.items.slots.body.uniqueMods', [['id' => 'UniqueIncreasedLife1', 'values' => [90]]])
            ->where('plan.sections.act-1.gems.groups.0.gems', [['type' => 'gem', 'id' => 'SkillGemAlpha']])
            ->where('conversion.slug', 'oldPlan0001')
            // Onto the live data, where the Hexblade no longer exists.
            ->where('ascendancyName', null)
            ->where('conversion.gear.removed', [
                ['kind' => 'mod', 'name' => '+3 to Old Stat', 'phases' => ['Act I']],
                ['kind' => 'mod', 'name' => '+5 to Strength', 'phases' => ['Act I']],
                ['kind' => 'mod', 'name' => '+2 to maximum Life', 'phases' => ['Act I']],
                ['kind' => 'item', 'name' => 'Old Hat', 'phases' => ['Act I']],
                ['kind' => 'gem', 'name' => 'Beta', 'phases' => ['Act I']],
            ])
            ->where('conversion.gear.changed', [
                ['kind' => 'mod', 'name' => 'Hale', 'before' => '+7 to maximum Life', 'after' => '+10 to maximum Life', 'phases' => ['Act I']],
                ['kind' => 'uniqueMod', 'name' => 'UniqueIncreasedLife1', 'before' => '110', 'after' => '90', 'phases' => ['Act II']],
            ])
        );

    expect(BuildPlan::count())->toBe(1);
});

test('converting a guide reports a gem level the live gem does not reach', function () {
    $plan = archivedEraPlan();
    $data = $plan->data;
    $data['sections']['act-1']['gems']['groups'] = [['id' => 'g-1', 'gems' => [['type' => 'gem', 'id' => 'SkillGemAlpha', 'level' => 20, 'quality' => 5]]]];
    $plan->update(['data' => $data]);

    $this->get(route('planner.convert', $plan))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plan.sections.act-1.gems.groups.0.gems', [['type' => 'gem', 'id' => 'SkillGemAlpha', 'quality' => 5]])
            ->where('conversion.gear.changed.1', ['kind' => 'gem', 'name' => 'Alpha', 'before' => 'level 20, 5% quality', 'after' => '5% quality', 'phases' => ['Act I']])
        );
});

test('a live guide has nothing to convert', function () {
    fakeGameDataRoot();
    $plan = BuildPlan::create(['slug' => 'livePlan001', 'edit_token' => str_repeat('a', 64), 'title' => 'Live', 'schema_version' => PlanSchema::CURRENT_VERSION, 'data' => PlanSchema::blank()]);

    $this->get(route('planner.convert', $plan))->assertNotFound();
});

test('freezing an era publishes only its icons', function () {
    $root = fakeGameDataRoot();
    File::ensureDirectoryExists("{$root}/archive/4.4.3.1/public/icons/poe2");

    app(GameDataReleases::class)->linkEraIcons();

    expect(readlink("{$root}/era-icons/4.4.3.1"))->toBe('../archive/4.4.3.1/public/icons/poe2')
        ->and(is_dir("{$root}/era-icons/4.4.3.1"))->toBeTrue();
});

test('icons that cannot be published do not keep a new era from going live', function () {
    $root = fakeGameDataRoot();
    config()->set('poe.eras', ['4.5' => '0.5', '5.0' => '1.0']);
    fakeGameDataRelease('4.5.5.0');
    fakeGameDataRelease('5.0.0.1');
    File::put("{$root}/era-icons", 'not a directory');
    $releases = app(GameDataReleases::class);

    $releases->prepareToServe('5.0.0.1', '4.5.5.0');

    expect($releases->archivedVersions())->toBe(['4.5.5.0']);
});

test('converting a guide goes by the ids of the live data', function () {
    $plan = archivedEraPlan();
    $data = $plan->data;
    $data['sections']['act-2']['items']['slots']['body']['base'] = ['type' => 'unique', 'id' => 'The Biting Gale'];
    $plan->update(['data' => $data]);

    $disk = Storage::disk('game-data');
    $items = json_decode((string) $disk->get('resources/poe2/ggpk/items.json'), true);
    $items['Kingsguard'] = ['name' => 'The Biting Gale', 'icon' => 'Uniques/Kingsguard.png', 'rarity' => 'unique', 'category' => 'Body Armour'];
    $disk->put('resources/poe2/ggpk/items.json', (string) json_encode($items));
    $disk->put('resources/poe2/ggpk/uniques.json', (string) json_encode([
        ['id' => 'Kingsguard', 'name' => 'The Biting Gale', 'category' => 'Body Armour', 'gearCategory' => 'Body Armour', 'variants' => []],
    ]));

    $this->get(route('planner.convert', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plan.sections.act-2.items.slots.body.base', ['type' => 'unique', 'id' => 'Kingsguard'])
        );
});

test('converting a guide keeps a unique value that was past its range before the patch', function () {
    $plan = archivedEraPlan();
    $data = $plan->data;
    $data['sections']['act-2']['items']['slots']['body']['uniqueMods'][0]['values'] = [130];
    $plan->update(['data' => $data]);

    $this->get(route('planner.convert', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plan.sections.act-2.items.slots.body.uniqueMods', [['id' => 'UniqueIncreasedLife1', 'values' => [130]]])
            ->has('conversion.gear.changed', 1)
            ->where('conversion.gear.changed.0.kind', 'mod')
        );
});

test('converting a guide keeps a modifier that only a socketed rune makes room for', function (array $sockets, int $kept) {
    $plan = archivedEraPlan();
    $data = $plan->data;
    $data['sections']['act-1']['items']['slots']['helmet'] = [
        'base' => ['type' => 'base', 'id' => 'Gilded Circlet'],
        'rarity' => 'magic',
        'sockets' => $sockets,
        'stats' => [
            ['modId' => 'IncreasedLife1', 'text' => '+12 to maximum Life', 'values' => [12]],
            ['modId' => 'LifeAlt1', 'text' => '+2 to maximum Life', 'values' => [2]],
        ],
    ];
    $plan->update(['data' => $data]);

    $rune = ['levelRequirement' => null, 'effects' => [], 'bonded' => [], 'slotClasses' => ['Helmet' => ['Helmet']], 'slotFlags' => ['Helmet' => null], 'effectStats' => [
        ['slot' => 'Helmet', 'stats' => [['stat' => 'local_maximum_prefixes_allowed_+', 'value' => 1]]],
    ]];
    $disk = Storage::disk('game-data');
    $disk->put('resources/poe2/ggpk/runes.json', (string) json_encode(['Roomy Rune' => $rune]));
    $disk->put('resources/poe2/ggpk/mods.json', (string) json_encode(archivedPlanMods(10, 20, false, 'body_armour', 'LifeAlt')));

    $this->get(route('planner.convert', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('plan.sections.act-1.items.slots.helmet.stats', $kept)
        );
})->with([
    'with the rune' => [[['type' => 'rune', 'id' => 'Roomy Rune']], 2],
    'without it' => [[], 1],
]);

test('converting a guide clamps the other values of a unique mod one of which was past its range', function () {
    $plan = archivedEraPlan();
    $data = $plan->data;
    $data['sections']['act-2']['items']['slots']['body']['uniqueMods'][0]['values'] = [18, 45];
    $plan->update(['data' => $data]);

    $coldDamage = static fn (int $min, int $max): string => (string) json_encode(['UniqueIncreasedLife1' => [
        'domain' => 'Item', 'generationType' => 'Unique', 'level' => 1,
        'stats' => ["Adds ({$min}-{$max}) to (30-40) Cold damage"],
        'rolls' => [['stat' => 'cold_min', 'min' => $min, 'max' => $max], ['stat' => 'cold_max', 'min' => 30, 'max' => 40]],
    ]]);
    File::put(config()->string('poe.data.releases_root').'/archive/4.4.3.1/resources/poe2/ggpk/unique_mods.json', $coldDamage(10, 20));
    Storage::disk('game-data')->put('resources/poe2/ggpk/unique_mods.json', $coldDamage(5, 10));

    $this->get(route('planner.convert', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plan.sections.act-2.items.slots.body.uniqueMods', [['id' => 'UniqueIncreasedLife1', 'values' => [10, 45]]])
            ->where('conversion.gear.changed.1.after', '10 / 45')
        );
});

test('converting a guide keeps the enchantments the live data has, within their rolls', function () {
    $plan = archivedEraPlan();
    $data = $plan->data;
    $data['sections']['act-1']['items']['slots']['helmet']['enchants'] = [
        ['id' => 'CorruptionMana', 'values' => [24]],
        ['id' => 'CorruptionSplit', 'values' => [5]],
        ['id' => 'CorruptionGone', 'values' => [1]],
    ];
    $plan->update(['data' => $data]);

    $mod = static fn (array ...$rolls): array => ['stats' => ['Some line'], 'rolls' => array_map(static fn (array $roll): array => ['stat' => 'x', 'min' => $roll[0], 'max' => $roll[1]], $rolls)];
    $archive = config()->string('poe.data.releases_root').'/archive/4.4.3.1/resources/poe2/ggpk';
    File::put("{$archive}/corruptions.json", (string) json_encode(['CorruptionMana', 'CorruptionSplit', 'CorruptionGone']));
    File::put("{$archive}/unique_mods.json", (string) json_encode(['CorruptionMana' => $mod([20, 25]), 'CorruptionSplit' => $mod([1, 9]), 'CorruptionGone' => $mod([1, 1])]));
    $disk = Storage::disk('game-data');
    $disk->put('resources/poe2/ggpk/corruptions.json', (string) json_encode(['CorruptionMana', 'CorruptionSplit']));
    $disk->put('resources/poe2/ggpk/unique_mods.json', (string) json_encode(['CorruptionMana' => $mod([10, 15]), 'CorruptionSplit' => $mod([1, 9], [1, 9])]));

    $this->get(route('planner.convert', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('plan.sections.act-1.items.slots.helmet.enchants', [['id' => 'CorruptionMana', 'values' => [15]]])
        );
});

/**
 * The converted jewel of a tree, and the report of the conversion.
 *
 * @param  array<string, mixed>  $jewel
 * @param  Closure(string): void|null  $data  what else the two eras know, given the archive's root
 * @return array{array<string, mixed>, array<string, mixed>}
 */
function convertedTreeJewel(array $jewel, ?Closure $data = null): array
{
    $plan = archivedEraPlan();
    $content = $plan->data;
    $content['sections']['act-1']['items']['slots'] = [];
    $content['sections']['act-2']['items']['slots'] = [];
    $content['sections']['act-1']['gems']['groups'] = [];
    $content['sections']['act-1']['tree']['allocation'] = ['allocated' => [700], 'jewels' => [700 => $jewel]];
    $plan->update(['data' => PlanSchema::canonicalize($content)]);
    $data?->__invoke(config()->string('poe.data.releases_root').'/archive/4.4.3.1/resources/poe2/ggpk');

    $props = test()->get(route('planner.convert', $plan))->assertOk()->viewData('page')['props'];

    return [$props['plan']['sections']['act-1']['tree']['allocation']['jewels'][700], $props['conversion']['gear']];
}

/** Both eras know the jewel base and a unique on it, whose mod rolls lower now. */
function jewelsOfBothEras(string $archive): void
{
    $jewel = ['itemClass' => 'Jewel', 'gearCategory' => 'Jewel', 'modDomain' => 'Item', 'tags' => ['helmet', 'body_armour', 'default'], 'rarities' => ['magic', 'rare', 'unique']];
    $disk = Storage::disk('game-data');
    $live = 'resources/poe2/ggpk';

    $disk->put("{$live}/items.json", (string) json_encode([...$disk->json("{$live}/items.json"), 'Ruby' => $jewel]));
    File::put("{$archive}/items.json", (string) json_encode([...File::json("{$archive}/items.json"), 'Ruby' => $jewel]));

    $disk->put('public/tree/current/stat-descriptions.json', '[]');
    File::put(dirname($archive, 3).'/public/tree/current/stat-descriptions.json', '[]');
    Process::fake(fn (PendingProcess $process) => Process::result((string) json_encode(array_map(
        fn (array $mod): array => ["+{$mod['rolls'][0][0]} to maximum Life"],
        json_decode((string) $process->input, true),
    ))));

    // The jewel of the test's unique: the one both eras define, on the jewel base.
    $unique = ['syncedAt' => '2026-01-01T00:00:00Z', 'sourceRef' => 'test', 'uniques' => ['Thornguard' => ['unique' => 'Thornguard', 'base' => 'Ruby', 'explicits' => [['id' => 'UniqueIncreasedLife1']]]]];
    File::put(config()->string('poe.pob_uniques.storage_path').'/current.json', (string) json_encode($unique));
    File::put(dirname($archive, 3).'/pob-uniques/current.json', (string) json_encode($unique));
}

test('converting a guide keeps a tree jewel the live data no longer allows as text, and says so', function () {
    [$jewel, $report] = convertedTreeJewel([
        'name' => 'Old Jewel',
        'mods' => ['+3 to Old Stat'],
        'item' => ['rarity' => 'magic', 'base' => ['type' => 'base', 'id' => 'Old Jewel Base'], 'stats' => [['modId' => 'OldMod1', 'text' => '+3 to Old Stat', 'values' => [3]]]],
    ]);

    expect($jewel)->toMatchArray(['name' => 'Old Jewel', 'mods' => ['+3 to Old Stat']])
        ->not->toHaveKey('item')
        ->and(array_column($report['removed'], 'name'))->toBe(['Old Jewel Base'])
        ->and($report['changed'])->toHaveCount(1)
        ->and($report['changed'][0])->toMatchArray(['kind' => 'item', 'before' => 'Old Jewel', 'after' => 'Old Jewel, as text only']);
});

test('converting a guide takes off a tree jewel only the modifiers that no longer fit it', function () {
    [$jewel, $report] = convertedTreeJewel([
        'name' => 'Doom Heart',
        'mods' => ['+7 to maximum Life', '+3 to Old Stat', 'Wins every fight'],
        'item' => ['rarity' => 'rare', 'base' => ['type' => 'base', 'id' => 'Ruby'], 'stats' => [
            ['modId' => 'IncreasedLife1', 'text' => '+7 to maximum Life', 'values' => [7]],
            ['modId' => 'OldMod1', 'text' => '+3 to Old Stat', 'values' => [3]],
            ['modId' => null, 'text' => 'Wins every fight', 'values' => []],
        ]],
    ], jewelsOfBothEras(...));

    expect(array_column($jewel['item']['stats'], 'text'))->toBe(['+10 to maximum Life', 'Wins every fight'])
        ->and($jewel['mods'])->toBe(['+10 to maximum Life', 'Wins every fight'])
        ->and(array_column($report['removed'], 'name'))->toBe(['+3 to Old Stat'])
        ->and(array_column($report['changed'], 'after', 'before'))->toBe(['+7 to maximum Life' => '+10 to maximum Life']);
});

test('converting a guide keeps a unique tree jewel within its live rolls, its text with it', function () {
    [$jewel, $report] = convertedTreeJewel([
        'name' => 'Thornguard',
        'rarity' => 'UNIQUE',
        'mods' => ['+110 to maximum Life', 'A line of its own'],
        'item' => ['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => 'Thornguard'], 'uniqueMods' => [['id' => 'UniqueIncreasedLife1', 'values' => [110]]]],
    ], jewelsOfBothEras(...));

    expect($jewel['item']['uniqueMods'])->toBe([['id' => 'UniqueIncreasedLife1', 'values' => [90]]])
        ->and($jewel['mods'])->toBe(['+90 to maximum Life', 'A line of its own'])
        ->and($report['changed'])->toHaveCount(1);
});

test('a jewel in the tree of an archived guide goes by the ids of its own era', function () {
    $plan = archivedEraPlan();
    $archive = config()->string('poe.data.releases_root').'/archive/4.4.3.1/resources/poe2/ggpk';
    $ruby = ['itemClass' => 'Jewel', 'gearCategory' => 'Jewel', 'modDomain' => 'Item', 'tags' => ['default']];
    $disk = Storage::disk('game-data');
    // The live data goes by the game's ids, the archive by names.
    $disk->put('resources/poe2/ggpk/items.json', (string) json_encode([...$disk->json('resources/poe2/ggpk/items.json'), 'Metadata/Items/Jewels/JewelStr' => [...$ruby, 'name' => 'Ruby']]));
    File::put("{$archive}/items.json", (string) json_encode([...File::json("{$archive}/items.json"), 'Ruby' => $ruby]));

    $data = $plan->data;
    $data['sections']['act-1']['tree']['allocation'] = ['allocated' => [700], 'jewels' => [700 => ['name' => 'Old Jewel', 'baseType' => 'Ruby', 'item' => ['rarity' => 'magic', 'base' => ['type' => 'base', 'id' => 'Ruby']]]]];
    $plan->update(['data' => $data, 'schema_version' => 8]);

    $shown = $this->get(route('planner.show', $plan))->assertOk()->viewData('page')['props']['plan'];

    expect($shown['sections']['act-1']['tree']['allocation']['jewels'][700])->toMatchArray(['base' => 'Ruby', 'baseType' => 'Ruby'])
        ->and($shown['sections']['act-1']['tree']['allocation']['jewels'][700]['item']['base']['id'])->toBe('Ruby');
});
