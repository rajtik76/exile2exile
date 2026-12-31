<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Support\GameEra;
use App\Support\Planner\PlanSchema;

test('the skills window shows an imported skill and changes its gems without a pointer', function () {
    // Blasphemy is a meta gem: its first socket holds a skill, Temporal Chains.
    $xml = <<<'XML'
    <PathOfBuilding2>
        <Build level="90" className="Witch" ascendClassName="None" />
        <Tree activeSpec="1">
            <Spec classId="3" nodes="" />
        </Tree>
        <Skills activeSkillSet="1">
            <SkillSet id="1">
                <Skill enabled="true">
                    <Gem gemId="Metadata/Items/Gems/SkillGemBlasphemy" nameSpec="Blasphemy" level="10" enabled="true" />
                    <Gem gemId="Metadata/Items/Gems/SkillGemTemporalChains" nameSpec="Temporal Chains" level="10" enabled="true" />
                </Skill>
                <Skill enabled="true">
                    <Gem gemId="Metadata/Items/Gems/SkillGemLeapSlam" nameSpec="Leap Slam" level="10" enabled="true" />
                    <Gem gemId="Metadata/Items/Gems/SupportGemHeavySwing" nameSpec="Heavy Swing" level="1" enabled="true" />
                </Skill>
            </SkillSet>
        </Skills>
        <Items />
    </PathOfBuilding2>
    XML;
    $code = strtr(base64_encode(gzcompress($xml)), '+/', '-_');

    visit(route('planner.create'))
        ->click('Import from Path of Building')
        ->fill('code', $code)
        ->click('Import build')
        ->assertPresent('.poe2-skillpanel button[aria-label="Blasphemy"]')
        ->assertPresent('.poe2-skillpanel button[aria-label="Temporal Chains"]')
        ->assertNotPresent('.poe2-skillpanel [data-problem]')
        ->click('[aria-label="Collapse all skills"]')
        ->assertPresent('.poe2-skillpanel button[aria-label="Expand Blasphemy"]')
        ->assertPresent('.poe2-skillpanel button[aria-label="Expand Leap Slam"]')
        ->click('[aria-label="Expand all skills"]')
        ->assertPresent('.poe2-skillpanel button[aria-label="Collapse Blasphemy"]')
        ->assertPresent('.poe2-skillpanel button[aria-label="Collapse Leap Slam"]')
        // A gem picked opens the bar that changes, moves and removes it.
        ->click('.poe2-skillpanel button[aria-label="Heavy Swing"]')
        ->assertPresent('[aria-label="Selected gem: Heavy Swing"]')
        ->click('Remove')
        ->assertNotPresent('.poe2-skillpanel button[aria-label="Heavy Swing"]')
        ->assertPresent('.poe2-skillpanel button[aria-label="Leap Slam"]')
        ->assertNoJavaScriptErrors();
});

test('a character level marks the supports an ascendancy skill has no socket for, and keeps them', function () {
    $xml = <<<'XML'
    <PathOfBuilding2>
        <Build level="90" className="Witch" ascendClassName="Blood Mage" />
        <Tree activeSpec="1">
            <Spec classId="0" ascendClassId="2" nodes="" />
        </Tree>
        <Skills activeSkillSet="1">
            <SkillSet id="1">
                <Skill enabled="true">
                    <Gem gemId="Metadata/Items/Gems/SkillGemExsanguinate" nameSpec="Exsanguinate" level="20" enabled="true" />
                    <Gem gemId="Metadata/Items/Gems/SupportGemSupercritical" nameSpec="Supercritical" level="1" enabled="true" />
                    <Gem gemId="Metadata/Items/Gems/SupportGemPhysicalMastery" nameSpec="Physical Mastery" level="1" enabled="true" />
                    <Gem gemId="Metadata/Items/Gems/SupportGemControlledDestruction" nameSpec="Controlled Destruction" level="1" enabled="true" />
                </Skill>
            </SkillSet>
        </Skills>
        <Items />
    </PathOfBuilding2>
    XML;
    $code = strtr(base64_encode(gzcompress($xml)), '+/', '-_');
    $level = 'label:has-text("Character level") input';
    $sockets = '.poe2-skillpanel [data-row="0"] .poe2-skillpanel-support';

    visit(route('planner.create'))
        ->click('Import from Path of Building')
        ->fill('code', $code)
        ->click('Import build')
        ->assertValue($level, '90')
        ->assertCount($sockets, 5)
        ->fill($level, '30')
        ->assertCount($sockets, 3)
        ->assertCount('.poe2-skillpanel [data-problem]', 1)
        ->assertPresent('.poe2-skillpanel [data-problem="no-socket"]')
        ->fill($level, '')
        ->assertCount($sockets, 5)
        ->assertNotPresent('.poe2-skillpanel [data-problem]')
        ->assertNoJavaScriptErrors();
});

