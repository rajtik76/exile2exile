<?php

declare(strict_types=1);

use App\Support\Planner\OffHandRule;

/** An item of `$class` in `$slot`, two-handed or not. */
function hand(string $class, string $slot = 'Weapon', bool $twoHanded = false): array
{
    return ['itemClass' => $class, 'inventoryType' => $slot, 'twoHanded' => $twoHanded];
}

test('an off hand beside a main hand follows the game', function (?array $main, ?array $off, bool $unique, array $rules, ?string $problem) {
    expect(OffHandRule::problem($main, $off, $unique, $rules))->toBe($problem);
})->with([
    'a quiver beside a bow' => [hand('Bow', twoHanded: true), hand('Quiver', 'Offhand'), false, [], null],
    'a shield beside a two-handed mace' => [hand('Two Hand Mace', twoHanded: true), hand('Shield', 'Offhand'), false, [], 'An off-hand cannot be used with a two-handed weapon.'],
    "a shield beside a two-handed mace with Giant's Blood" => [hand('Two Hand Mace', twoHanded: true), hand('Shield', 'Offhand'), false, ['giantsBlood'], null],
    "a quiver beside a two-handed mace with Giant's Blood" => [hand('Two Hand Mace', twoHanded: true), hand('Quiver', 'Offhand'), false, ['giantsBlood'], 'An off-hand cannot be used with a two-handed weapon.'],
    'a sceptre beside a talisman with Lord of the Wilds' => [hand('Talisman', twoHanded: true), hand('Sceptre'), false, ['lordOfTheWilds'], null],
    'a unique sceptre beside a talisman with Lord of the Wilds' => [hand('Talisman', twoHanded: true), hand('Sceptre'), true, ['lordOfTheWilds'], 'An off-hand cannot be used with a two-handed weapon.'],
    'a focus beside a staff with Instruments of Power' => [hand('Staff', twoHanded: true), hand('Focus', 'Offhand'), false, ['instrumentsOfPower'], null],
    'a wand beside a bow with Arcane Archery' => [hand('Bow', twoHanded: true), hand('Wand'), false, ['arcaneArchery'], null],
    'a quiver beside a sword' => [hand('One Hand Sword'), hand('Quiver', 'Offhand'), false, [], 'A quiver goes only beside a bow.'],
    'a quiver with an empty main hand' => [null, hand('Quiver', 'Offhand'), false, [], 'A quiver goes only beside a bow.'],
    'a sword beside a wand' => [hand('Wand'), hand('One Hand Sword'), false, [], 'A wand, a spear or a flail goes beside no other weapon but a sceptre.'],
    'a wand beside a sword' => [hand('One Hand Sword'), hand('Wand'), false, [], 'A wand, a spear or a flail goes beside no other weapon but a sceptre.'],
    'a wand with an empty main hand' => [null, hand('Wand'), false, [], null],
    'a spear beside a sceptre' => [hand('Sceptre'), hand('Spear'), false, [], null],
    'a sword beside a sceptre' => [hand('Sceptre'), hand('One Hand Sword'), false, [], null],
    'a flail beside a flail' => [hand('Flail'), hand('Flail'), false, [], 'A wand, a spear or a flail goes beside no other weapon but a sceptre.'],
    'a shield beside a spear' => [hand('Spear'), hand('Shield', 'Offhand'), false, [], null],
    'a claw beside a claw' => [hand('Claw'), hand('Claw'), false, [], null],
    'a dagger beside a claw' => [hand('Claw'), hand('Dagger'), false, [], 'A claw goes only with another claw.'],
    'a shield beside a claw' => [hand('Claw'), hand('Shield', 'Offhand'), false, [], 'A claw goes only with another claw.'],
    "a wand beside a two-handed mace with Giant's Blood" => [hand('Two Hand Mace', twoHanded: true), hand('Wand'), false, ['giantsBlood'], 'An off-hand cannot be used with a two-handed weapon.'],
    'a sceptre beside a wand' => [hand('Wand'), hand('Sceptre'), false, [], null],
    'a sceptre beside a sceptre' => [hand('Sceptre'), hand('Sceptre'), false, [], 'Two sceptres cannot be used together.'],
    'a shield beside a sword' => [hand('One Hand Sword'), hand('Shield', 'Offhand'), false, [], null],
    'an off hand whose base is not known' => [hand('Two Hand Mace', twoHanded: true), null, false, [], null],
]);
