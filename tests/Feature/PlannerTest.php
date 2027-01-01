<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\BuildPlan;
use App\Pob\IconResolver;
use App\Pob\Uniques\PobUniqueStore;
use App\Rules\LiveGameEra;
use App\Support\GameEra;
use App\Support\Planner\PlanSchema;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

/**
 * Seed the handful of catalogue entries the planner tests lean on onto the mocked
 * `game-data` disk: a two-handed weapon and an off-hand base (for the weapon-conflict
 * rule) and one gem (for inline reference resolution). Everything else is pure request
 * logic that needs no game data.
 */
beforeEach(function () {
    fakeGameData(
        files: [
            'resources/poe2/ggpk/items.json' => [
                'Crude Bow' => ['rarity' => 'normal', 'twoHanded' => true, 'itemClass' => 'Bow', 'gearCategory' => 'Bow'],
                'Iron Focus' => ['rarity' => 'normal', 'itemClass' => 'Focus', 'gearCategory' => 'Focii'],
                'Broadhead Quiver' => ['rarity' => 'normal', 'itemClass' => 'Quiver', 'gearCategory' => 'Quiver', 'inventoryType' => 'Offhand'],
                'Temple Maul' => ['rarity' => 'normal', 'twoHanded' => true, 'itemClass' => 'Two Hand Mace', 'gearCategory' => 'Mace', 'inventoryType' => 'Weapon'],
                'Bramblejack' => ['rarity' => 'unique', 'category' => 'Body Armour'],
                'Leather Vest' => ['rarity' => 'normal', 'itemClass' => 'Body Armour', 'gearCategory' => 'Body Armour', 'armour' => ['armour' => 0, 'evasion' => 15, 'energyShield' => 0, 'ward' => 0, 'block' => 0]],
                // Bramblejack's own synced base type (see seedBramblejackMods) - a
                // separate GGPK base entry, pure evasion, used to prove a unique's
                // defensive properties gate against its *base's* stats too.
                'Thornguard' => ['rarity' => 'normal', 'itemClass' => 'Body Armour', 'gearCategory' => 'Body Armour', 'armour' => ['armour' => 0, 'evasion' => 200, 'energyShield' => 0, 'ward' => 0, 'block' => 0]],
                // Bases with item-extractor's limits: what a base takes by every route.
                'Iron Hat' => ['rarity' => 'normal', 'itemClass' => 'Helmet', 'gearCategory' => 'Helmet', 'socketCap' => 3, 'width' => 2, 'height' => 2, 'rarities' => ['normal', 'magic', 'rare', 'unique']],
                'Iron Ring' => ['rarity' => 'normal', 'itemClass' => 'Ring', 'gearCategory' => 'Ring', 'socketCap' => 0, 'width' => 1, 'height' => 1, 'rarities' => ['normal', 'magic', 'rare', 'unique']],
                'Crimson Amulet' => ['rarity' => 'normal', 'itemClass' => 'Amulet', 'gearCategory' => 'Amulet', 'socketCap' => 0, 'width' => 1, 'height' => 1, 'rarities' => ['normal', 'magic', 'rare', 'unique']],
                'Rawhide Belt' => ['rarity' => 'normal', 'itemClass' => 'Belt', 'gearCategory' => 'Belt', 'socketCap' => 0, 'width' => 2, 'height' => 1, 'rarities' => ['normal', 'magic', 'rare', 'unique']],
                'Lesser Life Flask' => ['rarity' => 'normal', 'itemClass' => 'LifeFlask', 'gearCategory' => 'Life Flask', 'socketCap' => 0, 'width' => 1, 'height' => 2, 'rarities' => ['normal', 'magic', 'unique']],
            ],
            // Giant's Blood, by the stat the off hand rules read it by.
            'public/tree/current/data.json' => [
                'nodes' => ['32349' => ['name' => "Giant's Blood", 'statIds' => ['keystone_giants_blood']]],
                'skillOverrides' => [],
                'classes' => [],
            ],
            'resources/poe2/ggpk/gems.json' => [
                'SkillGemIceNova' => ['name' => 'Ice Nova', 'icon' => 'gems/ice-nova.png', 'color' => 'b', 'kind' => 'active', 'type' => 'active', 'maxLevel' => 20, 'maxQuality' => 20],
            ],
            // Two affixes the item-modifier validation tests reference, each with a tier
            // range wide enough to accept the values those tests roll.
            'resources/poe2/ggpk/mods.json' => [
                ['id' => 'IncreasedLife1', 'name' => 'Hale', 'domain' => 'Item', 'group' => 'IncreasedLife', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 5, 'max' => 25]], 'families' => ['IncreasedLife'], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]]],
                ['id' => 'FireResist1', 'name' => 'of the Kiln', 'domain' => 'Item', 'group' => 'FireResistance', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['+#% to Fire Resistance'], 'rolls' => [['stat' => 'fire_resist', 'min' => 5, 'max' => 10]], 'families' => ['FireResist'], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]]],
                // Rolls on the line's own scale whose plans may still hold the raw one:
                // a hidden fixed roll beside a fixed "reduced" one, and a "less" range.
                ['id' => 'InstantRecovery1', 'name' => 'Seething', 'domain' => 'Item', 'group' => 'InstantRecovery', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['Instant Recovery', '50% reduced Amount Recovered'], 'rolls' => [['stat' => 'instant', 'min' => 1, 'max' => 1], ['stat' => 'recovery', 'min' => 50, 'max' => 50]], 'families' => ['InstantRecovery'], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]]],
                ['id' => 'LessDuration1', 'name' => 'of Haste', 'domain' => 'Item', 'group' => 'LessDuration', 'type' => 'suffix', 'tier' => 1, 'level' => 1, 'stats' => ['(45-49)% less Duration'], 'rolls' => [['stat' => 'duration', 'min' => 45, 'max' => 49]], 'families' => ['LessDuration'], 'spawnWeights' => [['tag' => 'default', 'weight' => 1000]]],
            ],
        ],
        icons: ['gems/ice-nova.png'],
    );
});

/**
 * A valid store/update payload: the six base tabs verbatim plus whatever overrides
 * a test needs. Sections are optional - the server fills empty ones.
 */
function planPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'My Build',
        'description' => 'A cold witch that scales freeze.',
        'mode' => 'phases',
        'tabs' => PlanSchema::baseTabs(),
        'sections' => [],
    ], $overrides);
}

/** Persist a plan straight to the DB (bypassing the request) for read/edit tests. */
function makePlan(array $overrides = []): BuildPlan
{
    return BuildPlan::create(array_merge([
        'slug' => 'plan'.fake()->unique()->numerify('######'),
        'edit_token' => str_repeat('a', 64),
        'title' => 'My Build',
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => PlanSchema::blank(),
    ], $overrides));
}

