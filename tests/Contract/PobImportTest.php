<?php

declare(strict_types=1);

use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\EquippedItem;
use App\Pob\PobImport;

function fixturePath(string $file): string
{
    return dirname(__DIR__, 2)."/resources/pob/poe2/{$file}";
}

function importFixture(string $file): BuildSnapshot
{
    return (new PobImport)->import(file_get_contents(fixturePath($file)));
}

const MERCENARY = 'mercenary-lvl19-runes-of-aldur-league.txt';
const WITCH = 'witch-lvl80-runes-of-aldur-league.txt';
const WARRIOR_TWICE_CORRUPTED = 'warrior-lvl100-twice-corrupted-sanctified.txt';
const MONK_RUNEFORGED = 'monk-lvl100-runeforged-desecrated-corrupted.txt';

it('decodes an export code to PathOfBuilding2 xml', function () {
    $xml = (new PobImport)->decode(file_get_contents(fixturePath(MERCENARY)));

    expect($xml)->toContain('<PathOfBuilding2>');
});

it('rejects a non-base64 code', function () {
    (new PobImport)->decode('not valid !!!');
})->throws(InvalidArgumentException::class);

it('parses the mercenary character header and tree', function () {
    $build = importFixture(MERCENARY);

    expect($build->level)->toBe(19)
        ->and($build->class)->toBe('Mercenary')
        ->and($build->ascendancy)->toBeNull()
        ->and($build->treeVersion)->toBe('0_5')
        ->and($build->passiveNodes)->toHaveCount(23)
        ->and($build->passiveNodes)->toContain(51825, 47856);
});

it('parses the witch as a high-level Lich with a full tree', function () {
    $build = importFixture(WITCH);

    expect($build->level)->toBe(80)
        ->and($build->class)->toBe('Witch')
        ->and($build->ascendancy)->toBe('Lich')
        ->and($build->passiveNodes)->toHaveCount(111);
});

/** A minimal export whose header carries the given class and ascendancy. */
function headerXml(string $className, string $ascendancy): string
{
    return <<<XML
    <PathOfBuilding2>
        <Build level="1" className="{$className}" ascendClassName="{$ascendancy}" />
        <Tree activeSpec="1"><Spec classId="0" treeVersion="1_0" nodes="" /></Tree>
        <Skills />
        <Items />
    </PathOfBuilding2>
    XML;
}

it('reads an un-ascended header as no ascendancy', function (string $ascendancy) {
    expect((new PobImport)->fromXml(headerXml('Witch', $ascendancy))->ascendancy)->toBeNull();
})->with(['', 'None']);

it('rejects a class or ascendancy the class catalog does not list', function (string $className, string $ascendancy) {
    (new PobImport)->fromXml(headerXml($className, $ascendancy));
})->throws(InvalidArgumentException::class)->with([
    'PoE1 placeholder class' => ['Templar', ''],
    'unknown ascendancy' => ['Witch', 'Necromancer'],
    'another class\'s ascendancy' => ['Witch', 'Titan'],
]);

it('parses weapon-set node assignments from the spec', function () {
    $xml = <<<'XML'
    <PathOfBuilding2>
        <Build level="80" className="Witch" ascendClassName="" />
        <Tree activeSpec="1">
            <Spec classId="1" treeVersion="0_5" nodes="10,20,30,40">
                <WeaponSet1 nodes="20,30" />
                <WeaponSet2 nodes="40" />
                <WeaponSet3 nodes="10" />
            </Spec>
        </Tree>
        <Skills />
        <Items />
    </PathOfBuilding2>
    XML;

    $build = (new PobImport)->fromXml($xml);

    expect($build->weaponSets)->toBe([20 => 1, 30 => 1, 40 => 2, 10 => 3]);
});

it('parses variant picks from the spec overrides', function () {
    $xml = <<<'XML'
    <PathOfBuilding2>
        <Build level="80" className="Ranger" ascendClassName="Pathfinder" />
        <Tree activeSpec="1">
            <Spec classId="2" treeVersion="1_0" nodes="16433,3936">
                <Overrides>
                    <AttributeOverride strNodes="" dexNodes="" intNodes="" />
                    <VariantOverride nodeId="16433" effectId="57253" />
                </Overrides>
            </Spec>
        </Tree>
        <Skills />
        <Items />
    </PathOfBuilding2>
    XML;

    expect((new PobImport)->fromXml($xml)->variantChoices)->toBe([16433 => 57253]);
});

it('leaves weapon sets empty when the spec has none', function () {
    expect(importFixture(WITCH)->weaponSets)->toBe([]);
});

