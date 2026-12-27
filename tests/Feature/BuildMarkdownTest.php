<?php

use App\Models\BuildPlan;
use App\Models\SharedTree;
use App\Services\TreeSnapshots;
use App\Support\Planner\PlanSchema;
use App\Tree\ClassCatalog;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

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
            '14' => ['name' => 'Sanguimancy', 'isNotable' => true, 'ascendancyId' => 'Witch2', 'isFreeAllocate' => true],
            '15' => ['name' => 'Physical Damage', 'ascendancyId' => 'Witch2'],
            '16' => ['name' => 'Witch Start', 'ascendancyId' => 'Witch2', 'isAscendancyStart' => true],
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
            'SkillGemIceNova' => ['name' => 'Ice Nova', 'icon' => 'a.png', 'color' => 'b', 'kind' => 'active', 'type' => 'active'],
            'SkillGemEcho' => ['name' => 'Echo Totem', 'icon' => 'c.png', 'color' => 'b', 'kind' => 'meta', 'type' => 'meta'],
            'SupportGemChill' => ['name' => 'Deep Chill', 'icon' => 'b.png', 'color' => 'b', 'kind' => 'support', 'type' => 'support'],
        ],
        'resources/poe2/ggpk/runes.json' => [
            'Iron Rune' => ['levelRequirement' => 1, 'effects' => ['Armour: 20% increased Armour'], 'bonded' => []],
        ],
        'resources/poe2/ggpk/unique_mods.json' => [
            'UniqueLife' => ['stats' => ['+(60-90) to maximum Life'], 'rolls' => [['stat' => 'life', 'min' => 60, 'max' => 90, 'displayMin' => 60, 'displayMax' => 90]]],
            'UniqueRegen' => ['stats' => ['Regenerate (50-100) Life per second'], 'rolls' => [['stat' => 'regen', 'min' => 3000, 'max' => 6000, 'displayMin' => 50, 'displayMax' => 100]]],
            'UniqueSpeed' => ['stats' => ['(-10-10)% increased Speed'], 'rolls' => [['stat' => 'speed', 'min' => -10, 'max' => 10], ['stat' => 'hidden_stat', 'min' => 1, 'max' => 1]]],
            'UniqueSpirit' => ['stats' => ['+(5-9) to Spirit'], 'rolls' => [['stat' => 'spirit', 'min' => 5, 'max' => 9, 'displayMin' => 5, 'displayMax' => 9]]],
        ],
        'public/tree/current/stat-descriptions.json' => [],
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
                'helmet' => ['rarity' => 'rare', 'name' => 'Doom Crown', 'base' => ['type' => 'base', 'id' => 'Gilded Circlet'], 'stats' => [['text' => '+7 to maximum Life', 'fractured' => true, 'crafted' => false]], 'sockets' => [['type' => 'rune', 'id' => 'Iron Rune']]],
                'body' => ['base' => ['type' => 'unique', 'id' => 'Thornguard'], 'uniqueMods' => [['id' => 'UniqueLife', 'values' => [75]], ['id' => 'UniqueRegen', 'values' => [4510]], ['id' => 'UniqueSpeed', 'values' => [-6, 1]]]],
            ],
        ],
        'gems' => ['groups' => [['id' => 'g', 'gems' => [['type' => 'gem', 'id' => 'SkillGemIceNova', 'level' => 20, 'quality' => 23, 'corrupted' => true, 'levelFromCorruption' => 1], ['type' => 'gem', 'id' => 'SupportGemChill']]], ['id' => 'm', 'gems' => [['type' => 'gem', 'id' => 'SkillGemEcho'], ['type' => 'gem', 'id' => 'SkillGemIceNova'], ['type' => 'gem', 'id' => 'SupportGemChill']]]]],
        'tree' => ['notes' => 'Rush {{notable:Deadly Force|Deadly Force}}.', 'allocation' => ['allocated' => [10, 11, 12, 13, 14, 15, 16], 'attributeChoices' => [13 => 'int'], 'weaponSets' => [12 => 2]], 'notablePriority' => [12]],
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
            'jewels' => [11 => ['name' => 'Grim Eye', 'baseType' => 'Ruby', 'rarity' => 'RARE', 'mods' => ['10% increased Fire Damage']], 12 => ['name' => 'Left Behind', 'baseType' => 'Ruby', 'rarity' => 'RARE', 'mods' => []]],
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
        'Thornguard' => ['unique' => 'Thornguard', 'base' => 'Strider Vest', 'explicits' => [['id' => 'UniqueLife'], ['id' => 'UniqueRegen'], ['id' => 'UniqueSpeed'], ['id' => 'UniqueSpirit']]],
    ]]));
    fakeGameData(files: markdownGameFiles());
    Process::fake(['*' => Process::result((string) json_encode([
        ['+75 to maximum Life'], ['Regenerate 75.1 Life per second'], ['6% reduced Speed'],
    ]))]);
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
            '#### Helmet: Doom Crown, Gilded Circlet (rare)', '- +7 to maximum Life (fractured)', '- Sockets: Iron Rune',
            'Look for Gone Rune.',
            '- Ice Nova (level 21 with +1 from corruption, 23% quality, corrupted) - supports: Deep Chill',
            '- Echo Totem - socketed skills: Ice Nova - supports: Deep Chill',
            '- Passive points allocated: 4', '- Ascendancy points allocated: 1',
            'Attribute passives: Intelligence 1',
            "Ascendancy passives:\n\n- Sanguimancy (notable, free)\n- Physical Damage\n\nKeystones:",
            '- Iron Reflexes', '- Deadly Force', "- Raw Power (weapon set 2 only)\n\nOrder",
            // The author's order first, what they gave no place after it.
            '1. Raw Power', '2. Iron Reflexes', '3. Deadly Force', '4. Sanguimancy (ascendancy)',
            'Rush Deadly Force.',
            '## Act II', 'Respec here.',
        ], false);

    expect($response->getContent())
        ->not->toContain('{{')
        ->not->toContain('SkillGemIceNova')
        ->not->toContain($plan->edit_token)
        ->and($plan->refresh()->last_viewed_at)->not->toBeNull();
});