test('the create page renders the empty editor with only the first phase', function () {
    $this->get(route('planner.create'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('planner/edit')
            ->where('mode', 'create')
            ->where('plan.mode', 'phases')
            ->has('plan.tabs', 1)
            ->where('plan.tabs.0.id', 'act-1')
        );
});

test('a plan may hold any subset of base phases', function () {
    $tabs = array_slice(PlanSchema::baseTabs(), 0, 3);

    $this->post(route('planner.store'), planPayload(['tabs' => $tabs]))
        ->assertValid()
        ->assertRedirect();

    expect(array_column(BuildPlan::first()->data['tabs'], 'id'))
        ->toBe(['act-1', 'act-2', 'act-3']);
});

test('a plan missing the first phase is accepted', function () {
    $tabs = array_slice(PlanSchema::baseTabs(), 1, 2);

    $this->post(route('planner.store'), planPayload(['tabs' => $tabs]))
        ->assertValid()
        ->assertRedirect();

    expect(array_column(BuildPlan::first()->data['tabs'], 'id'))
        ->toBe(['act-2', 'act-3']);
});

test('a base phase subset with a gap is accepted', function () {
    $tabs = [PlanSchema::baseTabs()[0], PlanSchema::baseTabs()[2]];

    $this->post(route('planner.store'), planPayload(['tabs' => $tabs]))
        ->assertValid()
        ->assertRedirect();

    expect(array_column(BuildPlan::first()->data['tabs'], 'id'))
        ->toBe(['act-1', 'act-3']);
});

test('base phases in a reordered sequence are accepted', function () {
    $tabs = [PlanSchema::baseTabs()[2], PlanSchema::baseTabs()[0], PlanSchema::baseTabs()[1]];

    $this->post(route('planner.store'), planPayload(['tabs' => $tabs]))
        ->assertValid()
        ->assertRedirect();

    expect(array_column(BuildPlan::first()->data['tabs'], 'id'))
        ->toBe(['act-3', 'act-1', 'act-2']);
});

test('storing a plan creates a row, unlocks the session and redirects to the editor without a token in the url', function () {
    $response = $this->post(route('planner.store'), planPayload());

    expect(BuildPlan::count())->toBe(1);

    $plan = BuildPlan::first();

    expect($plan->title)->toBe('My Build')
        ->and($plan->schema_version)->toBe(PlanSchema::CURRENT_VERSION)
        ->and(strlen((string) $plan->edit_token))->toBe(64);

    // The token is remembered in the session, never handed back in the URL.
    $response->assertRedirect(route('planner.edit', ['plan' => $plan->slug]));
    expect(session($plan->unlockSessionKey()))->toBe($plan->edit_token);
});

test('the editor is told of the first save once, not of the ones after it', function () {
    $this->post(route('planner.store'), planPayload());
    $editor = route('planner.edit', ['plan' => BuildPlan::first()->slug]);

    $this->get($editor)->assertInertia(fn (AssertableInertia $page) => $page->hasFlash('firstSave', true));
    $this->get($editor)->assertInertia(fn (AssertableInertia $page) => $page->missingFlash('firstSave'));
});

test('a stored plan keeps its entries and recomputes priorities from order', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => 'buy the wand first',
                    'entries' => [
                        ['id' => 'e-1', 'name' => 'Wand', 'note' => '', 'priority' => 9],
                        ['id' => 'e-2', 'name' => 'Boots', 'note' => 'movespeed', 'priority' => 3],
                    ],
                ],
            ],
        ],
    ]))->assertRedirect();

    $items = BuildPlan::first()->data['sections']['act-1']['items'];

    expect($items['notes'])->toBe('buy the wand first')
        ->and($items['entries'][0]['name'])->toBe('Wand')
        ->and($items['entries'][0]['priority'])->toBe(1)
        ->and($items['entries'][1]['name'])->toBe('Boots')
        ->and($items['entries'][1]['priority'])->toBe(2);
});

test('a stored plan keeps the build class and a phase tree allocation', function () {
    $this->post(route('planner.store'), planPayload([
        'build' => ['className' => 'Witch', 'ascendId' => 'Witch1'],
        'sections' => [
            'act-1' => [
                'tree' => [
                    'notes' => '',
                    'entries' => [],
                    'allocation' => [
                        'allocated' => [4, 16, 30],
                        'treeVersion' => '0_5',
                    ],
                ],
            ],
        ],
    ]))->assertRedirect();

    $plan = BuildPlan::first();

    expect($plan->data['build'])->toBe(['className' => 'Witch', 'ascendId' => 'Witch1'])
        ->and($plan->data['sections']['act-1']['tree']['allocation']['allocated'])->toBe([4, 16, 30]);
});

test('a stored plan keeps gem groups and drops empty ones', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'gems' => [
                    'notes' => '',
                    'entries' => [],
                    'groups' => [
                        ['id' => 'g1', 'gems' => [
                            ['type' => 'gem', 'id' => 'SkillGemIceNova'],
                            ['type' => 'gem', 'id' => 'SupportFaster'],
                        ]],
                        ['id' => 'g2', 'gems' => []],
                    ],
                ],
            ],
        ],
    ]))->assertRedirect();

    $groups = BuildPlan::first()->data['sections']['act-1']['gems']['groups'];

    expect($groups)->toHaveCount(1)
        ->and($groups[0]['gems'][0]['id'])->toBe('SkillGemIceNova');
});

test('a stored gem keeps its level, quality and corruption, one without them stays without', function () {
    $gems = [
        ['type' => 'gem', 'id' => 'SkillGemIceNova', 'level' => 20, 'quality' => 23, 'corrupted' => true, 'levelFromCorruption' => 1],
        ['type' => 'gem', 'id' => 'SkillGemIceNova', 'quality' => 0],
        ['type' => 'gem', 'id' => 'SkillGemIceNova'],
    ];

    $this->post(route('planner.store'), planPayload(['sections' => ['act-1' => ['gems' => ['groups' => [['id' => 'g', 'gems' => $gems]]]]]]))
        ->assertSessionHasNoErrors();

    expect(BuildPlan::sole()->data['sections']['act-1']['gems']['groups'][0]['gems'])->toBe($gems);
});

test('a gem past what it can have is refused', function (array $values, string $message) {
    $this->post(route('planner.store'), planPayload(['sections' => ['act-1' => ['gems' => ['groups' => [['id' => 'g', 'gems' => [['type' => 'gem', 'id' => 'SkillGemIceNova', ...$values]]]]]]]]))
        ->assertSessionHasErrors(['sections.act-1.gems.groups' => $message]);
})->with([
    'level' => [['level' => 21], 'Ice Nova: level 21 is over its highest, 20.'],
    'quality' => [['quality' => 23], 'Ice Nova: quality 23% is over its highest, 20%.'],
]);

test('a stored plan keeps equipment items and the viewer resolves their base refs', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        // A unique base carries no author-picked stats - its own mods
                        // come from the GGPK unique it references (see
                        // PlanItemSchema::itemErrors).
                        'body' => [
                            'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
                            'stats' => [],
                        ],
                        'helmet' => [
                            'base' => ['type' => 'base', 'id' => 'Iron Helmet'],
                            'stats' => [
                                ['modId' => 'IncreasedLife1', 'text' => '+15 to maximum Life', 'values' => [15]],
                                ['modId' => 'FireResist1', 'text' => '+8% to Fire Resistance', 'values' => [8]],
                            ],
                        ],
                        'ghost' => ['rarity' => 'rare', 'base' => null, 'stats' => []],
                    ],
                ],
            ],
        ],
    ]))->assertRedirect();

    $plan = BuildPlan::first();
    $slots = $plan->data['sections']['act-1']['items']['slots'];

    expect(array_keys($slots))->toBe(['helmet', 'body'])
        ->and($slots['body']['rarity'])->toBe('unique')
        // Rarity is derived from the stat count, not submitted (see
        // PlanItemSchema::rarityOf) - two unmatched stats is magic.
        ->and($slots['helmet']['rarity'])->toBe('magic')
        ->and($slots['helmet']['stats'])->toBe([
            ['modId' => 'IncreasedLife1', 'text' => '+15 to maximum Life', 'name' => null, 'type' => null, 'family' => null, 'tier' => null, 'rolls' => null, 'values' => [15]],
            ['modId' => 'FireResist1', 'text' => '+8% to Fire Resistance', 'name' => null, 'type' => null, 'family' => null, 'tier' => null, 'rolls' => null, 'values' => [8]],
        ]);

    $this->get(route('planner.show', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('references.unique:Bramblejack.type', 'unique')
        );
});