it('reads the character total attributes from PoB player stats', function () {
    expect(importFixture(MERCENARY)->attributes)
        ->toBe(['str' => 26, 'dex' => 21, 'int' => 36]);

    expect(importFixture(WITCH)->attributes)
        ->toBe(['str' => 47, 'dex' => 49, 'int' => 171]);
});

it('maps tree-socketed jewels to their socket node, name and mods', function () {
    $build = importFixture(WITCH);

    expect($build->jewels)->toHaveCount(3)
        ->and($build->jewels)->toHaveKey(7960);

    $jewel = $build->jewels[7960];

    expect($jewel['name'])->toBe('Oblivion Glisten')
        ->and($jewel['rarity'])->toBe('RARE')
        ->and($jewel['baseType'])->toBe('Sapphire')
        ->and($jewel['mods'])->toContain('12% increased Chaos Damage')
        ->and($jewel['icon'])->toBe('/icons/poe2/Art/2DItems/Jewels/SapphireJewel.png');
});

it('parses skill groups with active and support gems', function () {
    $build = importFixture(MERCENARY);

    $first = $build->skillGroups[0];
    $names = array_map(fn ($gem) => $gem->name, $first->gems);

    expect($names)->toBe(['Fragmentation Rounds', 'Elemental Armament I', 'Concentrated Area']);

    [$active, $support] = $first->gems;
    expect($active->isSupport)->toBeFalse()
        ->and($active->gemId)->toBe('Metadata/Items/Gem/SkillGemFragmentationRounds')
        ->and($support->isSupport)->toBeTrue();
});

it('attaches a resolved icon and colour to gems', function () {
    $build = importFixture(MERCENARY);

    $active = $build->skillGroups[0]->gems[0];

    expect($active->icon)->toStartWith('/icons/poe2/')
        ->and($active->icon)->toEndWith('.png')
        ->and($active->color)->toBeIn(['b', 'g', 'r', 'w']);
});

it('parses equipped items with slot, base type and mods', function () {
    $build = importFixture(MERCENARY);

    $helmet = collect($build->items)->firstWhere('slot', 'Helmet');

    expect($helmet)->toBeInstanceOf(EquippedItem::class)
        ->and($helmet->rarity)->toBe('RARE')
        ->and($helmet->name)->toBe('Pain Shelter')
        ->and($helmet->baseType)->toBe('Soldier Greathelm')
        ->and($helmet->itemLevel)->toBe(17)
        ->and($helmet->mods)->toContain('+73 to Armour');
});

it('derives the base type and icon for magic items lacking a base line', function () {
    $build = importFixture(WITCH);

    $magic = collect($build->items)->first(
        fn ($item) => strtoupper($item->rarity) === 'MAGIC' && str_contains($item->baseType, 'Charm'),
    );

    expect($magic->baseType)->toBe('Staunching Charm')
        ->and($magic->icon)->toStartWith('/icons/poe2/');
});

it('reads the base type of a normal item named with a quality prefix', function (string $name, string $base) {
    $xml = '<?xml version="1.0"?><PathOfBuilding2>'
        .'<Build level="1" className="Warrior"/>'
        .'<Tree activeSpec="1"><Spec classId="0" treeVersion="x" nodes=""/></Tree>'
        .'<Skills activeSkillSet="1"><SkillSet id="1"/></Skills>'
        .'<Items activeItemSet="1"><Item id="1">Rarity: NORMAL'."\n"
        .$name."\n"
        .'Quality: 20</Item>'
        .'<ItemSet id="1"><Slot name="Body Armour" itemId="1"/></ItemSet></Items>'
        .'</PathOfBuilding2>';

    $item = (new PobImport)->fromXml($xml)->items[0];

    expect($item->baseType)->toBe($base)
        ->and($item->name)->toBe($name);
})->with([
    'superior' => ['Superior Changeling Talisman', 'Changeling Talisman'],
    'exceptional' => ['Exceptional Ornate Plate', 'Ornate Plate'],
    'unknown base' => ['Superior Nonexistent Thing', 'Superior Nonexistent Thing'],
]);

it('parses socketed runes and strips mod source tags', function () {
    $build = importFixture(WITCH);

    $boots = collect($build->items)->firstWhere('slot', 'Boots');

    expect(collect($boots->runes)->pluck('name'))->toContain('Greater Adept Rune')
        ->and($boots->runes[0]['icon'])->toStartWith('/icons/poe2/')
        ->and($boots->runes[0]['levelRequirement'])->toBe(30)
        // "+12 to Dexterity" is the socketed rune's own granted stat (captured above in
        // runes[0].effects, "All Equipment: +12 to Dexterity"), not the boots' own mod -
        // it must not also appear in the item's own mod list.
        ->and($boots->runes[0]['effects'])->not->toBeEmpty()
        ->and($boots->mods)->each(fn ($mod) => $mod->not->toStartWith('{'))
        ->and($boots->mods)->not->toContain('+12 to Dexterity');
});