test('a guide shows each phase at its own character level', function () {
    $group = static fn (string ...$ids): array => [
        'id' => $ids[0],
        'gems' => array_map(static fn (string $id): array => ['type' => 'gem', 'id' => $id], $ids),
    ];
    $gems = ['groups' => [
        $group('Metadata/Items/Gems/SkillGemExsanguinate', 'Metadata/Items/Gems/SupportGemSupercritical', 'Metadata/Items/Gems/SupportGemPhysicalMastery', 'Metadata/Items/Gems/SupportGemControlledDestruction'),
        $group('Metadata/Items/Gem/SkillGemAscendancyLifeRemnants', 'Metadata/Items/Gems/SupportGemPrecision', 'Metadata/Items/Gems/SupportGemClarity', 'Metadata/Items/Gems/SupportGemVitality'),
    ]];
    $data = PlanSchema::blank();
    $data['build'] = ['className' => 'Witch', 'ascendId' => 'Witch2'];
    $data['tabs'][] = ['id' => 'act-2', 'label' => 'Act 2', 'kind' => 'base'];
    $data['sections']['act-1']['gems'] = [...$gems, 'characterLevel' => 33];
    $data['sections']['act-2']['gems'] = [...$gems, 'characterLevel' => 36];

    BuildPlan::create([
        'slug' => 'bloodmage001',
        'edit_token' => str_repeat('a', 64),
        'title' => 'Blood Mage',
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => PlanSchema::canonicalize($data),
        'game_patch' => app(GameEra::class)->livePatchOrFail(),
    ]);

    visit(route('planner.show', ['plan' => 'bloodmage001']))
        ->assertSee('Character level 33')
        ->assertCount('.poe2-skillpanel [data-problem="no-socket"]', 2)
        ->navigate(route('planner.show', ['plan' => 'bloodmage001', 'phase' => 'act-2']))
        ->assertSee('Character level 36')
        ->assertPresent('.poe2-skillpanel button[aria-label="Exsanguinate"]')
        ->assertNotPresent('.poe2-skillpanel [data-problem]')
        ->assertNoJavaScriptErrors();
});

test('a character level marks the Kalguuran supports over its limit', function () {
    $data = PlanSchema::blank();
    $data['build'] = ['className' => 'Warrior', 'ascendId' => null];
    $data['tabs'][] = ['id' => 'act-2', 'label' => 'Act 2', 'kind' => 'base'];

    foreach (['act-1' => 16, 'act-2' => 17] as $tab => $level) {
        $data['sections'][$tab]['gems'] = ['characterLevel' => $level, 'groups' => [['id' => 'g1', 'gems' => [
            ['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemLeapSlam'],
            ['type' => 'gem', 'id' => 'Metadata/Items/Gems/SupportGemConcussiveRunes'],
            ['type' => 'gem', 'id' => 'Metadata/Items/Gems/SupportGemRunicInfusion'],
        ]]]];
    }

    BuildPlan::create([
        'slug' => 'kalguuran001',
        'edit_token' => str_repeat('a', 64),
        'title' => 'Kalguuran',
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => PlanSchema::canonicalize($data),
        'game_patch' => app(GameEra::class)->livePatchOrFail(),
    ]);

    visit(route('planner.show', ['plan' => 'kalguuran001']))
        ->assertPresent('.poe2-skillpanel [data-problem="kalguuran"]')
        ->navigate(route('planner.show', ['plan' => 'kalguuran001', 'phase' => 'act-2']))
        ->assertPresent('.poe2-skillpanel button[aria-label="Leap Slam"]')
        ->assertNotPresent('.poe2-skillpanel [data-problem]')
        ->assertNoJavaScriptErrors();
});