test('a stored item takes the mods the tags of its runes let in', function () {
    $disk = Storage::disk('game-data');
    $put = fn (string $file, callable $change) => $disk->put("resources/poe2/ggpk/{$file}", (string) json_encode($change(json_decode((string) $disk->get("resources/poe2/ggpk/{$file}"), true) ?? [])));

    $put('items.json', fn (array $items): array => [...$items, 'Soul Vest' => ['rarity' => 'normal', 'itemClass' => 'Body Armour', 'gearCategory' => 'Body Armour', 'modDomain' => 'Item', 'tags' => ['body_armour', 'default'], 'socketCap' => 3]]);
    $put('mods.json', fn (array $mods): array => [...$mods, ['id' => 'SoulLife1', 'name' => 'Soulful', 'domain' => 'Item', 'group' => 'SoulLife', 'type' => 'prefix', 'tier' => 1, 'level' => 1, 'stats' => ['+# to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 5, 'max' => 25]], 'families' => ['SoulLife'], 'spawnWeights' => [['tag' => 'soul', 'weight' => 1], ['tag' => 'default', 'weight' => 0]]]]);
    $put('runes.json', fn (): array => ["Medved's Tending" => ['levelRequirement' => null, 'effects' => [], 'bonded' => [], 'type' => 'Rune', 'slotClasses' => ['Body Armours' => ['Body Armour']], 'slotFlags' => ['Body Armours' => null], 'itemTags' => [['slot' => 'Body Armours', 'tags' => ['soul']]]]]);

    $payload = fn (array $sockets): array => planPayload(['sections' => ['act-1' => ['items' => ['notes' => '', 'entries' => [], 'slots' => [
        'body' => [
            'base' => ['type' => 'base', 'id' => 'Soul Vest'],
            'stats' => [['modId' => 'SoulLife1', 'text' => '+15 to maximum Life', 'values' => [15]]],
            'sockets' => $sockets,
        ],
    ]]]]]);

    $this->post(route('planner.store'), $payload([]))->assertSessionHasErrors();
    expect(implode(' ', session('errors')->all()))->toContain('A modifier cannot roll on this base type.');
    $this->post(route('planner.store'), $payload([['type' => 'rune', 'id' => "Medved's Tending"]]))->assertSessionHasNoErrors();
});

/**
 * Seeds Bramblejack's synced PoB definition on the fake pob-uniques store, and the mods it
 * names on the fake game data, for one test.
 *
 * @param  array<string, mixed>  $definition
 */
function seedBramblejackMods(array $definition = []): void
{
    fakePobUniquesRoot();

    Storage::disk('game-data')->put('resources/poe2/ggpk/unique_mods.json', (string) json_encode([
        'UniqueIncreasedLife1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+(80-120) to maximum Life'], 'rolls' => [['stat' => 'base_maximum_life', 'min' => 80, 'max' => 120]]],
        'UniqueIncreasedLife2' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+(40-60) to maximum Life'], 'rolls' => [['stat' => 'base_maximum_life', 'min' => 40, 'max' => 60]]],
    ]));

    app(PobUniqueStore::class)->write([
        'Bramblejack' => ['unique' => 'Bramblejack', 'base' => 'Thornguard', 'explicits' => [['id' => 'UniqueIncreasedLife1']], ...$definition],
    ], 'repo@sha');
}

test('a unique item mod value within its rolled range is accepted and stored', function () {
    seedBramblejackMods();

    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'rarity' => 'unique',
                            'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
                            'uniqueMods' => [
                                ['id' => 'UniqueIncreasedLife1', 'values' => [110]],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertValid()->assertRedirect();

    $slots = BuildPlan::first()->data['sections']['act-1']['items']['slots'];

    expect($slots['body']['uniqueMods'])->toBe([
        ['id' => 'UniqueIncreasedLife1', 'values' => [110]],
    ]);

});

test('a unique item mod is checked against the lines of its options picked', function (array $picks, bool $valid) {
    seedBramblejackMods([
        'explicits' => [
            ['id' => 'UniqueIncreasedLife2', 'when' => ['variant' => ['1']]],
            ['id' => 'UniqueIncreasedLife1', 'when' => ['variant' => ['2']]],
        ],
        'choices' => [['id' => 'variant', 'label' => 'Variant', 'options' => [['id' => '1', 'label' => 'Small'], ['id' => '2', 'label' => 'Large']]]],
    ]);

    $response = $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'rarity' => 'unique',
                            'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
                            'picks' => $picks,
                            'uniqueMods' => [['id' => 'UniqueIncreasedLife1', 'values' => [110]]],
                        ],
                    ],
                ],
            ],
        ],
    ]));

    if (! $valid) {
        $response->assertInvalid(['sections.act-1.items.slots.body']);

        return;
    }

    $response->assertValid();

    expect(BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['picks'])->toBe($picks);
})->with([
    'the option that brings the mod' => [['variant' => '2'], true],
    'an option without the mod' => [['variant' => '1'], false],
    'an option the unique does not offer' => [['variant' => '7'], false],
]);

test('a unique item keeps a mod value past its range, as real items have', function () {
    seedBramblejackMods();

    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'rarity' => 'unique',
                            'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
                            'uniqueMods' => [
                                // The synced roll caps at 120.
                                ['id' => 'UniqueIncreasedLife1', 'values' => [132]],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertValid();

    expect(BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['uniqueMods'][0]['values'])->toBe([132]);
});

test('a unique item mod value no game number reaches is rejected', function () {
    seedBramblejackMods();

    $this->post(route('planner.store'), planPayload([
        'sections' => ['act-1' => ['items' => ['notes' => '', 'entries' => [], 'slots' => ['body' => [
            'rarity' => 'unique',
            'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
            'uniqueMods' => [['id' => 'UniqueIncreasedLife1', 'values' => [1e300]]],
        ]]]]],
    ]))->assertInvalid(['sections.act-1.items.slots.body.uniqueMods.0.values.0']);
});

test('a unique item mod that is none of its mods is rejected', function () {
    seedBramblejackMods();

    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'rarity' => 'unique',
                            'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
                            'uniqueMods' => [
                                ['id' => 'UniqueMadeUpStat1', 'values' => [1]],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertInvalid(['sections.act-1.items.slots.body']);

});

test('a stored item keeps the rarity its author picked, a rarity its mods do not fit refused', function () {
    $slots = fn (array $slots) => planPayload(['sections' => ['act-1' => ['items' => ['notes' => '', 'entries' => [], 'slots' => $slots]]]]);
    $life = ['modId' => 'IncreasedLife1', 'text' => '+15 to maximum Life', 'type' => 'prefix', 'values' => [15]];
    $fire = ['modId' => 'FireResist1', 'text' => '+8% to Fire Resistance', 'type' => 'suffix', 'values' => [8]];

    // A rare of one mod (a bone desecrates a rare of any count) stays rare.
    $this->post(route('planner.store'), $slots([
        'helmet' => ['rarity' => 'rare', 'base' => ['type' => 'base', 'id' => 'Iron Hat'], 'stats' => [$life]],
    ]))->assertSessionHasNoErrors();

    expect(BuildPlan::first()->data['sections']['act-1']['items']['slots']['helmet']['rarity'])->toBe('rare');

    // A normal item with mods, and a rarity its base does not take, are refused.
    $this->post(route('planner.store'), $slots([
        'ring1' => ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => 'Iron Ring'], 'stats' => [$life, $fire]],
    ]))->assertInvalid(['sections.act-1.items.slots.ring1']);
    $this->post(route('planner.store'), $slots([
        'flask1' => ['rarity' => 'rare', 'base' => ['type' => 'base', 'id' => 'Lesser Life Flask'], 'stats' => [$life]],
    ]))->assertInvalid(['sections.act-1.items.slots.flask1']);
});

test('a non-unique item cannot carry unique-modifier values', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'rarity' => 'rare',
                            'base' => ['type' => 'base', 'id' => 'Plate Vest'],
                            'uniqueMods' => [
                                ['id' => 'UniqueIncreasedLife1', 'values' => [110]],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertInvalid(['sections.act-1.items.slots.body']);
});

test('a pure-evasion base has its Armour and Energy Shield silently clamped to 0, not rejected', function () {
    // props was free-typed with zero validation before this base defensive data
    // existed, so a stored/submitted value can already contradict it (a stale value
    // left over from a base swap, a typo, ...) - clamping instead of rejecting means
    // the save always succeeds and the plan is never left permanently unsaveable.
    $response = $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'rarity' => 'normal',
                            'base' => ['type' => 'base', 'id' => 'Leather Vest'],
                            'props' => ['quality' => 0, 'armour' => 5, 'evasion' => 15, 'energyShield' => 9, 'block' => 0],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertValid()->assertRedirect();

    $response->assertSessionDoesntHaveErrors();

    $props = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['props'];

    expect($props)->toBe(['quality' => 0, 'armour' => 0, 'evasion' => 15, 'energyShield' => 0, 'block' => 0]);
});

test('a pure-evasion base can carry its own Evasion value', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'rarity' => 'normal',
                            'base' => ['type' => 'base', 'id' => 'Leather Vest'],
                            'props' => ['quality' => 0, 'armour' => 0, 'evasion' => 15, 'energyShield' => 0, 'block' => 0],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertValid()->assertRedirect();

    $props = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['props'];

    expect($props)->toBe(['quality' => 0, 'armour' => 0, 'evasion' => 15, 'energyShield' => 0, 'block' => 0]);
});