it('gives every equipped item a resolved icon', function () {
    $build = importFixture(WITCH);

    expect(collect($build->items)->every(fn ($item) => $item->icon !== null))->toBeTrue();
});

it('skips empty equipment slots', function () {
    $build = importFixture(MERCENARY);

    expect($build->items)->not->toBeEmpty()
        ->and(collect($build->items)->pluck('slot'))->not->toContain('Ring 3');
});

it('serialises a full snapshot (and its gems and items) to an array', function () {
    $data = importFixture(WITCH)->toArray();

    expect($data['className'])->toBe('Witch')
        ->and($data['level'])->toBe(80)
        ->and($data['ascendancy'])->toBe('Lich')
        ->and($data['passiveNodeCount'])->toBe(111)
        ->and($data['skillGroups'])->not->toBeEmpty()
        ->and($data['skillGroups'][0])->toBeArray()
        ->and($data['items'])->not->toBeEmpty()
        ->and($data['items'][0])->toHaveKeys(['slot', 'rarity', 'name', 'baseType']);
});

it('drops rune-granted stat lines from the item\'s own mods, keeping the item\'s implicit count in sync', function () {
    $build = importFixture(MONK_RUNEFORGED);

    $helmet = collect($build->items)->firstWhere('name', 'The Black Insignia');

    // The helmet's 4 raw "Implicits" lines are all {rune}-tagged stats granted by its
    // socketed runes (real PoB doesn't show these as the item's own mods either); once
    // they're excluded, this unique has none of its own implicit lines left.
    expect($helmet->mods)->not->toContain('+12 to Strength')
        ->and($helmet->mods)->not->toContain('+5% to all Elemental Resistances')
        ->and($helmet->mods)->not->toContain('2% increased Experience gain')
        ->and($helmet->implicitMods())->toBe([])
        ->and($helmet->explicitMods())->toContain('78% increased Evasion Rating')
        ->and(collect($helmet->runes)->pluck('name'))->toContain('Saqawal\'s Rune of Memory');
});

it('treats "Twice Corrupted" and "Sanctified" as item flags, not mod lines', function () {
    $build = importFixture(WARRIOR_TWICE_CORRUPTED);

    $nebuloch = collect($build->items)->firstWhere('name', 'Nebuloch');
    $shield = collect($build->items)->firstWhere('name', 'Gloom Ward');

    expect($nebuloch->mods)->not->toContain('Twice Corrupted')
        ->and($nebuloch->corrupted)->toBeTrue()
        ->and($shield->mods)->not->toContain('Sanctified');
});

it('splits item mods into implicit and explicit', function () {
    $belt = collect(importFixture(MERCENARY)->items)->firstWhere('slot', 'Belt');

    expect($belt->implicitMods())->not->toBeEmpty()
        ->and($belt->explicitMods())->not->toBeEmpty()
        ->and([...$belt->implicitMods(), ...$belt->explicitMods()])->toBe($belt->mods);
});

it('keeps the radius a tree-socketed jewel names, and leaves it out where it names none', function () {
    $xml = <<<'XML'
    <PathOfBuilding2>
        <Build level="1" className="Witch" ascendClassName="None" />
        <Tree activeSpec="1"><Spec classId="1" treeVersion="1_0" nodes="">
            <Sockets><Socket nodeId="42961" itemId="1" /><Socket nodeId="7960" itemId="2" /></Sockets>
        </Spec></Tree>
        <Skills />
        <Items>
            <Item id="1">Rarity: UNIQUE
            Against the Darkness
            Time-Lost Diamond
            Limited to: 1
            Radius: Very Large
            Implicits: 0
            Notable Passive Skills in Radius also grant 5% increased maximum Life</Item>
            <Item id="2">Rarity: RARE
            Oblivion Glisten
            Sapphire
            Implicits: 0
            12% increased Chaos Damage</Item>
        </Items>
    </PathOfBuilding2>
    XML;

    $jewels = (new PobImport)->import(base64_encode(gzcompress($xml)))->jewels;

    expect($jewels[42961]['radius'])->toBe('Very Large')
        ->and($jewels[42961]['mods'])->toBe(['Notable Passive Skills in Radius also grant 5% increased maximum Life'])
        ->and($jewels[7960])->not->toHaveKey('radius');
});
