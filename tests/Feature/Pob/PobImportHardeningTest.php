<?php

declare(strict_types=1);

use App\Pob\PobImport;

// Real PoB exports name real classes; CI has no extracted game data.
beforeEach(fn () => fakeClassCatalog());

it('rejects an over-sized PoB code before decoding', function () {
    $import = new PobImport;

    expect(fn () => $import->decode(str_repeat('A', PobImport::MAX_CODE_BYTES + 1)))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects a zlib bomb that inflates past the decoded cap', function () {
    $import = new PobImport;

    // A tiny code whose zlib payload inflates past the cap - a textbook zlib bomb.
    $bomb = strtr(base64_encode(gzcompress(str_repeat('A', PobImport::MAX_DECODED_BYTES + 1_000_000))), '+/', '-_');

    expect(strlen($bomb))->toBeLessThan(PobImport::MAX_CODE_BYTES);
    expect(fn () => $import->decode($bomb))->toThrow(InvalidArgumentException::class);
});

it('fails gracefully on an export with no passive-tree spec', function () {
    $import = new PobImport;
    $xml = '<?xml version="1.0"?><PathOfBuilding2><Build level="1" className="Warrior"/></PathOfBuilding2>';

    // Was a raw TypeError out of activeSpec(); now a deliberate InvalidArgumentException.
    expect(fn () => $import->fromXml($xml))->toThrow(InvalidArgumentException::class);
});

it('reads an export of a passive tree alone', function () {
    $xml = '<?xml version="1.0"?><PathOfBuilding2>'
        .'<Build level="1" className="Warrior"/>'
        .'<Tree activeSpec="1"><Spec classId="0" treeVersion="x" nodes="10,20">'
        .'<Sockets><Socket nodeId="20" itemId="1"/></Sockets></Spec></Tree>'
        .'</PathOfBuilding2>';

    $snapshot = (new PobImport)->fromXml($xml);

    expect($snapshot->passiveNodes)->toBe([10, 20])
        ->and($snapshot->items)->toBe([])
        ->and($snapshot->skillGroups)->toBe([])
        ->and($snapshot->jewels)->toBe([]);
});

it('drops item flag lines (Corrupted, Mirrored) from the parsed mods', function () {
    $import = new PobImport;
    $xml = '<?xml version="1.0"?><PathOfBuilding2>'
        .'<Build level="1" className="Warrior"/>'
        .'<Tree activeSpec="1"><Spec classId="0" treeVersion="x" nodes=""/></Tree>'
        .'<Skills activeSkillSet="1"><SkillSet id="1"/></Skills>'
        .'<Items activeItemSet="1"><Item id="1">Rarity: RARE'."\n"
        .'Doom Band'."\n"
        .'Iron Ring'."\n"
        .'Item Level: 80'."\n"
        .'Implicits: 1'."\n"
        .'+8 to maximum Life'."\n"
        .'+15 to Strength'."\n"
        .'Corrupted'."\n"
        .'Mirrored</Item>'
        .'<ItemSet id="1"><Slot name="Ring 1" itemId="1"/></ItemSet></Items>'
        .'</PathOfBuilding2>';

    $item = $import->fromXml($xml)->items[0];

    // The flags are trailing, so implicit counting stays intact: one implicit line,
    // one explicit line, and neither flag survives as a modifier.
    expect($item->mods)->toBe(['+8 to maximum Life', '+15 to Strength'])
        ->and($item->explicitMods())->toBe(['+15 to Strength']);
});

it('does not resolve external entities (XXE) when parsing an export', function () {
    $import = new PobImport;
    $secret = tempnam(sys_get_temp_dir(), 'xxe');
    file_put_contents($secret, 'TOP-SECRET-XXE');

    $xml = '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY xxe SYSTEM "file://'.$secret.'">]>'
        .'<PathOfBuilding2><Build level="1" className="Warrior" ascendClassName="&xxe;"/>'
        .'<Tree activeSpec="1"><Spec classId="0" treeVersion="x" nodes=""/></Tree></PathOfBuilding2>';

    try {
        $snapshot = $import->fromXml($xml);
        // Parsed, but the entity must never have been expanded to the file's contents.
        expect(json_encode($snapshot->toArray()))->not->toContain('TOP-SECRET-XXE');
    } catch (InvalidArgumentException) {
        // Rejecting the document outright is also acceptable.
        expect(true)->toBeTrue();
    } finally {
        @unlink($secret);
    }
});

it('writes out a mod exported as a range and its roll', function () {
    $import = new PobImport;
    $xml = '<?xml version="1.0"?><PathOfBuilding2>'
        .'<Build level="1" className="Warrior"/>'
        .'<Tree activeSpec="1"><Spec classId="0" treeVersion="x" nodes=""/></Tree>'
        .'<Skills activeSkillSet="1"><SkillSet id="1"/></Skills>'
        .'<Items activeItemSet="1"><Item id="1">Rarity: UNIQUE'."\n"
        .'Headhunter'."\n"
        .'Heavy Belt'."\n"
        .'Implicits: 1'."\n"
        .'{range:0.8}(20-30)% increased Stun Threshold'."\n"
        .'{tags:resource,life}{range:0.3}+(40-60) to maximum Life</Item>'
        .'<ItemSet id="1"><Slot name="Belt" itemId="1"/></ItemSet></Items>'
        .'</PathOfBuilding2>';

    expect($import->fromXml($xml)->items[0]->mods)
        ->toBe(['28% increased Stun Threshold', '+46 to maximum Life']);
});

