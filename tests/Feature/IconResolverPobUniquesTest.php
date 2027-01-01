<?php

declare(strict_types=1);

use App\Pob\IconResolver;
use App\Pob\Uniques\PobUniqueStore;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;

/**
 * IconResolver::uniqueReference() joins a unique's GGPK identity (icon, category,
 * flavour) with its definition synced separately from Path of Building - the one
 * documented exception to the GGPK-only rule, since which unique has which mods is not in
 * GGG's own data files. These tests drive that join in isolation from the sync command.
 */
beforeEach(function () {
    fakeGameData(
        files: [
            'resources/poe2/ggpk/items.json' => [
                'Constricting Command' => ['icon' => 'Uniques/ConstrictingCommand.png', 'rarity' => 'unique', 'category' => 'Helmet'],
                'The Anvil' => ['icon' => 'Uniques/TheAnvil.png', 'rarity' => 'unique', 'category' => 'Amulet'],
                // Constricting Command's own base, a real GGPK base entry, so its defensive
                // stats resolve through it despite .dat carrying no unique-to-base link.
                'Viper Cap' => ['icon' => 'Bases/ViperCap.png', 'itemClass' => 'Helmet', 'classLabel' => 'Helmet', 'gearCategory' => 'Helmet', 'inventoryType' => 'Helm', 'width' => 2, 'height' => 2, 'maxSockets' => 1, 'armour' => ['armour' => 0, 'evasion' => 179, 'energyShield' => 0, 'ward' => 0, 'block' => 0], 'implicits' => ['LightRadiusImplicitHelmet1']],
            ],
            'resources/poe2/ggpk/implicit_mods.json' => [
                'LightRadiusImplicitHelmet1' => ['name' => null, 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+1 to Light Radius'], 'rolls' => [['stat' => 'light_radius', 'min' => 1, 'max' => 1]]],
            ],
            'resources/poe2/ggpk/unique_mods.json' => [
                'UniqueIncreasedLife1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+(80-120) to maximum Life'], 'rolls' => [['stat' => 'base_maximum_life', 'min' => 80, 'max' => 120]]],
                'UniqueAllAttributes1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+(10-15) to all Attributes'], 'rolls' => [['stat' => 'additional_all_attributes', 'min' => 10, 'max' => 15]]],
                'UniqueGrantsHeraldOfAsh1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [], 'rolls' => [], 'grantedSkills' => [['gem' => 'SkillGemHeraldOfAsh', 'name' => 'Herald of Ash', 'icon' => 'Skills/HeraldOfAsh.dds', 'maxLevel' => 20]]],
                // Its gem named apart from the skill its line names.
                'UniqueGrantsRequiem1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => [], 'rolls' => [], 'grantedSkills' => [['gem' => 'SkillGemRequiem', 'name' => 'Requiem', 'skillName' => 'Compose Requiem', 'icon' => null, 'maxLevel' => 20]]],
            ],
            'resources/poe2/ggpk/gems.json' => [
                'SkillGemManaDrain' => ['name' => 'Mana Drain', 'skillName' => 'Mana Drain', 'icon' => 'Skills/ManaDrain.png', 'maxLevel' => 20],
                // A skill a player cuts and a unique's mod grants apart, as two gems.
                'SkillGemSpark' => ['name' => 'Spark', 'skillName' => 'Spark', 'icon' => null, 'maxLevel' => 20, 'origins' => ['uncut']],
                'SkillGemUniqueSpark' => ['name' => 'Spark', 'skillName' => 'Spark', 'icon' => null, 'maxLevel' => 20, 'origins' => ['itemMod']],
                // Two gems of one skill both a mod grants: nothing tells them apart.
                'SkillGemStormCasterCold' => ['name' => 'Storm Caster', 'skillName' => 'Storm Caster', 'icon' => null, 'maxLevel' => 20, 'origins' => ['itemMod']],
                'SkillGemStormCasterLightning' => ['name' => 'Storm Caster', 'skillName' => 'Storm Caster', 'icon' => null, 'maxLevel' => 20, 'origins' => ['itemMod']],
            ],
        ],
        icons: ['Uniques/ConstrictingCommand.png', 'Uniques/TheAnvil.png'],
    );

    fakePobUniquesRoot();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function constrictingCommand(array $overrides = []): array
{
    return [
        'unique' => 'Constricting Command',
        'base' => 'Viper Cap',
        'baseImplicits' => true,
        'explicits' => [['id' => 'UniqueIncreasedLife1'], ['id' => 'UniqueAllAttributes1']],
        ...$overrides,
    ];
}

