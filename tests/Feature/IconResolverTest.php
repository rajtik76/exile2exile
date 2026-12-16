<?php

declare(strict_types=1);

use App\Pob\IconResolver;

// Arbitrary game data - the logic (id -> icon, presence, tag hiding, base
// matching, unique/two-hand flags) is what matters,
// not which real GGPK entries exist.
beforeEach(function () {
    fakeGameData(
        files: [
            'resources/poe2/ggpk/gems.json' => [
                'SkillGemAlpha' => ['name' => 'Alpha', 'icon' => 'Skills/Alpha.png', 'color' => 'b', 'kind' => 'active', 'description' => 'Deals damage.', 'tags' => ['Attack', 'Fire']],
                'SupportGemBeta' => ['name' => 'Beta', 'icon' => 'Support/Beta.png', 'color' => 'g', 'kind' => 'support', 'description' => 'A Curse support.', 'tags' => ['Curse', 'Support']],
            ],
            'resources/poe2/ggpk/items.json' => [
                'Gilded Circlet' => ['icon' => 'Helmets/Circlet.png', 'itemClass' => 'Helmet', 'gearCategory' => 'Helmet'],
                'Grand Staff' => ['icon' => 'Weapons/Staff.png', 'itemClass' => 'Staff', 'gearCategory' => 'Staff', 'twoHanded' => true],
                'Big Mana Flask' => ['icon' => 'Flasks/Mana.png', 'itemClass' => 'ManaFlask', 'gearCategory' => 'Mana Flask'],
                'Warding Charm' => ['icon' => 'Charms/Ward.png', 'itemClass' => 'UtilityFlask', 'gearCategory' => 'Charm'],
                'Thornguard' => ['icon' => 'Uniques/Thornguard.png', 'rarity' => 'unique', 'category' => 'Body Armour'],
                'Strider Vest' => ['icon' => 'Armours/Vest.png', 'itemClass' => 'Body Armour', 'gearCategory' => 'Body Armour', 'armour' => ['armour' => 0, 'evasion' => 366, 'energyShield' => 0, 'ward' => 0, 'block' => 0]],
            ],
        ],
        icons: [
            'Skills/Alpha.png', 'Support/Beta.png', 'Helmets/Circlet.png',
            'Weapons/Staff.png', 'Flasks/Mana.png', 'Charms/Ward.png', 'Uniques/Thornguard.png',
        ],
    );
});

it('resolves a gem id to its icon web path and colour', function () {
    $resolver = new IconResolver;

    expect($resolver->gemIcon('SkillGemAlpha'))->toBe('/icons/poe2/Skills/Alpha.png')
        ->and($resolver->gemColor('SkillGemAlpha'))->toBe('b');
});

it('returns null for an unknown gem', function () {
    $resolver = new IconResolver;

    expect($resolver->gemIcon('SkillGemUnknown'))->toBeNull()
        ->and($resolver->gemColor('SkillGemUnknown'))->toBeNull()
        ->and($resolver->gemIcon(null))->toBeNull();
});

it('exposes a support gem category, tags and description', function () {
    $resolver = new IconResolver;

    expect($resolver->gemCategory('SupportGemBeta'))->toBe('Support Gem')
        ->and($resolver->gemTags('SupportGemBeta'))->toContain('Curse')
        ->and($resolver->gemDescription('SupportGemBeta'))->toBe('A Curse support.');
});

it('hides the redundant Support tag from a support gem', function () {
    $resolver = new IconResolver;

    expect($resolver->gemTags('SupportGemBeta'))->not->toContain('Support')
        ->and($resolver->gemTags('SkillGemAlpha'))->toContain('Attack');
});

it('labels a non-support gem as a skill gem', function () {
    expect((new IconResolver)->gemCategory('SkillGemAlpha'))->toBe('Skill Gem');
});

it('returns empty gem metadata for an unknown gem', function () {
    $resolver = new IconResolver;

    expect($resolver->gemCategory('SkillGemUnknown'))->toBeNull()
        ->and($resolver->gemDescription('SkillGemUnknown'))->toBeNull()
        ->and($resolver->gemTags('SkillGemUnknown'))->toBe([]);
});

it('resolves an equipment base to its icon web path', function () {
    expect((new IconResolver)->itemIcon('Gilded Circlet'))->toBe('/icons/poe2/Helmets/Circlet.png');
});

it('extracts the longest base type embedded in a magic item name', function () {
    $resolver = new IconResolver;

    expect($resolver->matchBaseType('Sturdy Big Mana Flask of Warding'))->toBe('Big Mana Flask')
        ->and($resolver->matchBaseType('Tidebound Warding Charm of Plenty'))->toBe('Warding Charm')
        ->and($resolver->matchBaseType(null))->toBeNull();
});

it('flags unique items apart from normal bases', function () {
    $resolver = new IconResolver;

    expect($resolver->isUnique('Thornguard'))->toBeTrue()
        ->and($resolver->isUnique('Gilded Circlet'))->toBeFalse()
        ->and($resolver->isUnique('Not An Item'))->toBeNull()
        ->and($resolver->isUnique(null))->toBeNull();
});

it('never matches a unique name as a magic base type', function () {
    expect((new IconResolver)->matchBaseType('Thornguard'))->not->toBe('Thornguard');
});

it('flags two-handed weapon bases', function () {
    $resolver = new IconResolver;

    expect($resolver->isTwoHanded('Grand Staff'))->toBeTrue()
        ->and($resolver->isTwoHanded('Gilded Circlet'))->toBeFalse()
        ->and($resolver->isTwoHanded(null))->toBeFalse();
});

it('returns null for an unknown base type', function () {
    expect((new IconResolver)->itemIcon('Not A Base'))->toBeNull()
        ->and((new IconResolver)->itemIcon(null))->toBeNull();
});

it("exposes a base's own defensive stats, zeroed per defence type it doesn't have", function () {
    $resolver = new IconResolver;

    expect($resolver->itemArmour('Strider Vest'))->toBe([
        'armour' => 0,
        'evasion' => 366,
        'energyShield' => 0,
        'ward' => 0,
        'block' => 0,
    ]);
});

it('returns null defensive stats for a base with no defensive row, or an unknown/empty name', function () {
    $resolver = new IconResolver;

    expect($resolver->itemArmour('Grand Staff'))->toBeNull()
        ->and($resolver->itemArmour('Not A Base'))->toBeNull()
        ->and($resolver->itemArmour(null))->toBeNull();
});