it('reads what a crafted item names and what was added to it', function () {
    $import = new PobImport;
    $xml = '<?xml version="1.0"?><PathOfBuilding2>'
        .'<Build level="1" className="Warrior"/>'
        .'<Tree activeSpec="1"><Spec classId="0" treeVersion="x" nodes=""/></Tree>'
        .'<Skills activeSkillSet="1"><SkillSet id="1"/></Skills>'
        .'<Items activeItemSet="1"><Item id="1">Rarity: RARE'."\n"
        .'Dusk Heart'."\n"
        .'Gold Amulet'."\n"
        .'Crafted: true'."\n"
        .'Prefix: {fractured}{range:0.5,0.25}AddedColdDamage9'."\n"
        .'Suffix: None'."\n"
        .'Implicits: 2'."\n"
        .'{enchant}Allocates Heavy Frost'."\n"
        .'{range:0}(12-20)% increased Rarity of Items found'."\n"
        .'+15 to Strength'."\n"
        .'Sanctified</Item>'
        .'<Item id="2">Rarity: RELIC'."\n".'Headhunter'."\n".'Heavy Belt'."\n".'Implicits: 0</Item>'
        .'<ItemSet id="1"><Slot name="Amulet" itemId="1"/><Slot name="Belt" itemId="2"/></ItemSet></Items>'
        .'</PathOfBuilding2>';

    [$amulet, $belt] = $import->fromXml($xml)->items;

    expect($amulet->affixes)->toBe([['id' => 'AddedColdDamage9', 'positions' => [0.5, 0.25]]])
        ->and($amulet->enchants)->toBe(['Allocates Heavy Frost'])
        ->and($amulet->implicitMods())->toBe(['12% increased Rarity of Items found'])
        ->and($amulet->explicitMods())->toBe(['+15 to Strength'])
        ->and($amulet->sanctified)->toBeTrue()
        ->and($belt->rarity)->toBe('UNIQUE')
        ->and($belt->foil)->toBeTrue();
});

/** An export of one ring with the given lines after its item level. */
function exportOfRing(string ...$lines): string
{
    return '<?xml version="1.0"?><PathOfBuilding2>'
        .'<Build level="1" className="Warrior"/>'
        .'<Tree activeSpec="1"><Spec classId="0" treeVersion="x" nodes=""/></Tree>'
        .'<Skills activeSkillSet="1"><SkillSet id="1"/></Skills>'
        .'<Items activeItemSet="1"><Item id="1">'.implode("\n", ['Rarity: RARE', 'Doom Band', 'Iron Ring', 'Item Level: 80', ...$lines]).'</Item>'
        .'<ItemSet id="1"><Slot name="Ring 1" itemId="1"/></ItemSet></Items>'
        .'</PathOfBuilding2>';
}

it('reads the picked line of an item with a variant per gem', function () {
    $variants = range(1, 600);
    $xml = exportOfRing(
        ...array_map(static fn (int $variant): string => "Variant: Gem {$variant}", $variants),
        ...['Selected Variant: 580', 'Implicits: 0'],
        ...array_map(static fn (int $variant): string => "{variant:{$variant}}+{$variant} to Level of all Gem Skills", $variants),
    );

    expect((new PobImport)->fromXml($xml)->items[0]->mods)->toBe(['+580 to Level of all Gem Skills']);
});

it('reads no more modifiers of an item than several real ones have', function () {
    $xml = exportOfRing('Implicits: 0', ...array_fill(0, 3000, '+15 to Strength'));

    expect((new PobImport)->fromXml($xml)->items[0]->mods)->toHaveCount(250);
});

it('writes the quality limit as the game does', function () {
    $xml = exportOfRing('Implicits: 0', '{prefix}{fractured}{custom}20% to Maximum Quality', '25% increased Damage');

    expect((new PobImport)->fromXml($xml)->items[0]->mods)->toBe(['+20% to Maximum Quality', '25% increased Damage']);
});

it('reads a catalyst with the quality it gave, and a mirrored copy', function () {
    $ring = (new PobImport)->fromXml(exportOfRing('Catalyst: Neural', 'CatalystQuality: 40', 'Implicits: 0', '+15 to Strength', 'Mirrored'))->items[0];

    expect([$ring->qualityKind, $ring->quality, $ring->mirrored, $ring->mods])->toBe(['Neural', 40, true, ['+15 to Strength']]);
});

it('counts a catalyst whose quality the export leaves out at the usual twenty', function () {
    expect((new PobImport)->fromXml(exportOfRing('Catalyst: Neural', 'Implicits: 0'))->items[0]->quality)->toBe(20);
});

it('reads no more affixes, runes and equipped items than several real builds have', function () {
    $xml = exportOfRing(...array_fill(0, 3000, 'Prefix: IncreasedLife8'), ...array_fill(0, 3000, 'Rune: Iron Rune, Body Rune'), ...['Implicits: 0']);
    $items = (new PobImport)->fromXml(str_replace('<Slot name="Ring 1" itemId="1"/>', str_repeat('<Slot name="Ring 1" itemId="1"/>', 300), $xml))->items;

    expect($items)->toHaveCount(100)
        ->and($items[0]->affixes)->toHaveCount(20)
        ->and($items[0]->runes)->toHaveCount(20);
});