test('a unique reference carries its definition, its mods and their lines', function () {
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand()], 'repo@sha');

    $reference = app(IconResolver::class)->resolveReference('unique', 'Constricting Command');

    expect($reference['definition'])->toBe([
        'unique' => 'Constricting Command',
        'base' => 'Viper Cap',
        'explicits' => [['id' => 'UniqueIncreasedLife1'], ['id' => 'UniqueAllAttributes1']],
        // Its base's implicits are its own, as Path of Building gives them.
        'implicits' => [['id' => 'LightRadiusImplicitHelmet1']],
    ])
        ->and(array_keys($reference['uniqueMods']))->toBe(['LightRadiusImplicitHelmet1', 'UniqueIncreasedLife1', 'UniqueAllAttributes1'])
        ->and($reference['tooltip'])->toBe("+(80-120) to maximum Life\n+(10-15) to all Attributes")
        ->and($reference['implicits'])->toBe(['+1 to Light Radius'])
        // The rest of the reference still resolves straight from GGPK, untouched by the join.
        ->and($reference['icon'])->toBe('/icons/poe2/Uniques/ConstrictingCommand.png')
        ->and($reference['category'])->toBe('Unique Helmet')
        ->and($reference['baseType'])->toBe('Viper Cap')
        ->and($reference['armour'])->toBe(['armour' => 0, 'evasion' => 179, 'energyShield' => 0, 'ward' => 0, 'block' => 0])
        ->and(array_keys($reference['implicitMods']))->toBe(['LightRadiusImplicitHelmet1']);
});

test("a unique's defensive stats are null without a definition", function () {
    $reference = app(IconResolver::class)->resolveReference('unique', 'Constricting Command');

    expect($reference['baseType'])->toBeNull()
        ->and($reference['armour'])->toBeNull()
        ->and($reference['definition'])->toBeNull()
        ->and($reference['tooltip'])->toBeNull()
        ->and($reference['icon'])->not->toBeNull();
});

test('a unique Path of Building has no base for takes the slot and size of a base of its kind', function () {
    $item = app(IconResolver::class)->resolveReference('unique', 'Constricting Command')['item'];

    expect($item)->toMatchArray([
        'rarity' => 'unique',
        'classLabel' => 'Helmet',
        'itemClass' => 'Helmet',
        'inventoryType' => 'Helm',
        'width' => 2,
        'height' => 2,
        'maxSockets' => 1,
    ]);
});

test("a base's implicit the unique writes out as well is one line", function () {
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand(['implicits' => [['id' => 'LightRadiusImplicitHelmet1']]])], 'repo@sha');

    expect(app(IconResolver::class)->uniqueDefinition('Constricting Command')['implicits'])->toBe([['id' => 'LightRadiusImplicitHelmet1']]);
});

test('a unique has the sockets its text line says', function () {
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand(['explicits' => [['text' => 'Has 4 Augment Sockets']]])], 'repo@sha');

    expect(app(IconResolver::class)->uniqueDefinition('Constricting Command'))->toMatchArray([
        'sockets' => 4,
        'explicits' => [['text' => 'Has 4 Augment Sockets']],
    ]);
});

