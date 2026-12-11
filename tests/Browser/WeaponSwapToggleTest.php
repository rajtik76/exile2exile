<?php

declare(strict_types=1);

test('the Swap toggle shows the swap weapon set in the same doll cells', function () {
    // Nebuloch is the main weapon and Amor Mandragora (a two-handed talisman) the swap
    // weapon, with no swap off-hand - so the swap off-hand cell shows the talisman's
    // ghost instead of an empty, labelled slot. No passives, so no tree change can
    // make the import itself fail.
    $xml = <<<'XML'
    <PathOfBuilding2>
        <Build level="100" className="Warrior" ascendClassName="Titan" />
        <Tree activeSpec="1">
            <Spec classId="1" nodes="" />
        </Tree>
        <Skills />
        <Items activeItemSet="1">
            <Item id="1">Rarity: UNIQUE
    Nebuloch
    Execratus Hammer
    Adds 36 to 58 Physical Damage
    +36% to Critical Damage Bonus
    Adds 39 to 47 Chaos damage
    Attacks consume an Endurance Charge to Critically Hit
    Take 98 Chaos damage per second per Endurance Charge</Item>
            <Item id="2">Rarity: UNIQUE
    Amor Mandragora
    Changeling Talisman
    Adds 19 to 24 Physical Damage
    +8 to Intelligence
    12% increased Skill Effect Duration
    Enemies in your Presence are Hindered
    Gain 1 Druidic Prowess for every 20 total Rage spent</Item>
            <ItemSet id="1">
                <Slot name="Weapon 1" itemId="1" />
                <Slot name="Weapon 1 Swap" itemId="2" />
            </ItemSet>
        </Items>
    </PathOfBuilding2>
    XML;
    $code = strtr(base64_encode(gzcompress($xml)), '+/', '-_');

    $page = visit(route('planner.create'));

    $page->click('Import from Path of Building')
        ->fill('code', $code)
        ->click('Import build')
        ->assertNoJavaScriptErrors()
        // The doll shows the primary set by default.
        ->assertPresent('img[alt="Nebuloch"]')
        ->assertNotPresent('img[alt="Amor Mandragora"]')
        ->click('II')
        // Switching to the swap set shows its weapon in the same cell; the
        // two-hander blocks the off-hand, so its empty-slot label never shows.
        ->assertPresent('img[alt="Amor Mandragora"]')
        ->assertNotPresent('img[alt="Nebuloch"]')
        ->assertDontSee('Off-hand (Swap)')
        ->click('I')
        // Switching back restores the primary set.
        ->assertPresent('img[alt="Nebuloch"]')
        ->assertNotPresent('img[alt="Amor Mandragora"]')
        ->assertNoJavaScriptErrors();
});