test('a unique clamps its defensive properties via its own synced base type', function () {
    // Bramblejack syncs to base "Thornguard" - pure evasion (see the items.json fixture
    // above), same as a normal base would. A unique's own defence isn't in .dat either,
    // but the synced base name it resolves to is a real GGPK base, so the same rule
    // applies as for an ordinary pure-evasion item.
    seedBramblejackMods();

    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'rarity' => 'unique',
                            'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
                            'uniqueMods' => [
                                ['id' => 'UniqueIncreasedLife1', 'values' => [110]],
                            ],
                            'props' => ['quality' => 0, 'armour' => 40, 'evasion' => 40, 'energyShield' => 40, 'block' => 0],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertValid()->assertRedirect();

    $props = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['props'];

    expect($props)->toBe(['quality' => 0, 'armour' => 0, 'evasion' => 40, 'energyShield' => 0, 'block' => 0]);
});

test('a unique can carry a defensive value its synced base actually has', function () {
    seedBramblejackMods();

    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'rarity' => 'unique',
                            'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
                            'uniqueMods' => [
                                ['id' => 'UniqueIncreasedLife1', 'values' => [110]],
                            ],
                            'props' => ['quality' => 0, 'armour' => 0, 'evasion' => 40, 'energyShield' => 0, 'block' => 0],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertValid()->assertRedirect();

    $props = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['props'];

    expect($props)->toBe(['quality' => 0, 'armour' => 0, 'evasion' => 40, 'energyShield' => 0, 'block' => 0]);
});

test('an unsynced unique (no base type yet) leaves defensive properties untouched', function () {
    // No seedBramblejackMods() call - Bramblejack has no synced entry, so its base type
    // (and thus its defensive stats) are unknown. Same "nothing to clamp against yet"
    // rule as an unresolved normal base.
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'rarity' => 'unique',
                            'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
                            'props' => ['quality' => 0, 'armour' => 40, 'evasion' => 40, 'energyShield' => 40, 'block' => 0],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertValid()->assertRedirect();

    $props = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['props'];

    expect($props)->toBe(['quality' => 0, 'armour' => 40, 'evasion' => 40, 'energyShield' => 40, 'block' => 0]);
});

test('a stored plan keeps distinct item priorities', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'helmet' => [
                            'rarity' => 'rare',
                            'base' => ['type' => 'base', 'id' => 'Iron Helmet'],
                            'priority' => 2,
                        ],
                        'body' => [
                            'rarity' => 'rare',
                            'base' => ['type' => 'base', 'id' => 'Plate Vest'],
                            'priority' => 1,
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertRedirect();

    $slots = BuildPlan::first()->data['sections']['act-1']['items']['slots'];

    expect($slots['helmet']['priority'])->toBe(2)
        ->and($slots['body']['priority'])->toBe(1);
});

test('two items sharing a priority number are rejected', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'helmet' => [
                            'rarity' => 'rare',
                            'base' => ['type' => 'base', 'id' => 'Iron Helmet'],
                            'priority' => 1,
                        ],
                        'body' => [
                            'rarity' => 'rare',
                            'base' => ['type' => 'base', 'id' => 'Plate Vest'],
                            'priority' => 1,
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertInvalid(['sections.act-1.items.slots.body']);
});

test('an off-hand alongside a two-handed weapon is rejected in every weapon set', function (string $weapon, string $offhand) {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        $weapon => [
                            'rarity' => 'normal',
                            'base' => ['type' => 'base', 'id' => 'Crude Bow'],
                        ],
                        $offhand => [
                            'rarity' => 'normal',
                            'base' => ['type' => 'base', 'id' => 'Iron Focus'],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertInvalid(["sections.act-1.items.slots.{$offhand}"]);
})->with([
    'main set' => ['weapon1', 'weapon2'],
    'swap set' => ['weapon1swap', 'weapon2swap'],
    'third set' => ['weapon1set3', 'weapon2set3'],
]);

test('a quiver beside a bow is accepted', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => ['act-1' => ['items' => ['notes' => '', 'entries' => [], 'slots' => [
            'weapon1' => ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => 'Crude Bow']],
            'weapon2' => ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => 'Broadhead Quiver']],
        ]]]],
    ]))->assertRedirect();

    expect(BuildPlan::count())->toBe(1);
});

test("an off-hand beside a two-handed mace is accepted only with Giant's Blood", function (array $allocated, bool $accepted) {
    $response = $this->post(route('planner.store'), planPayload([
        'sections' => ['act-1' => [
            'items' => ['notes' => '', 'entries' => [], 'slots' => [
                'weapon1' => ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => 'Temple Maul']],
                'weapon2' => ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => 'Iron Focus']],
            ]],
            'tree' => ['notes' => '', 'entries' => [], 'allocation' => ['allocated' => $allocated]],
        ]],
    ]));

    $accepted
        ? $response->assertRedirect()
        : $response->assertInvalid(['sections.act-1.items.slots.weapon2' => 'An off-hand cannot be used with a two-handed weapon.']);
})->with([
    "with Giant's Blood" => [[32349], true],
    'without' => [[], false],
]);

test("a worn unique with Giant's Blood lets an off-hand beside a two-handed mace", function (array $mods, array $picks, bool $accepted) {
    fakePobUniquesRoot();
    Storage::disk('game-data')->put('resources/poe2/ggpk/unique_mods.json', (string) json_encode([
        'UniqueGiantsBlood1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ["Giant's Blood"], 'rolls' => [['stat' => 'keystone_giants_blood', 'min' => 1, 'max' => 1]]],
    ]));
    app(PobUniqueStore::class)->write(['Bramblejack' => ['unique' => 'Bramblejack', 'base' => 'Leather Vest', 'explicits' => [['id' => 'UniqueGiantsBlood1', 'when' => ['variant' => ['1']]]], 'choices' => [['id' => 'variant', 'label' => 'Variant', 'options' => [['id' => '1', 'label' => 'With'], ['id' => '2', 'label' => 'Without']]]]]], 'repo@sha');

    $response = $this->post(route('planner.store'), planPayload([
        'sections' => ['act-1' => ['items' => ['notes' => '', 'entries' => [], 'slots' => [
            'weapon1' => ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => 'Temple Maul']],
            'weapon2' => ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => 'Iron Focus']],
            'body' => ['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => 'Bramblejack'], 'uniqueMods' => $mods, 'picks' => $picks],
        ]]]],
    ]));

    $accepted
        ? $response->assertRedirect()->assertValid()
        : $response->assertInvalid(['sections.act-1.items.slots.weapon2']);
})->with([
    'with the mod' => [[['id' => 'UniqueGiantsBlood1', 'values' => [1]]], [], true],
    'as just picked in the editor, none of its values stored' => [[], [], true],
    'at an option without the mod' => [[], ['variant' => '2'], false],
]);

test('a two-handed weapon with an empty off-hand is accepted', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'weapon1' => [
                            'rarity' => 'normal',
                            'base' => ['type' => 'base', 'id' => 'Crude Bow'],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertValid();
});

test('an item priority above the slot count is rejected', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'helmet' => [
                            'rarity' => 'rare',
                            'base' => ['type' => 'base', 'id' => 'Iron Helmet'],
                            'priority' => PlanSchema::MAX_PRIORITY + 1,
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertInvalid(['sections.act-1.items.slots.helmet.priority']);
});

test('a gem entry without a kind defaults to an active skill', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'gems' => [
                    'notes' => '',
                    'entries' => [
                        ['id' => 'g-1', 'name' => 'Spark', 'note' => ''],
                    ],
                ],
            ],
        ],
    ]))->assertRedirect();

    expect(BuildPlan::first()->data['sections']['act-1']['gems']['entries'][0]['kind'])->toBe('active');
});

test('a plan can be saved with tabs switched off', function () {
    $this->post(route('planner.store'), planPayload([
        'mode' => 'single',
        'sections' => [
            'single' => [
                'tree' => [
                    'notes' => 'rush the freeze wheel',
                    'entries' => [],
                ],
            ],
        ],
    ]))->assertRedirect();

    $plan = BuildPlan::first();

    expect($plan->data['mode'])->toBe('single')
        ->and($plan->data['sections']['single']['tree']['notes'])->toBe('rush the freeze wheel');
});