/** A Blood Mage whose first phase has the passives allocated, opened in the editor. */
function bloodMageEditor(array $allocated, array $section = []): string
{
    $data = PlanSchema::blank();
    $data['build'] = ['className' => 'Witch', 'ascendId' => 'Witch2'];
    $data['sections']['act-1'] = [...$data['sections']['act-1'], ...$section];
    $data['sections']['act-1']['tree']['allocation'] = ['allocated' => $allocated];

    $plan = BuildPlan::create([
        'slug' => 'bloodmage002',
        'edit_token' => str_repeat('a', 64),
        'title' => 'Blood Mage',
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => PlanSchema::canonicalize($data),
        'game_patch' => app(GameEra::class)->livePatchOrFail(),
    ]);

    return route('planner.edit', ['plan' => $plan->slug, 'token' => $plan->edit_token]);
}

test('an ascendancy adds no skill before a passive that grants it is allocated', function () {
    visit(route('planner.create'))
        ->click('Witch')
        ->click('Blood Mage')
        ->assertPresent('.poe2-skillpanel button[aria-label="Empty skill slot 1"]')
        ->assertNotPresent('.poe2-skillpanel button[aria-label="Life Remnants"]')
        ->assertNoJavaScriptErrors();
});

test('an allocated passive adds its skill, and holds it in the plan', function () {
    visit(bloodMageEditor([8415]))
        ->assertPresent('.poe2-skillpanel button[aria-label="Life Remnants"]')
        ->assertNotPresent('.poe2-skillpanel button[aria-label="Exsanguinate"]')
        // Drawn off the attribute, so no text to see.
        ->assertPresent('.poe2-skillpanel [data-origin="From Blood Mage"]')
        ->click('.poe2-skillpanel button[aria-label="Life Remnants"]')
        ->assertSee("From Blood Mage, can't be removed")
        ->assertMissing('[aria-label="Remove skill"]')
        ->assertNoJavaScriptErrors();
});

test('a skill is the ascendancy\'s while its passive is allocated, else the author\'s with its supports', function (array $allocated, bool $isHeld) {
    $url = bloodMageEditor($allocated, [
        'items' => ['slots' => ['weapon1' => ['base' => ['type' => 'base', 'id' => 'Metadata/Items/Weapons/OneHandWeapons/Wands/FourWand8']]]],
        'gems' => ['characterLevel' => 33, 'groups' => [['id' => 'g1', 'gems' => [
            ['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemExsanguinate'],
            ['type' => 'gem', 'id' => 'Metadata/Items/Gems/SupportGemSupercritical'],
        ]]]],
    ]);

    visit($url)
        ->assertCount('.poe2-skillpanel button[aria-label="Exsanguinate"]', 1)
        ->assertPresent('.poe2-skillpanel button[aria-label="Supercritical"]')
        // Of level 9, an ascendancy's skill has two sockets; the wand's keeps all five.
        ->assertCount('.poe2-skillpanel [data-row="0"] .poe2-skillpanel-support', $isHeld ? 2 : 5)
        ->click('.poe2-skillpanel button[aria-label="Exsanguinate"]')
        ->{$isHeld ? 'assertMissing' : 'assertPresent'}('[aria-label="Remove skill"]')
        ->assertNoJavaScriptErrors();
})->with([
    'the passive allocated' => [[26282], true],
    'only the wand gives it' => [[], false],
]);

test('a passive with options adds the skill of the one picked', function (array $variantChoices, string $given, string $other) {
    $data = PlanSchema::blank();
    $data['build'] = ['className' => 'Ranger', 'ascendId' => 'Ranger3'];
    $data['sections']['act-1']['tree']['allocation'] = ['allocated' => [57141], 'variantChoices' => $variantChoices];
    $plan = BuildPlan::create([
        'slug' => 'pathfinder01',
        'edit_token' => str_repeat('a', 64),
        'title' => 'Pathfinder',
        'schema_version' => PlanSchema::CURRENT_VERSION,
        'data' => PlanSchema::canonicalize($data),
        'game_patch' => app(GameEra::class)->livePatchOrFail(),
    ]);

    visit(route('planner.edit', ['plan' => $plan->slug, 'token' => $plan->edit_token]))
        ->assertPresent(".poe2-skillpanel button[aria-label=\"{$given}\"]")
        ->assertNotPresent(".poe2-skillpanel button[aria-label=\"{$other}\"]")
        ->assertNoJavaScriptErrors();
})->with([
    'none picked, so the first' => [[], 'Explosive Concoction', 'Bleeding Concoction'],
    'another picked' => [[57141 => 9710], 'Bleeding Concoction', 'Explosive Concoction'],
]);
