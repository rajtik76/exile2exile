<?php

use App\Tree\TreeMarkup;

it('strips the game markup from a node name or stat line', function (string $markup, string $plain) {
    expect(TreeMarkup::plain($markup))->toBe($plain);
})->with([
    'bare link' => ['15% increased chance to [Shock]', '15% increased chance to Shock'],
    'link with shown text' => ['Damage [Penetrate|Penetrates] 10% Fire Resistance', 'Damage Penetrates 10% Fire Resistance'],
    'two links in a name' => ['[SinisterJewelSockets|Sinister] [Jewel] Socket', 'Sinister Jewel Socket'],
    'colour tag' => ['<magic>{10%} increased Armour', '10% increased Armour'],
    'plain text' => ['+5 to Strength', '+5 to Strength'],
]);

it('keeps only string lines, each stripped', function () {
    expect(TreeMarkup::plainLines(['[Hit|Hits] deal more', 7, 'Armour']))
        ->toBe(['Hits deal more', 'Armour']);
});
