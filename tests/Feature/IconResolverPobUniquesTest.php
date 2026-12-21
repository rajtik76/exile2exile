<?php

declare(strict_types=1);

use App\Pob\IconResolver;
use App\Pob\Uniques\PobUniqueStore;
use Illuminate\Support\Facades\File;

/**
 * IconResolver::uniqueReference() joins a unique's GGPK identity (icon, category,
 * flavour) with its mods synced separately from Path of Building - the one documented
 * exception to the GGPK-only rule, since unique mods aren't in GGG's own data files
 * (see resources/pob-uniques). These tests drive that join in isolation from the sync
 * command itself.
 */
beforeEach(function () {
    fakeGameData(
        files: [
            'resources/poe2/ggpk/items.json' => [
                'Constricting Command' => ['icon' => 'Uniques/ConstrictingCommand.png', 'rarity' => 'unique', 'category' => 'Helmet'],
                'The Anvil' => ['icon' => 'Uniques/TheAnvil.png', 'rarity' => 'unique', 'category' => 'Amulet'],
                // Constricting Command's own synced base type (see the first test below) -
                // a real GGPK base entry, so its defensive stats can resolve through it
                // despite .dat carrying no unique-to-base-type link of its own.
                'Viper Cap' => ['icon' => 'Bases/ViperCap.png', 'itemClass' => 'Helmet', 'classLabel' => 'Helmet', 'gearCategory' => 'Helmet', 'inventoryType' => 'Helm', 'width' => 2, 'height' => 2, 'maxSockets' => 1, 'armour' => ['armour' => 0, 'evasion' => 179, 'energyShield' => 0, 'ward' => 0, 'block' => 0], 'implicits' => ['LightRadiusImplicitHelmet1']],
            ],
            'resources/poe2/ggpk/implicit_mods.json' => [
                'LightRadiusImplicitHelmet1' => ['name' => null, 'generationType' => 'Unique', 'level' => 1, 'stats' => ['+1 to Light Radius'], 'rolls' => [['stat' => 'light_radius', 'min' => 1, 'max' => 1]]],
            ],
        ],
        icons: ['Uniques/ConstrictingCommand.png', 'Uniques/TheAnvil.png'],
    );

    fakePobUniquesRoot();
});

test('a unique reference carries its synced explicit mods as one tooltip string', function () {
    app(PobUniqueStore::class)->write([
        'Constricting Command' => [
            'name' => 'Constricting Command',
            'base' => 'Viper Cap',
            'league' => 'Dawn of the Hunt',
            'implicitCount' => 0,
            'mods' => [
                '+(80-120) to maximum Life',
                '+(10-15) to all Attributes',
                '(8-12) Life Regeneration per second',
            ],
        ],
    ], 'repo@sha');

    $resolver = app(IconResolver::class);
    $reference = $resolver->resolveReference('unique', 'Constricting Command');

    expect($reference)->not->toBeNull()
        ->and($reference['tooltip'])->toBe("+(80-120) to maximum Life\n+(10-15) to all Attributes\n(8-12) Life Regeneration per second")
        ->and($reference['implicits'])->toBe([])
        // The rest of the reference still resolves straight from GGPK, untouched by the join.
        ->and($reference['icon'])->toBe('/icons/poe2/Uniques/ConstrictingCommand.png')
        ->and($reference['category'])->toBe('Unique Helmet')
        // The structured form the editor uses to render value inputs.
        ->and($reference['modLines'])->toHaveCount(3)
        ->and($reference['modLines'][0])->toBe([
            'key' => '+# to maximum Life',
            'template' => '+(80-120) to maximum Life',
            'rolls' => [['min' => 80.0, 'max' => 120.0]],
        ])
        // The unique's underlying base item, shown under its name in the tooltip
        // (the game's own unique tooltip does the same).
        ->and($reference['baseType'])->toBe('Viper Cap')
        // Its defensive stats, resolved through that same synced base type - .dat has
        // no unique-to-base-type link, but "Viper Cap" is a real GGPK base.
        ->and($reference['armour'])->toBe([
            'armour' => 0,
            'evasion' => 179,
            'energyShield' => 0,
            'ward' => 0,
            'block' => 0,
        ])
        // Its base's implicits' mods: what the paper doll counts a belt's charm slots by.
        ->and(array_keys($reference['implicitMods']))->toBe(['LightRadiusImplicitHelmet1']);
});

