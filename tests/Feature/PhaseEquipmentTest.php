<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Support\Planner\PlanSchema;
use App\Tree\PhaseEquipment;
use App\Tree\TreeAllocation;
use App\Tree\TreeIndex;
use Inertia\Testing\AssertableInertia;

/** The page draws a charm slot of the tree or of a quest reward before the lazily loaded tree arrives. */
beforeEach(function () {
    fakeGameData([
        'public/tree/current/data.json' => [
            'nodes' => [
                '10' => ['name' => 'Talisman', 'stats' => ['+1 Charm Slot']],
                '20' => ['name' => 'Pick one', 'isMultipleChoiceVariant' => true, 'variantEffects' => [
                    ['effect' => 1, 'stats' => ['+5 to Strength']],
                    ['effect' => 2, 'stats' => ['+2 Charm Slots']],
                ]],
                '50' => ['name' => 'Endless Blizzard', 'stats' => ['+1 to Level of all Cold Skills']],
                '60' => ['name' => 'Implanted Gems', 'stats' => [], 'isMultipleChoiceVariant' => true, 'variantEffects' => [
                    ['effect' => 9, 'stats' => ['+2 to Level of all Skills with a Strength requirement']],
                    ['effect' => 8, 'stats' => ['+2 to Level of all Skills with a Dexterity requirement']],
                ]],
                '70' => ['name' => 'Runic Meridians', 'stats' => [], 'statIds' => ['enable_chakras']],
                '80' => ['name' => 'Attribute', 'stats' => [], 'isGenericAttribute' => true],
                '81' => ['name' => 'Attribute', 'stats' => [], 'isGenericAttribute' => true],
                '30' => ['name' => "Giant's Blood", 'stats' => [], 'statIds' => ['keystone_giants_blood']],
            ],
            'questRewards' => [['skill' => 40, 'name' => 'Relic', 'stats' => ['+1 Charm Slot']]],
            'skillOverrides' => ['90' => ['name' => 'Damage']],
            'extraAttributeOptions' => [['effect' => 90, 'unlockNodes' => [70]]],
            'classes' => [],
        ],
    ]);
});

test('charm slots add up over the nodes, the picks and the quest rewards', function (array $allocated, array $picks, array $rewards, int $slots) {
    $allocation = new TreeAllocation(allocated: $allocated, variantChoices: $picks);

    expect(new PhaseEquipment(app(TreeIndex::class))->of($allocation, $rewards)['charmSlots'])->toBe($slots);
})->with([
    'none' => [[30], [], [], 0],
    'a node' => [[10], [], [], 1],
    'a pick without one' => [[20], [], [], 0],
    'a pick with two' => [[20], [20 => 2], [], 2],
    'a node and a reward' => [[10], [], [40], 2],
]);

test('only a tree with the passive gives the body sockets for runes', function () {
    $of = static fn (int ...$allocated): bool => new PhaseEquipment(app(TreeIndex::class))->of(new TreeAllocation(allocated: $allocated), [])['tattoos'];

    expect($of(70))->toBeTrue()->and($of(10, 30))->toBeFalse();
});

test('the guide and the editor learn what each phase lets its gear use', function () {
    $data = PlanSchema::blank();
    $data['sections']['act-1']['tree'] = ['allocation' => ['allocated' => [10, 30, 70]], 'questRewards' => [40]];
    $plan = BuildPlan::create(['slug' => 'charmPlan01', 'edit_token' => str_repeat('a', 64), 'title' => 'Charms', 'schema_version' => PlanSchema::CURRENT_VERSION, 'data' => $data]);
    $expected = ['charmSlots' => 2, 'offHandRules' => ['giantsBlood'], 'tattoos' => true];

    $this->get(route('planner.show', $plan))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('phaseEquipment.act-1', $expected));
    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->get(route('planner.edit', $plan))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('phaseEquipment.act-1', $expected));
});

test('a plan saved with the options of its attribute passives by name opens with them as picks', function () {
    $data = PlanSchema::blank();
    $data['sections']['act-1']['tree'] = [
        'allocation' => ['allocated' => [80, 81], 'attributeChoices' => [81 => 'str']],
        'attributeOptions' => [80 => 'Damage', 81 => 'Damage', 10 => 'Unheard-of'],
    ];
    $plan = BuildPlan::create(['slug' => 'optionPlan1', 'edit_token' => str_repeat('a', 64), 'title' => 'Options', 'schema_version' => PlanSchema::CURRENT_VERSION, 'data' => $data]);
    $isUpgraded = fn (AssertableInertia $page) => $page
        ->where('plan.sections.act-1.tree.allocation.variantChoices', [80 => 90])
        ->where('plan.sections.act-1.tree.attributeOptions', [10 => 'Unheard-of']);

    $this->get(route('planner.show', $plan))->assertInertia($isUpgraded);
    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])->get(route('planner.edit', $plan))->assertInertia($isUpgraded);
    $this->get(route('planner.markdown', $plan))->assertSee('Attribute passives: Strength 1, Damage 1');
});

test('the guide and every editor get the passives that add levels to skills', function () {
    $plan = BuildPlan::create(['slug' => 'levelPlan01', 'edit_token' => str_repeat('a', 64), 'title' => 'Levels', 'schema_version' => PlanSchema::CURRENT_VERSION, 'data' => PlanSchema::blank()]);
    $expected = [
        ['skill' => 50, 'name' => 'Endless Blizzard', 'stats' => ['+1 to Level of all Cold Skills'], 'options' => []],
        ['skill' => 60, 'name' => 'Implanted Gems', 'stats' => [], 'options' => [
            ['effect' => 9, 'stats' => ['+2 to Level of all Skills with a Strength requirement']],
            ['effect' => 8, 'stats' => ['+2 to Level of all Skills with a Dexterity requirement']],
        ]],
    ];
    $hasPassives = fn (AssertableInertia $page) => $page->where('skillLevelPassives', $expected);

    $this->get(route('planner.show', $plan))->assertInertia($hasPassives);
    $this->get(route('planner.create'))->assertInertia($hasPassives);
    $this->withSession([$plan->unlockSessionKey() => $plan->edit_token])
        ->get(route('planner.edit', $plan))
        ->assertInertia($hasPassives);
});