test('a unique shows its rolled values as the toolkit words them and the range where none is stored', function () {
    Cache::flush();
    $plan = markdownPlan();

    foreach (range(1, 2) as $visit) {
        $this->get(route('planner.markdown', $plan))
            ->assertSeeInOrder([
                '#### Body armour: Thornguard, Strider Vest (unique)',
                '- +75 to maximum Life',
                '- Regenerate 75.1 Life per second',
                '- 6% reduced Speed',
                '- +(5-9) to Spirit',
            ], false);
    }

    // Asked once for the whole plan, its answer kept for a while.
    $asked = fn (PendingProcess $process): bool => $process->input === json_encode([
        ['stats' => ['life'], 'rolls' => [[75, 75]]],
        ['stats' => ['regen'], 'rolls' => [[4510, 4510]]],
        ['stats' => ['speed', 'hidden_stat'], 'rolls' => [[-6, -6], [1, 1]]],
    ]);
    Process::assertRanTimes($asked, 1);

    $this->travel(8)->days();
    $this->get(route('planner.markdown', $plan))->assertOk();
    Process::assertRanTimes($asked, 2);
});

test('a unique shows its ranges when the renderer fails', function (Closure $result) {
    Cache::flush();
    Process::fake(['*' => $result()]);

    $this->get(route('planner.markdown', markdownPlan()))
        ->assertOk()
        ->assertSeeInOrder(['- +(60-90) to maximum Life', '- Regenerate (50-100) Life per second', '- (-10-10)% increased Speed'], false);
})->with([
    'an error' => [fn () => Process::result(errorOutput: 'node: not found', exitCode: 127)],
    'a malformed answer' => [fn () => Process::result('[]')],
]);

test('a shared tree is served as markdown', function () {
    $tree = markdownSharedTree();

    $this->get(route('shared.markdown', $tree))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
        ->assertSeeInOrder([
            '# Blood Mage passive tree', 'Class: Witch', 'Passive points allocated: 3',
            '- Iron Reflexes', '- Deadly Force', '- Grim Eye, Ruby: 10% increased Fire Damage',
        ], false)
        // Its socket is not allocated, so the jewel does nothing.
        ->assertDontSee('Left Behind')
        ->assertDontSee('Order to take them in')
        ->assertDontSee($tree->edit_token);
});