test('the read viewer renders a plan by its slug', function () {
    $plan = makePlan(['slug' => 'abc123XYZ789', 'title' => 'Freeze Witch']);

    $this->get(route('planner.show', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('planner/show')
            ->where('slug', 'abc123XYZ789')
            ->where('title', 'Freeze Witch')
        );
});

test('the viewer resolves inline reference tokens into a references prop', function () {
    $data = PlanSchema::blank();
    $data['description'] = 'Open with {{gem:SkillGemIceNova|Ice Nova}}.';

    $plan = makePlan(['slug' => 'refplan01AB', 'data' => $data]);

    $this->get(route('planner.show', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('planner/show')
            ->where('references.gem:SkillGemIceNova.name', 'Ice Nova')
            ->where('references.gem:SkillGemIceNova.type', 'gem')
        );
});

test('the minute poll of an open guide resolves none of its references', function () {
    $data = PlanSchema::blank();
    $data['description'] = 'Open with {{gem:SkillGemIceNova|Ice Nova}}.';
    $plan = makePlan(['data' => $data]);
    $reads = [];
    Event::listen(function (RetrievingKey $event) use (&$reads): void {
        $reads[] = $event->key;
    });

    $response = $this->get(route('planner.show', $plan), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'planner/show',
        'X-Inertia-Partial-Data' => 'patch,dataProgress,siteRelease',
    ]);

    $response->assertOk()->assertJsonMissingPath('props.references')->assertJsonStructure(['props' => ['siteRelease']]);
    expect(array_filter($reads, static fn (string $key): bool => str_starts_with($key, 'icons.')))->toBe([]);
});

test('viewing a plan records the visit', function () {
    $plan = makePlan();

    expect($plan->last_viewed_at)->toBeNull();

    $this->get(route('planner.show', $plan))->assertOk();

    expect($plan->fresh()->last_viewed_at)->not->toBeNull();
});

test('an unknown slug 404s', function () {
    $this->get('/build-planner/nope123')->assertNotFound();
});

test('the editor shows the unlock form until the session is unlocked', function () {
    $plan = makePlan();

    // No unlock yet → the gate, not the editor. The token is never asked for in the URL.
    $this->get(route('planner.edit', ['plan' => $plan->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('planner/unlock')
            ->where('slug', $plan->slug)
        );

    // A legacy ?token= link is honoured once: it unlocks the session, then bounces to the
    // clean URL so the token never lingers in the address bar.
    $this->get(route('planner.edit', ['plan' => $plan->slug, 'token' => $plan->edit_token]))
        ->assertRedirect(route('planner.edit', ['plan' => $plan->slug]));

    // Now unlocked → the editor renders, with the token exposed only for the author to save.
    $this->get(route('planner.edit', ['plan' => $plan->slug]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('planner/edit')
            ->where('mode', 'edit')
            ->where('editToken', $plan->edit_token)
        );
});

test('a wrong token in the url is dropped and leads to the unlock form', function () {
    $plan = makePlan();
    $editUrl = route('planner.edit', ['plan' => $plan->slug]);

    $this->get(route('planner.edit', ['plan' => $plan->slug, 'token' => 'wrong']))->assertRedirect($editUrl);
    $this->get($editUrl)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('planner/unlock'));

    expect(session($plan->unlockSessionKey()))->toBeNull();
});

test('unlock verifies the token in the body and opens the editor', function () {
    $plan = makePlan();

    $this->post(route('planner.unlock', ['plan' => $plan->slug]), ['token' => $plan->edit_token])
        ->assertRedirect(route('planner.edit', ['plan' => $plan->slug]));

    expect(session($plan->unlockSessionKey()))->toBe($plan->edit_token);
});

test('unlock requires a token', function () {
    $plan = makePlan();

    $this->from(route('planner.edit', ['plan' => $plan->slug]))
        ->post(route('planner.unlock', ['plan' => $plan->slug]), [])
        ->assertSessionHasErrors('token');

    expect(session($plan->unlockSessionKey()))->toBeNull();
});

test('an unknown slug cannot be unlocked', function () {
    $this->post(route('planner.unlock', ['plan' => 'doesnotexist']), ['token' => 'x'])
        ->assertNotFound();
});

test('unlock rejects a wrong token without unlocking', function () {
    $plan = makePlan();

    $this->from(route('planner.edit', ['plan' => $plan->slug]))
        ->post(route('planner.unlock', ['plan' => $plan->slug]), ['token' => 'wrong'])
        ->assertRedirect()
        ->assertSessionHasErrors('token');

    expect(session($plan->unlockSessionKey()))->toBeNull();
});

test('unlock hard-locks after three wrong tokens', function () {
    $plan = makePlan();

    // Three misses arm the cool-off.
    foreach (range(1, 3) as $attempt) {
        $this->from(route('planner.edit', ['plan' => $plan->slug]))
            ->post(route('planner.unlock', ['plan' => $plan->slug]), ['token' => 'wrong'])
            ->assertSessionHasErrors('token');
    }

    // The fourth try is locked out even with the correct token.
    $this->from(route('planner.edit', ['plan' => $plan->slug]))
        ->post(route('planner.unlock', ['plan' => $plan->slug]), ['token' => $plan->edit_token])
        ->assertSessionHasErrors('token');

    expect(session($plan->unlockSessionKey()))->toBeNull();
});

test('an edit is saved once the session is unlocked', function () {
    $plan = makePlan();

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->put(route('planner.update', ['plan' => $plan->slug]), planPayload([
            'title' => 'Renamed Build',
        ]))->assertRedirect();

    expect($plan->fresh()->title)->toBe('Renamed Build');
});

test('an edit without an unlocked session is forbidden', function () {
    $plan = makePlan(['title' => 'Original']);

    $this->put(route('planner.update', ['plan' => $plan->slug]), planPayload([
        'title' => 'Hijacked',
    ]))->assertForbidden();

    expect($plan->fresh()->title)->toBe('Original');
});

test('an edit with a stale session token is forbidden', function () {
    $plan = makePlan(['title' => 'Original']);

    // A remembered token that no longer matches (e.g. rotated) does not authorise.
    $this->withSession([$plan->unlockSessionKey() => 'stale-token'])
        ->put(route('planner.update', ['plan' => $plan->slug]), planPayload([
            'title' => 'Hijacked',
        ]))->assertForbidden();

    expect($plan->fresh()->title)->toBe('Original');
});

test('an unlocked but invalid edit fails validation without saving', function () {
    $plan = makePlan(['title' => 'Original']);

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->from(route('planner.edit', ['plan' => $plan->slug]))
        ->put(route('planner.update', ['plan' => $plan->slug]), planPayload([
            'title' => '',
        ]))->assertInvalid(['title']);

    expect($plan->fresh()->title)->toBe('Original');
});

test('a plan without a title is rejected', function () {
    $this->post(route('planner.store'), planPayload(['title' => '']))
        ->assertInvalid(['title']);

    expect(BuildPlan::count())->toBe(0);
});

test('a plan without a build description is rejected', function () {
    $this->post(route('planner.store'), planPayload(['description' => '']))
        ->assertInvalid(['description']);

    expect(BuildPlan::count())->toBe(0);
});

test('a plan with a missing build description is rejected', function () {
    $payload = planPayload();
    unset($payload['description']);

    $this->post(route('planner.store'), $payload)
        ->assertInvalid(['description']);

    expect(BuildPlan::count())->toBe(0);
});

test('an edit that empties the build description fails validation without saving', function () {
    $plan = makePlan(['title' => 'Original']);

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->from(route('planner.edit', ['plan' => $plan->slug]))
        ->put(route('planner.update', ['plan' => $plan->slug]), planPayload([
            'description' => '',
        ]))->assertInvalid(['description']);

    expect($plan->fresh()->title)->toBe('Original');
});

test('reordering the base tabs is accepted', function () {
    $tabs = PlanSchema::baseTabs();
    [$tabs[0], $tabs[1]] = [$tabs[1], $tabs[0]];

    $this->post(route('planner.store'), planPayload(['tabs' => $tabs]))
        ->assertValid()
        ->assertRedirect();

    expect(array_column(BuildPlan::first()->data['tabs'], 'id'))
        ->toBe(array_column($tabs, 'id'));
});

test('a custom tab placed between base tabs is accepted', function () {
    $tabs = PlanSchema::baseTabs();
    array_splice($tabs, 2, 0, [['id' => 'c-x', 'label' => 'Sneaky', 'kind' => 'custom']]);

    $this->post(route('planner.store'), planPayload(['tabs' => $tabs]))
        ->assertValid()
        ->assertRedirect();

    expect(array_column(BuildPlan::first()->data['tabs'], 'id'))
        ->toBe(array_column($tabs, 'id'));
});

test('more custom tabs than the limit is rejected', function () {
    $tabs = PlanSchema::baseTabs();

    for ($index = 1; $index <= PlanSchema::MAX_CUSTOM_TABS + 1; $index++) {
        $tabs[] = ['id' => "c-{$index}", 'label' => "Extra {$index}", 'kind' => 'custom'];
    }

    $this->post(route('planner.store'), planPayload(['tabs' => $tabs]))
        ->assertInvalid(['tabs']);

    expect(BuildPlan::count())->toBe(0);
});

test('custom tabs up to the limit are accepted', function () {
    $tabs = PlanSchema::baseTabs();

    for ($index = 1; $index <= PlanSchema::MAX_CUSTOM_TABS; $index++) {
        $tabs[] = ['id' => "c-{$index}", 'label' => "Extra {$index}", 'kind' => 'custom'];
    }

    $this->post(route('planner.store'), planPayload(['tabs' => $tabs]))
        ->assertRedirect();

    expect(BuildPlan::first()->data['tabs'])->toHaveCount(count($tabs));
});

test('a custom tab appended after the base tabs is accepted', function () {
    $tabs = [...PlanSchema::baseTabs(), ['id' => 'c-map', 'label' => 'Mapping', 'kind' => 'custom']];

    $this->post(route('planner.store'), planPayload(['tabs' => $tabs]))
        ->assertRedirect();

    $plan = BuildPlan::first();

    expect($plan->data['tabs'])->toHaveCount(7)
        ->and($plan->data['tabs'][6]['id'])->toBe('c-map')
        ->and($plan->data['tabs'][6]['kind'])->toBe('custom');
});

/** A store payload carrying a single equipment item in the given act-1 slot. */
function planWithItem(string $slot, array $item): array
{
    return planPayload([
        'sections' => [
            'act-1' => [
                'items' => ['notes' => '', 'entries' => [], 'slots' => [$slot => $item]],
            ],
        ],
    ]);
}

test('an item modifier rolled outside its tier range is rejected', function () {
    // FireResist1 rolls +(6-10)% to Fire Resistance; 0 is below its range.
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'BodyStr1'],
        'stats' => [['modId' => 'FireResist1', 'text' => '+0% to Fire Resistance', 'values' => [0]]],
    ]))->assertInvalid(['sections.act-1.items.slots.body']);

    expect(BuildPlan::count())->toBe(0);
});

