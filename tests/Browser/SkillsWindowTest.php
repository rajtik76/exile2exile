<?php

declare(strict_types=1);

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