test('builds of an older era are named by its archived data', function () {
    archiveMarkdownEra();

    $this->get(route('planner.markdown', markdownPlan(['game_patch' => '4.4.3.1'])))
        ->assertOk()
        ->assertSeeInOrder(['0.4 Old Days', 'Ascendancy: Blood Mage', '- Ice Nova (level 21 with +1 from corruption, 23% quality, corrupted) - supports: Deep Chill', '- Deadly Force'], false);

    $this->get(route('shared.markdown', markdownSharedTree(['game_patch' => '4.4.3.1'])))
        ->assertOk()
        ->assertSeeInOrder(['Ascendancy: Blood Mage', '- Iron Reflexes'], false);
});

test('a shared tree of an era with only its passive tree kept is named by it', function () {
    archiveMarkdownEra();
    File::deleteDirectory(config()->string('poe.data.releases_root').'/archive');

    $this->get(route('shared.markdown', markdownSharedTree(['game_patch' => '4.4.3.1'])))
        ->assertOk()
        ->assertSeeInOrder(['Ascendancy: Blood Mage', '- Iron Reflexes'], false);
});

test('a unique names the option picked and rolls in the range that option gives', function () {
    Cache::flush();
    File::put(config()->string('poe.pob_uniques.storage_path').'/current.json', (string) json_encode(['uniques' => [
        'Thornguard' => [
            'unique' => 'Thornguard',
            'base' => 'Strider Vest',
            'choices' => [['id' => 'variant', 'label' => 'Variant', 'options' => [['id' => '1', 'label' => 'Lesser'], ['id' => '2', 'label' => 'Greater']]]],
            'explicits' => [
                ['id' => 'UniqueLife', 'rolls' => [[60, 65]], 'when' => ['variant' => ['1']]],
                ['id' => 'UniqueLife', 'rolls' => [[80, 90]], 'when' => ['variant' => ['2']]],
            ],
        ],
    ]]));
    Process::fake(['*' => Process::result((string) json_encode([['+(80-90) to maximum Life']]))]);

    $plan = markdownPlan();
    $data = $plan->data;
    $data['sections']['act-1']['items']['slots']['body'] = ['base' => ['type' => 'unique', 'id' => 'Thornguard'], 'picks' => ['variant' => '2']];
    $plan->update(['data' => $data]);

    $this->get(route('planner.markdown', $plan))
        ->assertSeeInOrder(['(unique)', '- Variant: Greater', '- +(80-90) to maximum Life'], false);

    Process::assertRan(fn (PendingProcess $process): bool => $process->input === json_encode([['stats' => ['life'], 'rolls' => [[80, 90]]]]));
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

test('the hidden heading is left to the pages that show none of their own', function (Closure $make, string $page, bool $hasHiddenHeading) {
    $content = (string) $this->get(route($page, $make()))->assertOk()->getContent();

    expect(str_contains($content, '<h1>'))->toBe($hasHiddenHeading);
})->with([
    'guide' => [fn () => markdownPlan(), 'planner.show', false],
    'tree' => [fn () => markdownSharedTree(), 'shared.show', true],
    'old tree without its data' => [fn () => markdownSharedTree(['game_patch' => olderEraPatch()]), 'shared.show', false],
]);

test('a page answers in markdown a client that asks for it before html', function (Closure $make, string $page, string $heading, string $accept, bool $isMarkdown) {
    $response = $this->get(route($page, $make()), ['Accept' => $accept])->assertOk();

    expect(str_starts_with((string) $response->headers->get('Content-Type'), 'text/markdown'))->toBe($isMarkdown)
        ->and(str_starts_with((string) $response->getContent(), $heading))->toBe($isMarkdown)
        ->and($response->baseResponse->getVary())->toContain('Accept');
})->with([
    'guide' => [fn () => markdownPlan(), 'planner.show', '# Frozen Witch'],
    'tree' => [fn () => markdownSharedTree(), 'shared.show', '# Blood Mage passive tree'],
])->with([
    'markdown only' => ['text/markdown', true],
    'markdown first' => ['text/markdown, text/html, */*', true],
    'html preferred' => ['text/html, text/markdown;q=0.5', false],
    'a browser' => ['text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', false],
    'anything' => ['*/*', false],
]);

test('an unknown slug has no markdown', function () {
    $this->get('/build-planner/nope.md')->assertNotFound();
    $this->get('/t/nope.md')->assertNotFound();
});
