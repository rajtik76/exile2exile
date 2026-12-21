<?php

declare(strict_types=1);

use App\Pob\GameItemText;

beforeEach(function () {
    fakeGameData(files: [
        'resources/poe2/ggpk/items.json' => [
            'Wide Belt' => ['icon' => 'Belts/Belt03.png', 'rarity' => 'normal', 'itemClass' => 'Belt', 'gearCategory' => 'Belt'],
        ],
    ]);
});

test('an item copied from the game: its skill and implicits, its explicits, not its flavour, its note or its runes', function () {
    $item = app(GameItemText::class)->parse(implode("\n", [
        'Item Class: Belts',
        'Rarity: Unique',
        'Byrnabas',
        'Wide Belt',
        '--------',
        'Requirements:',
        'Level: 14',
        '--------',
        'Sockets: S ',
        '--------',
        'Item Level: 65',
        '--------',
        '+14% to Lightning Resistance (rune)',
        '--------',
        'Grants Skill: Level 14 Storm Caster',
        '--------',
        'Has 1 Charm Slot (implicit)',
        '--------',
        '{ Unique Modifier — Mana }',
        '+53(40-60) to maximum Mana',
        'Cannot be Shocked',
        '--------',
        'A legend of thunder bound in leather.',
        '--------',
        'Sanctified',
        '--------',
        'Note: ~b/o 1 chaos',
    ]));

    expect($item->rarity)->toBe('UNIQUE')
        ->and($item->name)->toBe('Byrnabas')
        ->and($item->baseType)->toBe('Wide Belt')
        ->and($item->itemLevel)->toBe(65)
        ->and($item->implicitMods())->toBe(['Grants Skill: Level 14 Storm Caster', 'Has 1 Charm Slot'])
        ->and($item->explicitMods())->toBe(['+53 to maximum Mana', 'Cannot be Shocked'])
        ->and($item->sanctified)->toBeTrue()
        ->and($item->corrupted)->toBeFalse()
        ->and($item->socketCount)->toBe(1);
});

test("an item copied from the game: what its runes add, the advanced form's ranges and the marker taken off", function () {
    $lines = app(GameItemText::class)->runeLines(implode("\n", [
        'Item Class: Belts',
        'Rarity: Rare',
        'Doom Cord',
        'Wide Belt',
        '--------',
        'Sockets: S S',
        '--------',
        'Item Level: 65',
        '--------',
        '+14% to Lightning Resistance (rune)',
        '10(8-12)% increased Armour (rune)',
        '--------',
        '+53 to maximum Mana',
    ]));

    expect($lines)->toBe(['+14% to Lightning Resistance', '10% increased Armour']);
});