test("a unique's defensive stats are null when it has no synced base type yet", function () {
    // No PobUniqueStore write - Constricting Command has no synced entry at all.
    $reference = app(IconResolver::class)->resolveReference('unique', 'Constricting Command');

    expect($reference['baseType'])->toBeNull()
        ->and($reference['armour'])->toBeNull();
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

test('the hand-kept list supplies a unique Path of Building has no entry for', function () {
    writeManualUniques([
        'Constricting Command' => [
            'name' => 'Constricting Command',
            'base' => 'Viper Cap',
            'league' => null,
            'variants' => null,
            'lines' => [['text' => '+(80-120) to maximum Life', 'implicit' => false]],
        ],
    ]);

    $reference = app(IconResolver::class)->resolveReference('unique', 'Constricting Command');

    expect($reference['baseType'])->toBe('Viper Cap')
        ->and($reference['tooltip'])->toBe('+(80-120) to maximum Life');
});

test("Path of Building's entry replaces the hand-kept one under the same id", function () {
    app(PobUniqueStore::class)->write([
        'Constricting Command' => [
            'name' => 'Constricting Command',
            'base' => 'Viper Cap',
            'league' => null,
            'lines' => [['text' => '+(10-15) to all Attributes', 'implicit' => false]],
        ],
    ], 'repo@sha');
    writeManualUniques([
        'Constricting Command' => [
            'name' => 'Constricting Command',
            'base' => 'Viper Cap',
            'league' => null,
            'variants' => null,
            'lines' => [['text' => '+(80-120) to maximum Life', 'implicit' => false]],
        ],
    ]);

    $reference = app(IconResolver::class)->resolveReference('unique', 'Constricting Command');

    expect($reference['tooltip'])->toBe('+(10-15) to all Attributes');
});

test('a unique named by its internal name is keyed by the name the game shows', function () {
    fakeGameData(
        files: [
            'resources/poe2/ggpk/items.json' => [
                'The Biting Gale' => ['icon' => 'Uniques/Kingsguard.png', 'rarity' => 'unique', 'category' => 'BodyArmour'],
            ],
            'resources/poe2/ggpk/uniques.json' => [
                ['name' => 'The Biting Gale', 'internalName' => 'Kingsguard', 'category' => 'BodyArmour', 'gearCategory' => 'BodyArmour', 'variants' => []],
            ],
        ],
        icons: ['Uniques/Kingsguard.png'],
    );
    app(PobUniqueStore::class)->write([
        'Kingsguard' => [
            'name' => 'Kingsguard',
            'base' => 'Fur Plate',
            'league' => null,
            'lines' => [['text' => '+(100-150) to maximum Life', 'implicit' => false]],
        ],
    ], 'repo@sha');

    $icons = app(IconResolver::class);
    $reference = $icons->resolveReference('unique', 'The Biting Gale');

    expect($icons->uniqueId('Kingsguard', 'Fur Plate'))->toBe('The Biting Gale')
        ->and($reference['name'])->toBe('The Biting Gale')
        ->and($reference['baseType'])->toBe('Fur Plate')
        ->and($reference['tooltip'])->toBe('+(100-150) to maximum Life');
});

test('implicitCount splits the leading mod lines into implicits, the rest into the tooltip', function () {
    app(PobUniqueStore::class)->write([
        'The Anvil' => [
            'name' => 'The Anvil',
            'base' => 'Bloodstone Amulet',
            'league' => null,
            'implicitCount' => 1,
            'mods' => [
                '+(30-40) to maximum Life',
                '10% reduced Movement Speed',
                '(25-50)% increased Armour',
            ],
        ],
    ], 'repo@sha');

    $reference = app(IconResolver::class)->resolveReference('unique', 'The Anvil');

    expect($reference['implicits'])->toBe(['+(30-40) to maximum Life'])
        ->and($reference['tooltip'])->toBe("10% reduced Movement Speed\n(25-50)% increased Armour");
});

test('a unique with no synced mods yet still resolves, just without a tooltip', function () {
    // No PobUniqueStore write at all - the store's current.json never existed.
    $reference = app(IconResolver::class)->resolveReference('unique', 'Constricting Command');

    expect($reference)->not->toBeNull()
        ->and($reference['tooltip'])->toBeNull()
        ->and($reference['implicits'])->toBe([])
        ->and($reference['baseType'])->toBeNull()
        ->and($reference['icon'])->not->toBeNull();
});

test('a container-free IconResolver (no PobUniqueStore) degrades the same way', function () {
    // Even with a synced snapshot on disk, an IconResolver built without a PobUniqueStore
    // (e.g. the plain `new IconResolver` used elsewhere in tests/the import path) must not
    // blow up - it just skips the join, same as before this feature existed.
    app(PobUniqueStore::class)->write([
        'Constricting Command' => [
            'name' => 'Constricting Command',
            'base' => 'Viper Cap',
            'league' => null,
            'implicitCount' => 0,
            'mods' => ['+(80-120) to maximum Life'],
        ],
    ], 'repo@sha');

    $reference = (new IconResolver)->resolveReference('unique', 'Constricting Command');

    expect($reference)->not->toBeNull()
        ->and($reference['tooltip'])->toBeNull()
        ->and($reference['implicits'])->toBe([])
        ->and($reference['baseType'])->toBeNull()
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