test('an item modifier rolled inside its tier range is accepted', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'BodyStr1'],
        'stats' => [['modId' => 'FireResist1', 'text' => '+8% to Fire Resistance', 'values' => [8]]],
    ]))->assertRedirect();

    $stats = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['stats'];

    expect($stats[0])->toBe(['modId' => 'FireResist1', 'text' => '+8% to Fire Resistance', 'name' => null, 'type' => null, 'family' => null, 'tier' => null, 'rolls' => null, 'values' => [8]]);
});

test('an item modifier stored on an older scale of its rolls is fitted on save', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'BodyStr1'],
        'stats' => [
            ['modId' => 'InstantRecovery1', 'text' => "Instant Recovery\n50% reduced Amount Recovered", 'values' => [1, -50]],
            ['modId' => 'LessDuration1', 'text' => '47% less Duration', 'values' => [-47]],
        ],
    ]))->assertRedirect();

    $stats = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['stats'];

    expect(array_column($stats, 'values'))->toBe([[1, 50], [47]]);
});

test('an item name above the max length is rejected', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Plate1'],
        'name' => str_repeat('x', PlanSchema::MAX_ITEM_NAME_LENGTH + 1),
    ]))->assertInvalid(['sections.act-1.items.slots.body.name']);

    expect(BuildPlan::count())->toBe(0);
});

test('an item name at the max length is accepted', function () {
    $name = str_repeat('x', PlanSchema::MAX_ITEM_NAME_LENGTH);

    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Plate1'],
        'name' => $name,
    ]))->assertRedirect();

    $body = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body'];

    expect($body['name'])->toBe($name);
});

test('an item can be marked corrupted', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Plate1'],
        'corrupted' => true,
    ]))->assertRedirect();

    $body = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body'];

    expect($body['corrupted'])->toBe(true);
});

test('an item level is stored, clamped to its 1..100 bounds', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Plate1'],
        'itemLevel' => 82,
    ]))->assertRedirect();

    $body = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body'];

    expect($body['itemLevel'])->toBe(82);
});

test('an out-of-range or missing item level canonicalises to a clamp or null', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Plate1'],
        'itemLevel' => 250,
    ]))->assertRedirect();

    $body = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body'];
    expect($body['itemLevel'])->toBe(PlanSchema::MAX_ITEM_LEVEL);

    BuildPlan::query()->delete();

    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Plate1'],
    ]))->assertRedirect();

    $body = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body'];
    expect($body['itemLevel'])->toBeNull();
});

test('a weapon accepts three rune sockets', function () {
    $this->post(route('planner.store'), planWithItem('weapon1', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Sword1'],
        'sockets' => [
            ['type' => 'rune', 'id' => 'RuneA'],
            ['type' => 'rune', 'id' => 'RuneB'],
            ['type' => 'rune', 'id' => 'RuneC'],
        ],
    ]))->assertRedirect();

    $sockets = BuildPlan::first()->data['sections']['act-1']['items']['slots']['weapon1']['sockets'];

    expect($sockets)->toHaveCount(3);
});

test('body armour accepts three rune sockets', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Plate1'],
        'sockets' => [
            ['type' => 'rune', 'id' => 'RuneA'],
            ['type' => 'rune', 'id' => 'RuneB'],
            ['type' => 'rune', 'id' => 'RuneC'],
        ],
    ]))->assertRedirect();

    $sockets = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['sockets'];

    expect($sockets)->toHaveCount(3);
});

test('more rune sockets than the base takes is rejected', function () {
    // A helmet takes at most three runes by every route; a fourth is over.
    $this->post(route('planner.store'), planWithItem('helmet', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Iron Hat'],
        'sockets' => [
            ['type' => 'rune', 'id' => 'RuneA'],
            ['type' => 'rune', 'id' => 'RuneB'],
            ['type' => 'rune', 'id' => 'RuneC'],
            ['type' => 'rune', 'id' => 'RuneD'],
        ],
    ]))->assertInvalid(['sections.act-1.items.slots.helmet']);

    expect(BuildPlan::count())->toBe(0);
});

test('a unique has the rune sockets of its own on a base that takes none', function (int $sockets, bool $accepted) {
    fakePobUniquesRoot();
    $disk = Storage::disk('game-data');
    $items = json_decode((string) $disk->get('resources/poe2/ggpk/items.json'), true);
    $items['Fine Belt'] = ['rarity' => 'normal', 'itemClass' => 'Belt', 'gearCategory' => 'Belt', 'inventoryType' => 'Belt', 'width' => 2, 'height' => 1, 'maxSockets' => 0, 'socketCap' => 0];
    $items['Darkness Enthroned'] = ['rarity' => 'unique', 'category' => 'Belt'];
    $disk->put('resources/poe2/ggpk/items.json', (string) json_encode($items));
    app(PobUniqueStore::class)->write(['Darkness Enthroned' => ['unique' => 'Darkness Enthroned', 'base' => 'Fine Belt', 'sockets' => 2, 'explicits' => []]], 'repo@sha');

    $response = $this->post(route('planner.store'), planWithItem('belt', [
        'rarity' => 'unique',
        'base' => ['type' => 'unique', 'id' => 'Darkness Enthroned'],
        'sockets' => array_fill(0, $sockets, ['type' => 'rune', 'id' => 'RuneA']),
    ]));

    $accepted
        ? $response->assertRedirect()->assertValid()
        : $response->assertInvalid(['sections.act-1.items.slots.belt' => 'This item holds at most 2 rune sockets.']);
})->with([
    'its own two' => [2, true],
    'one more' => [3, false],
]);