test('the hand-kept list supplies a unique Path of Building has no definition of', function () {
    writeManualUniques(['Constricting Command' => constrictingCommand(['baseImplicits' => false, 'explicits' => [['id' => 'UniqueIncreasedLife1']]])]);

    $reference = app(IconResolver::class)->resolveReference('unique', 'Constricting Command');

    expect($reference['baseType'])->toBe('Viper Cap')
        ->and($reference['tooltip'])->toBe('+(80-120) to maximum Life')
        ->and($reference['implicits'])->toBe([]);
});

test("Path of Building's definition replaces the hand-kept one under the same key", function () {
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand(['explicits' => [['id' => 'UniqueAllAttributes1']]])], 'repo@sha');
    writeManualUniques(['Constricting Command' => constrictingCommand(['explicits' => [['id' => 'UniqueIncreasedLife1']]])]);

    $reference = app(IconResolver::class)->resolveReference('unique', 'Constricting Command');

    expect($reference['tooltip'])->toBe('+(10-15) to all Attributes');
});

test('a unique goes by its id, found by the name the game shows too', function () {
    fakeGameData(
        files: [
            'resources/poe2/ggpk/items.json' => [
                'Kingsguard' => ['name' => 'The Biting Gale', 'icon' => 'Uniques/Kingsguard.png', 'rarity' => 'unique', 'category' => 'BodyArmour'],
            ],
            'resources/poe2/ggpk/uniques.json' => [
                ['id' => 'Kingsguard', 'name' => 'The Biting Gale', 'category' => 'BodyArmour', 'gearCategory' => 'BodyArmour', 'variants' => []],
            ],
            'resources/poe2/ggpk/unique_mods.json' => [
                'UniqueIncreasedLife1' => ['domain' => 'Item', 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+(80-120) to maximum Life'], 'rolls' => [['stat' => 'base_maximum_life', 'min' => 80, 'max' => 120]]],
            ],
        ],
        icons: ['Uniques/Kingsguard.png'],
    );
    app(PobUniqueStore::class)->write([
        'Kingsguard' => ['unique' => 'Kingsguard', 'base' => 'Fur Plate', 'explicits' => [['id' => 'UniqueIncreasedLife1']]],
    ], 'repo@sha');

    $icons = app(IconResolver::class);
    $reference = $icons->resolveReference('unique', 'Kingsguard');

    expect($icons->uniqueId('Kingsguard'))->toBe('Kingsguard')
        ->and($icons->uniqueId('The Biting Gale'))->toBe('Kingsguard')
        ->and($reference['name'])->toBe('The Biting Gale')
        ->and($reference['definition']['unique'] ?? null)->toBe('Kingsguard')
        ->and($reference['baseType'])->toBe('Fur Plate');
});

test('a snapshot of the old text lines gives no definition', function () {
    app(PobUniqueStore::class)->write([
        'Constricting Command' => ['name' => 'Constricting Command', 'base' => 'Viper Cap', 'league' => null, 'lines' => [['text' => '+(80-120) to maximum Life', 'implicit' => false]]],
    ], 'repo@sha');

    expect(app(IconResolver::class)->uniqueDefinition('Constricting Command'))->toBeNull();
});

test('a container-free IconResolver (no PobUniqueStore) degrades the same way', function () {
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand()], 'repo@sha');

    $reference = (new IconResolver)->resolveReference('unique', 'Constricting Command');

    expect($reference)->not->toBeNull()
        ->and($reference['tooltip'])->toBeNull()
        ->and($reference['definition'])->toBeNull()
        ->and($reference['icon'])->not->toBeNull();
});

/**
 * @param  array<string, array<string, mixed>>  $uniques
 */
function writeManualUniques(array $uniques): void
{
    $path = config()->string('poe.pob_uniques.manual_path');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, (string) json_encode($uniques));
}

