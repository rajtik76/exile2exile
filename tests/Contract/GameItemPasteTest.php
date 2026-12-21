<?php

declare(strict_types=1);
use Illuminate\Testing\TestResponse;

/**
 * An item copied from the game, read into the planner's shape against the REAL extracted
 * data: the unique's mods by its definition (Path of Building's, synced), an affix item's
 * by the catalogue. Whether the item fits the game's rules is the editor's check
 * (poe2-toolkit's assembleItem).
 */
function pasteItem(string $text, string $slot): TestResponse
{
    return test()->postJson(route('planner.items.paste'), ['text' => $text, 'slot' => $slot]);
}

it('reads a magic item copied from the game: its base out of its name, its affixes', function () {
    $response = pasteItem(implode("\n", [
        'Item Class: Helmets',
        'Rarity: Magic',
        'Hale Gold Circlet of the Thunder',
        '--------',
        'Energy Shield: 30',
        '--------',
        'Item Level: 50',
        '--------',
        '+15 to maximum Life',
        '+20% to Lightning Resistance',
        '--------',
        'Corrupted',
    ]), 'helmet')->assertOk();

    expect($response->json('item.base'))->toBe(['type' => 'base', 'id' => 'Gold Circlet'])
        ->and($response->json('item.rarity'))->toBe('magic')
        ->and($response->json('item.itemLevel'))->toBe(50)
        ->and($response->json('item.corrupted'))->toBeTrue()
        ->and(array_column($response->json('item.stats'), 'values'))->toBe([[15], [20]])
        ->and(array_keys($response->json('mods')))->toHaveCount(2)
        ->and($response->json('dropped'))->toBe([]);
});

it('reads the advanced copy (Ctrl+Alt+C): its mod headers and ranges left out', function () {
    $response = pasteItem(implode("\n", [
        'Item Class: Helmets',
        'Rarity: Magic',
        'Hale Gold Circlet',
        '--------',
        'Item Level: 50',
        '--------',
        '{ Prefix Modifier "Hale" (Tier: 1) — Life }',
        '+15(10-19) to maximum Life',
    ]), 'helmet')->assertOk();

    expect(array_column($response->json('item.stats'), 'values'))->toBe([[15]]);
});

it('refuses text that is no item copied from the game', function () {
    pasteItem('just some words', 'helmet')->assertUnprocessable()->assertJsonValidationErrors('text');
});