test('a unique helmet carries up to the global socket ceiling', function () {
    // Greymake and The Bringer of Rain wear four rune sockets on a helmet.
    $this->post(route('planner.store'), planWithItem('helmet', [
        'rarity' => 'unique',
        'base' => ['type' => 'unique', 'id' => 'Greymake'],
        'sockets' => [
            ['type' => 'rune', 'id' => 'RuneA'],
            ['type' => 'rune', 'id' => 'RuneB'],
            ['type' => 'rune', 'id' => 'RuneC'],
            ['type' => 'rune', 'id' => 'RuneD'],
        ],
    ]))->assertRedirect();

    expect(BuildPlan::count())->toBe(1);
});

test('rune sockets on a base that takes none are rejected', function (string $slot, string $base) {
    $this->post(route('planner.store'), planWithItem($slot, [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => $base],
        'sockets' => [['type' => 'rune', 'id' => 'RuneA']],
    ]))->assertInvalid(["sections.act-1.items.slots.{$slot}"]);

    expect(BuildPlan::count())->toBe(0);
})->with([['amulet', 'Crimson Amulet'], ['ring1', 'Iron Ring'], ['belt', 'Rawhide Belt']]);

test('a rarity the base does not take is rejected', function () {
    // Three mods make a rare, and a flask has no rare tier.
    $this->post(route('planner.store'), planWithItem('flask1', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Lesser Life Flask'],
        'stats' => [['text' => 'a'], ['text' => 'b'], ['text' => 'c']],
    ]))->assertInvalid(['sections.act-1.items.slots.flask1' => 'This item cannot be rare.']);

    expect(BuildPlan::count())->toBe(0);
});

test('a unique item with author modifiers is rejected', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'unique',
        'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
        'stats' => [['modId' => 'IncreasedLife1', 'text' => '+15 to maximum Life', 'values' => [15]]],
    ]))->assertInvalid(['sections.act-1.items.slots.body']);

    expect(BuildPlan::count())->toBe(0);
});

test('a unique item may carry defensive properties', function () {
    // A unique's defences are the only way to record them, so props are accepted.
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'unique',
        'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
        'props' => ['quality' => 20, 'armour' => 500, 'energyShield' => 80],
    ]))->assertRedirect();

    $props = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body']['props'];

    expect($props['armour'])->toBe(500)
        ->and($props['energyShield'])->toBe(80)
        ->and($props['quality'])->toBe(20);
});

test('item quality above the ceiling is rejected', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Plate1'],
        'props' => ['quality' => 101],
    ]))->assertInvalid(['sections.act-1.items.slots.body']);

    expect(BuildPlan::count())->toBe(0);
});

test('an item with three defence types saves (triple-hybrid bases exist)', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'rare',
        'base' => ['type' => 'base', 'id' => 'Plate1'],
        'props' => ['armour' => 100, 'evasion' => 100, 'energyShield' => 100],
    ]))->assertRedirect();

    expect(BuildPlan::count())->toBe(1);
});

test('a unique item may carry a corrupted flag', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'unique',
        'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
        'corrupted' => true,
    ]))->assertRedirect();

    $body = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body'];

    expect($body['corrupted'])->toBe(true);
});

test('a unique item with no author mods or requirements is accepted', function () {
    $this->post(route('planner.store'), planWithItem('body', [
        'rarity' => 'unique',
        'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
    ]))->assertRedirect();

    $body = BuildPlan::first()->data['sections']['act-1']['items']['slots']['body'];

    expect($body['base']['id'])->toBe('Bramblejack')
        ->and($body['stats'])->toBe([]);
});

/*
 * Deleting a build - double-gated by the unlocked session AND the re-typed token.
 */

test('deleting a build verifies the re-typed token and removes the plan', function () {
    $plan = makePlan();

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->delete(route('planner.destroy', ['plan' => $plan->slug]), ['token' => $plan->edit_token])
        ->assertRedirect(route('planner.create'));

    expect(BuildPlan::count())->toBe(0)
        // The unlock is gone with the plan - nothing secret lingers in the session.
        ->and(session($plan->unlockSessionKey()))->toBeNull();
});

test('deleting without an unlocked session is forbidden even with the right token', function () {
    $plan = makePlan();

    // The public slug plus a stolen token alone must not destroy anything: the delete
    // form only exists inside the unlocked editor.
    $this->delete(route('planner.destroy', ['plan' => $plan->slug]), ['token' => $plan->edit_token])
        ->assertForbidden();

    expect(BuildPlan::count())->toBe(1);
});

test('deleting with a wrong token keeps the plan and never flashes the secret', function () {
    $plan = makePlan();

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->from(route('planner.edit', ['plan' => $plan->slug]))
        ->delete(route('planner.destroy', ['plan' => $plan->slug]), ['token' => 'wrong'])
        ->assertRedirect(route('planner.edit', ['plan' => $plan->slug]))
        ->assertSessionHasErrors('token');

    expect(BuildPlan::count())->toBe(1);
});

test('a missing token never lands in the old-input session flash', function () {
    $plan = makePlan();

    // A validation failure flashes old input for the redirect back - the token field
    // is excluded, so the secret is never persisted in the session flash.
    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->from(route('planner.edit', ['plan' => $plan->slug]))
        ->delete(route('planner.destroy', ['plan' => $plan->slug]), [])
        ->assertSessionHasErrors('token')
        ->assertSessionMissing('_old_input.token');

    expect(BuildPlan::count())->toBe(1);
});

test('deleting hard-locks after three wrong tokens', function () {
    $plan = makePlan();

    foreach (range(1, 3) as $attempt) {
        $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
            ->from(route('planner.edit', ['plan' => $plan->slug]))
            ->delete(route('planner.destroy', ['plan' => $plan->slug]), ['token' => 'wrong'])
            ->assertSessionHasErrors('token');
    }

    // Even the right token bounces during the cool-off.
    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->from(route('planner.edit', ['plan' => $plan->slug]))
        ->delete(route('planner.destroy', ['plan' => $plan->slug]), ['token' => $plan->edit_token])
        ->assertSessionHasErrors('token');

    expect(BuildPlan::count())->toBe(1);
});

/*
 * Game eras - a plan stores the live patch it was last saved on, its era is derived
 * from that patch, and one from another era is read-only and never resolved against
 * the live era's catalogues.
 */

test('storing a plan stamps it with the live patch read on the server', function () {
    $livePatch = app(GameEra::class)->livePatch();

    $this->post(route('planner.store'), planPayload(['gamePatch' => $livePatch]))->assertRedirect();

    expect(BuildPlan::sole()->game_patch)->toBe($livePatch);
});

test('an edit re-stamps the plan with the live patch, never one the client sent', function () {
    $plan = makePlan(['game_patch' => sameEraPatch()]);

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->put(route('planner.update', ['plan' => $plan->slug]), planPayload(['gamePatch' => sameEraPatch()]))
        ->assertRedirect();

    expect($plan->fresh()->game_patch)->toBe(app(GameEra::class)->livePatch());
});

test('a save from an editor loaded on an older game era is rejected without saving', function () {
    $this->post(route('planner.store'), planPayload(['gamePatch' => olderEraPatch()]))
        ->assertSessionHasErrors('gamePatch');

    expect(BuildPlan::count())->toBe(0);
});

test('a plan from an older game era renders the archived viewer with its era and name, not the live one', function () {
    fakeGameDataRoot();
    config()->set('poe.eras', ['4.4' => ['era' => '0.4', 'name' => 'The Last of the Druids'], '4.5' => '0.5']);
    $plan = makePlan(['game_patch' => '4.4.3.1', 'title' => 'Old Freeze Witch']);

    $this->get(route('planner.show', $plan))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('archived-build')
            ->where('kind', 'plan')
            ->where('title', 'Old Freeze Witch')
            ->where('gameEra', '0.4')
            ->where('eraName', 'The Last of the Druids')
            ->missing('references')
        );
});

test('a plan whose patch belongs to no game era shows an error page instead', function () {
    $plan = makePlan(['game_patch' => '9.9.0.1']);

    $this->get(route('planner.show', $plan))
        ->assertStatus(500)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('archived-build')
            ->where('gameEra', null)
            ->where('gamePatch', '9.9.0.1')
        );
});

test('a plan from an older game era has no editor, even for an unlocked session', function () {
    $plan = makePlan(['game_patch' => olderEraPatch()]);

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->get(route('planner.edit', ['plan' => $plan->slug]))
        ->assertRedirect(route('planner.show', ['plan' => $plan->slug]));

    $this->post(route('planner.unlock', ['plan' => $plan->slug]), ['token' => $plan->edit_token])
        ->assertNotFound();
});