test("a unique on several bases takes each base's implicits with that base", function () {
    fakeGameData(files: [
        'resources/poe2/ggpk/items.json' => [
            'Ruby' => ['icon' => 'Jewels/Ruby.png', 'itemClass' => 'Jewel', 'gearCategory' => 'Jewel', 'implicits' => ['RubyImplicit1']],
            'Emerald' => ['icon' => 'Jewels/Emerald.png', 'itemClass' => 'Jewel', 'gearCategory' => 'Jewel', 'implicits' => ['EmeraldImplicit1']],
        ],
        'resources/poe2/ggpk/implicit_mods.json' => [
            'RubyImplicit1' => ['name' => null, 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+1 to Strength'], 'rolls' => [['stat' => 's', 'min' => 1, 'max' => 1]]],
            'EmeraldImplicit1' => ['name' => null, 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+1 to Dexterity'], 'rolls' => [['stat' => 'd', 'min' => 1, 'max' => 1]]],
        ],
    ]);
    app(PobUniqueStore::class)->write(['Grand Spectrum' => [
        'unique' => 'Grand Spectrum',
        'base' => 'Ruby',
        'baseImplicits' => true,
        'explicits' => [],
        'choices' => [['id' => 'base', 'label' => 'Base', 'options' => [['id' => 'Ruby', 'label' => 'Ruby', 'base' => 'Ruby'], ['id' => 'Emerald', 'label' => 'Emerald', 'base' => 'Emerald']]]],
    ]], 'repo@sha');

    expect(app(IconResolver::class)->uniqueDefinition('Grand Spectrum')['implicits'])->toBe([
        ['id' => 'RubyImplicit1', 'when' => ['base' => ['Ruby']]],
        ['id' => 'EmeraldImplicit1', 'when' => ['base' => ['Emerald']]],
    ]);
});

test("an option shows the art variant its label names, the variants' order where none does", function () {
    fakeGameData(files: [
        'resources/poe2/ggpk/items.json' => [
            'Guiding Palm' => ['icon' => 'Uniques/GuidingPalmFire.png', 'rarity' => 'unique', 'category' => 'Sceptre', 'variants' => [
                ['icon' => 'Uniques/GuidingPalmFire.png'], ['icon' => 'Uniques/GuidingPalmCold.png'], ['icon' => 'Uniques/GuidingPalmLightning.png'],
            ]],
            'Odd One' => ['icon' => 'Uniques/OddA.png', 'rarity' => 'unique', 'category' => 'Sceptre', 'variants' => [
                ['icon' => 'Uniques/OddA.png'], ['icon' => 'Uniques/OddB.png'],
            ]],
            'Shrine Sceptre' => ['icon' => 'Bases/Sceptre.png', 'itemClass' => 'Sceptre', 'gearCategory' => 'Sceptre'],
        ],
    ]);
    $choice = static fn (array $labels): array => [['id' => 'variant', 'label' => 'Variant', 'options' => array_map(static fn (string $label, int $i): array => ['id' => (string) ($i + 1), 'label' => $label], $labels, array_keys($labels))]];
    app(PobUniqueStore::class)->write([
        'Guiding Palm' => ['unique' => 'Guiding Palm', 'base' => 'Shrine Sceptre', 'explicits' => [], 'choices' => $choice(['Lightning', 'Fire', 'Cold'])],
        'Odd One' => ['unique' => 'Odd One', 'base' => 'Shrine Sceptre', 'explicits' => [], 'choices' => $choice(['First', 'Second'])],
    ], 'repo@sha');

    $variants = static fn (string $key): array => array_column(app(IconResolver::class)->uniqueDefinition($key)['choices'][0]['options'], 'variant');

    expect($variants('Guiding Palm'))->toBe([2, 0, 1])
        ->and($variants('Odd One'))->toBe([0, 1]);
});

test("a definition's Grants Skill lines: a mod's skill goes, a skill no mod grants names its gem", function () {
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand([
        'implicits' => [['text' => 'Grants Skill: Level (1-20) Mana Drain']],
        'explicits' => [['id' => 'UniqueGrantsHeraldOfAsh1'], ['text' => 'Grants Skill: Herald of Ash'], ['id' => 'UniqueGrantsRequiem1'], ['text' => 'Grants Skill: Compose Requiem'], ['text' => 'Grants Skill: Unheard Of']],
    ])], 'repo@sha');

    $reference = app(IconResolver::class)->resolveReference('unique', 'Constricting Command');

    expect($reference['definition']['explicits'])->toBe([['id' => 'UniqueGrantsHeraldOfAsh1'], ['id' => 'UniqueGrantsRequiem1'], ['text' => 'Grants Skill: Unheard Of']])
        ->and($reference['definition']['implicits'])->toContain(['skill' => 'SkillGemManaDrain'])
        ->and($reference['gems'])->toBe(['SkillGemManaDrain' => ['name' => 'Mana Drain', 'skillName' => 'Mana Drain', 'icon' => 'Skills/ManaDrain.png', 'maxLevel' => 20]])
        ->and($reference['tooltip'])->toBe("Grants Skill: Herald of Ash\nGrants Skill: Compose Requiem\nGrants Skill: Unheard Of");
});

