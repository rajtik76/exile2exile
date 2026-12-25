<?php

use App\Models\BuildPlan;
use App\Models\SharedTree;
use App\Services\TreeSnapshots;
use App\Support\Planner\PlanSchema;
use App\Tree\ClassCatalog;
use Illuminate\Support\Facades\File;

/*
 * A finished build is readable without JavaScript: as a Markdown document, linked from the
 * server-rendered page.
 */

function markdownTree(): array
{
    return [
        'nodes' => [
            '10' => ['name' => 'Iron Reflexes', 'isKeystone' => true],
            '11' => ['name' => 'Deadly Force', 'isNotable' => true],
            '12' => ['name' => 'Raw Power', 'isNotable' => true],
            '13' => ['name' => 'Attribute', 'isGenericAttribute' => true],
        ],
        'skillOverrides' => [],
        'classes' => [['name' => 'Witch', 'overridePairs' => [], 'ascendancies' => []]],
    ];
}

function markdownGameFiles(): array
{
    return [
        'resources/poe2/ggpk/items.json' => [
            'Gilded Circlet' => ['rarity' => 'normal', 'itemClass' => 'Helmet', 'gearCategory' => 'Helmet'],
            'Strider Vest' => ['rarity' => 'normal', 'itemClass' => 'Body Armour', 'gearCategory' => 'Body Armour'],
            'Thornguard' => ['rarity' => 'unique', 'category' => 'Body Armour'],
        ],
        'resources/poe2/ggpk/gems.json' => [
            'SkillGemIceNova' => ['name' => 'Ice Nova', 'icon' => 'a.png', 'color' => 'b', 'kind' => 'active'],
            'SupportGemChill' => ['name' => 'Deep Chill', 'icon' => 'b.png', 'color' => 'b', 'kind' => 'support'],
        ],
        'resources/poe2/ggpk/runes.json' => [
            'Iron Rune' => ['levelRequirement' => 1, 'effects' => ['Armour: 20% increased Armour'], 'bonded' => []],
        ],
        'resources/poe2/ggpk/unique_mods.json' => [
            'UniqueLife' => ['stats' => ['+(60-90) to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 60, 'max' => 90, 'displayMin' => 60, 'displayMax' => 90]]],
            'UniqueRegen' => ['stats' => ['Regenerate (50-100) Life per second'], 'rolls' => [['stat' => 'regen', 'min' => 3000, 'max' => 6000, 'displayMin' => 50, 'displayMax' => 100]]],
            'UniqueSpirit' => ['stats' => ['+(5-9) to Spirit'], 'rolls' => [['stat' => 'spirit', 'min' => 5, 'max' => 9, 'displayMin' => 5, 'displayMax' => 9]]],
        ],
        'public/tree/current/data.json' => markdownTree(),
        ClassCatalog::PATH => [catalogClass(0, 'Witch', ['Witch2' => 'Blood Mage'])],
    ];
}

function markdownPlan(array $overrides = []): BuildPlan
{
    $data = PlanSchema::blank();
    $data['description'] = "Freeze with {{gem:SkillGemIceNova|Old Name}}.\n\n".str_repeat('Long text. ', 40).'The end.';
    $data['build'] = ['className' => 'Witch', 'ascendId' => 'Witch2'];
    $data['tabs'] = array_slice(PlanSchema::baseTabs(), 0, 2);
    $data['sections']['act-1'] = [
        'items' => [
            'notes' => 'Look for {{rune:Gone Rune|Gone Rune}}.',
            'slots' => [
                'helmet' => ['rarity' => 'rare', 'name' => 'Doom Crown', 'base' => ['type' => 'base', 'id' => 'Gilded Circlet'], 'stats' => [['text' => '+7 to maximum Life']], 'sockets' => [['type' => 'rune', 'id' => 'Iron Rune']]],
                'body' => ['base' => ['type' => 'unique', 'id' => 'Thornguard'], 'uniqueMods' => [['id' => 'UniqueLife', 'values' => [75]], ['id' => 'UniqueRegen', 'values' => [4500]]]],
            ],
        ],
        'gems' => ['groups' => [['id' => 'g', 'gems' => [['type' => 'gem', 'id' => 'SkillGemIceNova'], ['type' => 'gem', 'id' => 'SupportGemChill']]]]],
        'tree' => ['allocation' => ['allocated' => [10, 11, 12, 13], 'attributeChoices' => [13 => 'int'], 'weaponSets' => [12 => 2]], 'notablePriority' => [12, 11]],
    ];
    $data['sections']['act-2']['tree']['notes'] = 'Respec here.';

    return BuildPlan::create([
        'slug' => 'mdPlan000001',
        'edit_token' => str_repeat('s', 64),
        'title' => 'Frozen Witch',
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => PlanSchema::canonicalize($data),
        ...$overrides,
    ]);
}

function markdownSharedTree(array $overrides = []): SharedTree
{
    return SharedTree::create([
        'slug' => 'mdTree000001',
        'edit_token' => str_repeat('s', 64),
        'build' => [
            'className' => 'Witch',
            'ascendId' => 'Witch2',
            'allocated' => [10, 11, 13],
            'attributeChoices' => [13 => 'int'],
            'jewels' => [11 => ['name' => 'Grim Eye', 'baseType' => 'Ruby', 'rarity' => 'RARE', 'mods' => ['10% increased Fire Damage']]],
        ],
        ...$overrides,
    ]);
}

/** Freeze the same game data as era 0.4, the live data then knowing none of it. */
function archiveMarkdownEra(): void
{
    $root = fakeGameDataRoot();
    config()->set('poe.eras', ['4.4' => ['era' => '0.4', 'name' => 'Old Days'], '4.5' => '0.5']);

    foreach ([...markdownGameFiles(), 'pob-uniques/current.json' => ['uniques' => []]] as $path => $contents) {
        File::ensureDirectoryExists(dirname("{$root}/archive/4.4.3.1/{$path}"));
        File::put("{$root}/archive/4.4.3.1/{$path}", (string) json_encode($contents));
    }

    fakePublishedTree("{$root}/archive/4.4.3.1/public/tree/current", '4.4.3.1', (string) json_encode(markdownTree()));
    app(TreeSnapshots::class)->capture("{$root}/archive/4.4.3.1/public/tree/current");
    fakeGameData(files: [ClassCatalog::PATH => [catalogClass(0, 'Witch')]]);
}

beforeEach(function () {
    $uniques = fakePobUniquesRoot();
    File::ensureDirectoryExists($uniques);
    File::put("{$uniques}/current.json", (string) json_encode(['uniques' => [
        'Thornguard' => ['unique' => 'Thornguard', 'base' => 'Strider Vest', 'explicits' => [['id' => 'UniqueLife'], ['id' => 'UniqueRegen'], ['id' => 'UniqueSpirit']]],
    ]]));
    fakeGameData(files: markdownGameFiles());
});

test('a build guide is served whole as markdown, under real names', function () {
    $plan = markdownPlan();

    $response = $this->get(route('planner.markdown', $plan))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
        ->assertSeeInOrder([
            '# Frozen Witch', 'Class: Witch', 'Ascendancy: Blood Mage',
            '## Description', 'Freeze with Ice Nova.', 'The end.',
            '## Act I',
            '#### Helmet: Doom Crown, Gilded Circlet (rare)', '- +7 to maximum Life', '- Sockets: Iron Rune',
            'Look for Gone Rune.',
            '- Ice Nova - supports: Deep Chill',
            'Attribute passives: Intelligence 1',
            '- Iron Reflexes', '- Deadly Force', '- Raw Power (weapon set 2 only)',
            '1. Raw Power', '2. Deadly Force',
            '## Act II', 'Respec here.',
        ], false);

    expect($response->getContent())
        ->not->toContain('{{')
        ->not->toContain('SkillGemIceNova')
        ->not->toContain($plan->edit_token)
        ->and($plan->refresh()->last_viewed_at)->not->toBeNull();
});

test('a unique shows its rolled values as the game does and the range where none is stored', function () {
    $this->get(route('planner.markdown', markdownPlan()))
        ->assertSeeInOrder([
            '#### Body armour: Thornguard, Strider Vest (unique)',
            '- +75 to maximum Life',
            // Stored per minute, shown per second.
            '- Regenerate 75 Life per second',
            '- +(5-9) to Spirit',
        ], false);
});

test('a shared tree is served as markdown', function () {
    $tree = markdownSharedTree();

    $this->get(route('shared.markdown', $tree))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
        ->assertSeeInOrder([
            '# Blood Mage passive tree', 'Class: Witch', 'Passive points allocated: 3',
            '- Iron Reflexes', '- Deadly Force', '- Grim Eye, Ruby: 10% increased Fire Damage',
        ], false)
        ->assertDontSee($tree->edit_token);
});

test('builds of an older era are named by its archived data', function () {
    archiveMarkdownEra();

    $this->get(route('planner.markdown', markdownPlan(['game_patch' => '4.4.3.1'])))
        ->assertOk()
        ->assertSeeInOrder(['0.4 Old Days', 'Ascendancy: Blood Mage', '- Ice Nova - supports: Deep Chill', '- Deadly Force'], false);

    $this->get(route('shared.markdown', markdownSharedTree(['game_patch' => '4.4.3.1'])))
        ->assertOk()
        ->assertSeeInOrder(['Ascendancy: Blood Mage', '- Iron Reflexes'], false);
});

test('a build whose era was never archived keeps what the author wrote', function () {
    fakeGameDataRoot();
    $patch = olderEraPatch();

    $this->get(route('planner.markdown', markdownPlan(['game_patch' => $patch])))
        ->assertOk()
        ->assertSee('The end.')
        ->assertSee('no longer available');

    $this->get(route('shared.markdown', markdownSharedTree(['game_patch' => $patch])))
        ->assertOk()
        ->assertSee('no longer available');
});

test('the pages link to their markdown in the head and in the body', function (Closure $make, string $page, string $markdown) {
    $build = $make();
    $url = route($markdown, $build);

    $this->get(route($page, $build))
        ->assertOk()
        ->assertSee('<link rel="alternate" type="text/markdown" href="'.$url.'"', false)
        ->assertSee('<a href="'.$url.'">', false);
})->with([
    'guide' => [fn () => markdownPlan(), 'planner.show', 'planner.markdown'],
    'tree' => [fn () => markdownSharedTree(), 'shared.show', 'shared.markdown'],
    'old guide' => [fn () => markdownPlan(['game_patch' => olderEraPatch()]), 'planner.show', 'planner.markdown'],
    'old tree' => [fn () => markdownSharedTree(['game_patch' => olderEraPatch()]), 'shared.show', 'shared.markdown'],
]);

test('an unknown slug has no markdown', function () {
    $this->get('/build-planner/nope.md')->assertNotFound();
    $this->get('/t/nope.md')->assertNotFound();
});