test('an editor left open across a swap to a new era cannot save, and is told to reload', function () {
    $plan = makePlan(['game_patch' => olderEraPatch(), 'title' => 'Original']);

    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->put(route('planner.update', ['plan' => $plan->slug]), planPayload(['title' => 'Renamed']))
        ->assertSessionHasErrors(['gamePatch' => LiveGameEra::MESSAGE]);

    expect($plan->fresh()->title)->toBe('Original');
});

test('a jewel socket holds a jewel only', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'base' => ['type' => 'unique', 'id' => 'Bramblejack'],
                            'jewels' => [['base' => ['type' => 'base', 'id' => 'Plate Vest'], 'stats' => []]],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertInvalid(['sections.act-1.items.slots.body']);
});

test('an item holds no more jewels than it has jewel sockets', function () {
    $this->post(route('planner.store'), planPayload([
        'sections' => [
            'act-1' => [
                'items' => [
                    'notes' => '',
                    'entries' => [],
                    'slots' => [
                        'body' => [
                            'base' => ['type' => 'base', 'id' => 'Plate Vest'],
                            'jewels' => [['base' => ['type' => 'base', 'id' => 'Ruby'], 'stats' => []]],
                        ],
                    ],
                ],
            ],
        ],
    ]))->assertInvalid(['sections.act-1.items.slots.body']);
});

test('a Bejewelled base holds its one jewel, no more', function () {
    $disk = Storage::disk('game-data');
    $items = json_decode((string) $disk->get('resources/poe2/ggpk/items.json'), true);
    $disk->put('resources/poe2/ggpk/items.json', (string) json_encode([
        ...$items,
        'Twilight Longsword' => ['rarity' => 'normal', 'itemClass' => 'Two Hand Sword', 'gearCategory' => 'Sword', 'inventoryType' => 'Weapon', 'twoHanded' => true, 'jewelSockets' => 1, 'maxSockets' => 1, 'socketCap' => 1],
        'Ruby' => ['rarity' => 'normal', 'itemClass' => 'Jewel', 'gearCategory' => 'Jewel'],
    ]));
    $jewel = ['base' => ['type' => 'base', 'id' => 'Ruby'], 'stats' => []];
    $payload = fn (array $jewels): array => planPayload(['sections' => ['act-1' => ['items' => ['notes' => '', 'entries' => [], 'slots' => [
        'weapon1' => ['base' => ['type' => 'base', 'id' => 'Twilight Longsword'], 'jewels' => $jewels],
    ]]]]]);

    $this->post(route('planner.store'), $payload([$jewel]))->assertValid();
    $this->post(route('planner.store'), $payload([$jewel, $jewel]))->assertInvalid(['sections.act-1.items.slots.weapon1']);

    $this->post(route('planner.store'), $payload([[...$jewel, 'corrupted' => true]]))->assertValid();
    expect(BuildPlan::query()->latest('id')->first()->data['sections']['act-1']['items']['slots']['weapon1']['jewels'][0]['corrupted'])->toBeTrue();
});

test('an item is on a base of its name, never on one only a unique is on', function (string $base, bool $valid) {
    $ids = ['Sceptres/FourSceptre6a', 'Sceptres/FourSceptre6b', 'Sceptres/FourSceptreUnique1'];
    Storage::disk('game-data')->put('resources/poe2/ggpk/items.json', (string) json_encode(array_map(
        static fn (string $id): array => ['name' => 'Shrine Sceptre', 'icon' => 'Sceptre.png', 'itemClass' => 'Sceptre', 'gearCategory' => 'Sceptre', 'baseVariants' => $ids, 'uniqueOnly' => str_ends_with($id, 'Unique1')],
        array_combine($ids, $ids),
    )));
    $icons = new IconResolver;

    expect($icons->isBaseType($base))->toBe($valid)
        ->and($icons->resolveReference('base', $base) !== null)->toBe($valid);
})->with([
    'one of its own' => ['Sceptres/FourSceptre6b', true],
    'a unique\'s' => ['Sceptres/FourSceptreUnique1', false],
    'none' => ['Sceptres/FourSceptre9z', false],
]);

test('a draft of an older version comes back by the ids of the game', function () {
    Storage::disk('game-data')->put('resources/poe2/ggpk/items.json', (string) json_encode([
        'Rings/A' => ['name' => 'Two-Stone Ring', 'itemClass' => 'Ring', 'gearCategory' => 'Ring', 'baseVariants' => ['Rings/A', 'Rings/B']],
        'Rings/B' => ['name' => 'Two-Stone Ring', 'itemClass' => 'Ring', 'gearCategory' => 'Ring', 'baseVariants' => ['Rings/A', 'Rings/B']],
        'The Immortan' => ['name' => 'The Road Warrior', 'rarity' => 'unique', 'category' => 'Body Armour'],
    ]));
    Storage::disk('game-data')->put('resources/poe2/ggpk/uniques.json', (string) json_encode([['id' => 'The Immortan', 'name' => 'The Road Warrior']]));
    Storage::disk('game-data')->put('resources/poe2/ggpk/runes.json', (string) json_encode(['Runes/Fire' => ['name' => 'Desert Rune', 'levelRequirement' => null, 'effects' => [], 'bonded' => []]]));
    Storage::disk('game-data')->put('resources/poe2/ggpk/gems.json', (string) json_encode(['Gems/SkillGemArc' => ['name' => 'Arc', 'kind' => 'active']]));

    $plan = $this->postJson(route('planner.drafts.upgrade'), ['schemaVersion' => 8, 'plan' => [
        'mode' => 'single',
        'description' => 'Wear {{unique:The Road Warrior|The Road Warrior}} with {{gem:SkillGemArc|Arc}}',
        'sections' => ['single' => [
            'items' => [
                'slots' => [
                    'ring1' => ['base' => ['type' => 'base', 'id' => 'Two-Stone Ring'], 'baseVariant' => 'B'],
                    'ring2' => ['base' => ['type' => 'base', 'id' => 'Two-Stone Ring'], 'baseVariant' => null],
                    'amulet' => ['base' => ['type' => 'base', 'id' => 'Gone Amulet']],
                    'body' => ['base' => ['type' => 'unique', 'id' => 'The Road Warrior'], 'sockets' => [['type' => 'rune', 'id' => 'Desert Rune'], null], 'grantedLevels' => ['SkillGemArc' => 9]],
                ],
                'bodyRunes' => [['type' => 'rune', 'id' => 'Desert Rune']],
            ],
            'gems' => ['groups' => [['id' => 'g', 'gems' => [['type' => 'gem', 'id' => 'SkillGemArc']]]]],
            'tree' => ['allocation' => ['jewels' => [7 => ['name' => 'X', 'rarity' => 'RARE', 'baseType' => 'Two-Stone Ring', 'mods' => []]]]],
        ]],
    ]])->assertOk()->json('plan');
    ['items' => $items, 'gems' => $gems, 'tree' => $tree] = $plan['sections']['single'];

    expect(array_map(static fn (array $item): string => $item['base']['id'], $items['slots']))->toEqual(['body' => 'The Immortan', 'amulet' => 'Gone Amulet', 'ring1' => 'Rings/B', 'ring2' => 'Rings/A'])
        ->and($items['slots']['ring1'])->not->toHaveKey('baseVariant')
        ->and($items['slots']['body']['sockets'])->toBe([['type' => 'rune', 'id' => 'Runes/Fire'], null])
        ->and($items['slots']['body']['grantedLevels'])->toBe(['Gems/SkillGemArc' => 9])
        ->and($items['bodyRunes'][0]['id'])->toBe('Runes/Fire')
        ->and($gems['groups'][0]['gems'][0]['id'])->toBe('Gems/SkillGemArc')
        ->and($tree['allocation']['jewels'][7]['base'])->toBe('Rings/A')
        ->and($plan['description'])->toBe('Wear {{unique:The Immortan|The Road Warrior}} with {{gem:Gems/SkillGemArc|Arc}}')
        // What already goes by ids stays as it is.
        ->and($this->postJson(route('planner.drafts.upgrade'), ['schemaVersion' => 8, 'plan' => $plan])->json('plan'))->toBe($plan);
});