test("a Grants Skill line several gems have names the one a mod grants, and stays text where several mods' do", function () {
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand([
        'explicits' => [['text' => 'Grants Skill: Level (1-20) Spark'], ['text' => 'Grants Skill: Storm Caster']],
    ])], 'repo@sha');

    expect(app(IconResolver::class)->resolveReference('unique', 'Constricting Command')['definition']['explicits'])
        ->toBe([['skill' => 'SkillGemUniqueSpark'], ['text' => 'Grants Skill: Storm Caster']]);
});

test('a sync replaces the cached definitions', function () {
    config()->set('app.commit', str_repeat('a', 40));
    $explicits = static function (): array {
        app()->forgetInstance(IconResolver::class);

        return app(IconResolver::class)->resolveReference('unique', 'Constricting Command')['definition']['explicits'];
    };
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand()], 'repo@old');
    $before = $explicits();

    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand(['explicits' => [['id' => 'UniqueAllAttributes1']]])], 'repo@new');

    expect($before)->toBe([['id' => 'UniqueIncreasedLife1'], ['id' => 'UniqueAllAttributes1']])
        ->and($explicits())->toBe([['id' => 'UniqueAllAttributes1']]);
});

test('the definitions are built once for all requests', function () {
    config()->set('app.commit', str_repeat('a', 40));
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand()], 'repo@sha');
    app(IconResolver::class)->resolveReference('unique', 'Constricting Command');
    app()->forgetInstance(IconResolver::class);
    $reads = [];
    Event::listen(function (RetrievingKey $event) use (&$reads): void {
        $reads[] = $event->key;
    });

    app(IconResolver::class)->uniqueDefinitions();

    expect(array_filter($reads, static fn (string $key): bool => str_starts_with($key, 'icons.unique_mods.')))->toBe([]);
});

test('a deploy builds the definitions anew', function () {
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand()], 'repo@sha');
    $builds = 0;
    Event::listen(function (KeyWritten $event) use (&$builds): void {
        $builds += (int) str_starts_with($event->key, 'icons.unique_definitions.');
    });

    foreach (['a', 'a', 'b'] as $commit) {
        config()->set('app.commit', str_repeat($commit, 40));
        app()->forgetInstance(IconResolver::class);
        app(IconResolver::class)->uniqueDefinitions();
    }

    expect($builds)->toBe(2);
});

test('the definitions are not cached without a deployed commit', function () {
    config()->set('app.commit', 'unknown');
    app(PobUniqueStore::class)->write(['Constricting Command' => constrictingCommand()], 'repo@sha');
    $written = [];
    Event::listen(function (KeyWritten $event) use (&$written): void {
        $written[] = $event->key;
    });

    app(IconResolver::class)->uniqueDefinitions();

    expect(array_filter($written, static fn (string $key): bool => str_starts_with($key, 'icons.unique_definitions.')))->toBe([]);
});
