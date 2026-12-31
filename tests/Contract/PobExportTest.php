<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Models\SharedTree;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\PobExportCode;
use App\Pob\PobImport;
use App\Pob\Validation\BuildValidator;
use App\Support\Markdown\RolledMods;
use App\Support\Planner\ItemLines;
use App\Support\Planner\PlanItemRules;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobExport\PobExport;
use App\Support\Planner\PobExport\PobExporter;
use App\Support\Planner\PobPlanMapper;
use App\Support\Planner\ShownItemLines;
use App\Tree\ClassCatalog;
use App\Tree\TreeSnapshot;
use Illuminate\Support\Str;

/** The plan an export code becomes, as the import endpoint makes it. */
function planOfCode(string $code): array
{
    $validity = app(BuildValidator::class)->validate($code);

    expect($validity->errors)->toBe([]);

    return PlanSchema::canonicalize(app()->make(PobPlanMapper::class)->map($validity->snapshot));
}

/** @return array<string, array{string}> codes of real builds of the live era, by name */
function realExports(): array
{
    return array_map(
        static fn (string $code): array => [$code],
        array_column(json_decode((string) file_get_contents(dirname(__DIR__).'/Fixtures/pob-loadouts/app-exports.json'), true), 'code', 'name'),
    );
}

/** A plan with every item's modifiers in one order: Path of Building lists prefixes first. */
function withSortedStats(array $plan): array
{
    foreach ($plan['sections'] as &$section) {
        foreach ($section['items']['slots'] as &$item) {
            usort($item['stats'], static fn (array $a, array $b): int => json_encode($a) <=> json_encode($b));
        }

        foreach ($section['tree']['allocation']['jewels'] as &$jewel) {
            sort($jewel['mods']);

            if (isset($jewel['item'])) {
                usort($jewel['item']['stats'], static fn (array $a, array $b): int => json_encode($a) <=> json_encode($b));
            }
        }
    }

    return $plan;
}

function exportedXml(string $code): SimpleXMLElement
{
    return new SimpleXMLElement((new PobImport)->decode($code));
}

/** A plan of the class with the changes to its single section. */
function singlePlan(array $section = [], ?string $class = 'Witch'): array
{
    $plan = PlanSchema::blank();
    $plan['mode'] = 'single';
    $plan['build'] = ['className' => $class, 'ascendId' => null];
    $plan['sections'][PlanSchema::SINGLE_KEY] = array_replace_recursive($plan['sections'][PlanSchema::SINGLE_KEY] ?? [], $section);

    return PlanSchema::canonicalize($plan);
}

function exportPlan(array $plan, string $title = '', ?string $phase = null): PobExport
{
    return app(PobExporter::class)->plan($title, $plan, $phase);
}

test('a real build imported, exported and imported again is the same plan', function (string $code) {
    $plan = planOfCode($code);
    $active = array_find_key($plan['sections'], static fn (array $section): bool => $section['gems']['characterLevel'] !== null);
    $again = planOfCode(exportPlan($plan, phase: (string) $active)->code);

    // Ids of phases and groups are the plan's own.
    expect(array_column($again['tabs'], 'label'))->toBe(array_column($plan['tabs'], 'label'))
        ->and($again['build'])->toBe($plan['build'])
        ->and(array_values(withSortedStats($again)['sections']))->toEqual(array_values(withSortedStats($plan)['sections']));
})->with(realExports());

test('phases become loadouts of their names, in their order', function () {
    $cases = array_column(json_decode((string) file_get_contents(__DIR__.'/../Fixtures/pob-loadouts/cases.json'), true), 'code', 'name');
    $plan = planOfCode($cases['same titles']);
    $again = planOfCode(exportPlan($plan, phase: $plan['tabs'][1]['id'])->code);
    $worn = static fn (array $section): ?string => $section['items']['slots']['ring1']['name'] ?? null;

    expect($again['mode'])->toBe('phases')
        ->and($again['tabs'])->toEqual($plan['tabs'])
        ->and(array_map($worn, $again['sections']))->toBe(array_map($worn, $plan['sections']));
});

test('Path of Building opens on the phase asked for, else on the last', function (?string $phase, string $opens) {
    $plan = PlanSchema::blank();
    $plan['build'] = ['className' => 'Witch', 'ascendId' => null];
    $plan['tabs'] = [['id' => 'act-1', 'label' => 'Act I', 'kind' => 'base'], ['id' => 'act-2', 'label' => 'Act II', 'kind' => 'base']];
    $xml = exportedXml(exportPlan(PlanSchema::canonicalize($plan), phase: $phase)->code);

    expect((string) $xml->Tree['activeSpec'])->toBe($opens)
        ->and((string) $xml->Items['activeItemSet'])->toBe($opens)
        ->and((string) $xml->Skills['activeSkillSet'])->toBe($opens);
})->with([['act-1', '1'], [null, '2'], ['gone', '2']]);

test('loadout titles stay distinct and carry no identifier of Path of Building', function () {
    $plan = PlanSchema::blank();
    $plan['build'] = ['className' => 'Witch', 'ascendId' => null];
    $plan['tabs'] = [
        ['id' => 'c-1', 'label' => 'Maps {1}', 'kind' => 'custom'],
        ['id' => 'c-2', 'label' => 'Maps {1}', 'kind' => 'custom'],
    ];
    $xml = exportedXml(exportPlan(PlanSchema::canonicalize($plan))->code);

    foreach ([$xml->Tree->Spec, $xml->Items->ItemSet, $xml->Skills->SkillSet] as $sets) {
        expect([(string) $sets[0]['title'], (string) $sets[1]['title']])->toBe(['Maps (1)', 'Maps (1) (2)']);
    }
});

test('every class goes by GGG\'s own number', function () {
    foreach (app(ClassCatalog::class)->classes() as $class) {
        $spec = exportedXml(exportPlan(singlePlan(class: $class['name']))->code)->Tree->Spec;

        expect((string) $spec['classInternalId'])->toBe((string) $class['integerId']);
    }

    expect((string) exportedXml(exportPlan(singlePlan(class: 'Druid'))->code)->Tree->Spec['classId'])->toBe('11');
});

test('a gem goes by the whole id of its item, wherever GGG keeps it', function () {
    $gems = [['type' => 'gem', 'id' => 'Metadata/Items/Gem/SkillGemParry'], ['type' => 'gem', 'id' => 'Metadata/items/Gems/SkillGemStaffUnleash'], ['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemIceNova']];
    $xml = exportedXml(exportPlan(singlePlan(['gems' => ['groups' => [['id' => 'g', 'gems' => $gems]]]]))->code);

    expect(array_map(static fn (SimpleXMLElement $gem): string => (string) $gem['gemId'], iterator_to_array($xml->Skills->SkillSet->Skill->Gem, false)))
        ->toBe(['Metadata/Items/Gem/SkillGemParry', 'Metadata/items/Gems/SkillGemStaffUnleash', 'Metadata/Items/Gems/SkillGemIceNova']);
});

test('texts without a place of their own go to the notes', function () {
    $plan = singlePlan([
        'items' => ['notes' => 'Get <life> & resistances', 'slots' => ['belt' => ['base' => ['type' => 'base', 'id' => 'Metadata/Items/Belts/FourBelt2'], 'priority' => 1]]],
        'gems' => ['notes' => 'Level Spark'],
    ]);
    $plan['description'] = "First line\nSecond line";
    $notes = (string) exportedXml(exportPlan($plan, 'My build')->code)->Notes;

    expect($notes)->toBe("My build\n\nFirst line\nSecond line\n\nItems:\nGet <life> & resistances\n\nGearing order:\n1. Belt: Linen Belt\n\nGems:\nLevel Spark");
});

test('a gem without a level gets the highest the character can use, and the author is told', function (?int $character, int $level) {
    $export = exportPlan(singlePlan(['gems' => [
        'characterLevel' => $character,
        'groups' => [['id' => 'g', 'gems' => [['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemIceNova']]]],
    ]]));

    expect((int) exportedXml($export->code)->Skills->SkillSet->Skill->Gem['level'])->toBe($level)
        ->and($export->leftOut)->toBe(['1 gem has no level in the plan; Path of Building gets the highest the character can use']);
})->with([[7, 3], [null, 20]]);

test('a gem no level of which the character can use yet gets its lowest', function () {
    $xml = exportedXml(exportPlan(singlePlan(['gems' => [
        'characterLevel' => 1,
        'groups' => [['id' => 'g', 'gems' => [['type' => 'gem', 'id' => 'Metadata/Items/Gem/SkillGemPinnacleOfPower']]]],
    ]]))->code);

    expect((int) $xml->Skills->SkillSet->Skill->Gem['level'])->toBe(20);
});

/** The export of a plan with one item, a normal one on the base. */
function exportOnBase(string $slot, string $base): PobExport
{
    return exportPlan(singlePlan(['items' => ['slots' => [$slot => ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => $base]]]]]));
}

test('an item says which base of its name it is on where there are more', function (string $slot, string $base, ?string $line) {
    $export = exportOnBase($slot, $base);
    preg_match('/^Base Type Id: .+$/m', (string) exportedXml($export->code)->Items->Item, $match);

    expect($match[0] ?? null)->toBe($line)
        ->and($export->leftOut)->toBe([])
        ->and(planOfCode($export->code)['sections'][PlanSchema::SINGLE_KEY]['items']['slots'][$slot]['stats'])->toBe([]);
})->with([
    ['body', 'Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium2', 'Base Type Id: Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium2'],
    ['body', 'Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium1', 'Base Type Id: Metadata/Items/Armours/BodyArmours/FourBodyStrDexInt3Verisium1'],
    ['boots', 'Metadata/Items/Armours/Boots/FourBootsDex4', 'Base Type Id: Metadata/Items/Armours/Boots/FourBootsDex4'],
    ['helmet', 'Metadata/Items/Armours/Helmets/FourHelmetStr1', null],
]);

test('a base of a shared name has its own implicits alone', function () {
    expect((string) exportedXml(exportOnBase('helmet', 'Metadata/Items/Armours/Helmets/FourHelmetDemigod')->code)->Items->Item)->toContain('Implicits: 0');
});

test('each base of a shared name comes back as itself', function () {
    $bases = array_filter(app(IconResolver::class)->basesNamed('Runeforged Shortsword'), app(IconResolver::class)->isBaseType(...));
    $again = array_map(static fn (string $base): string => planOfCode(exportOnBase('weapon1', $base)->code)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['weapon1']['base']['id'], $bases);

    expect($again)->toBe($bases)->and(count($bases))->toBeGreaterThan(1);
});

test('an item without a base is left out and named', function () {
    $export = exportPlan(singlePlan(['items' => ['slots' => ['helmet' => ['rarity' => 'rare', 'stats' => [['modId' => null, 'text' => '+10 to maximum Life', 'values' => [10]]]]]]]));

    expect($export->leftOut)->toBe(['Helmet: an item without a base'])
        ->and(count(exportedXml($export->code)->Items->Item))->toBe(0);
});

test('quest rewards go among the passives with the option picked', function () {
    // The Kabala Clan Relic, one of the Clan Relics' options.
    $spec = exportedXml(exportPlan(singlePlan(['tree' => ['questRewards' => [59392]]]))->code)->Tree->Spec;

    expect((string) $spec['nodes'])->toBe('22820')
        ->and((string) $spec->Overrides->VariantOverride['nodeId'])->toBe('22820')
        ->and((string) $spec->Overrides->VariantOverride['effectId'])->toBe('59392');
});

test('quest rewards of a tree come back from Path of Building with the option picked', function () {
    // Head of the Winter Wolf, which offers none, and the Kabala Clan Relic.
    $tree = ['className' => 'Witch', 'ascendId' => null, 'allocated' => [4, 16, 30], 'questRewards' => [34570, 59392], 'treeVersion' => '1_0'];

    $code = $this->postJson(route('tree.export'), $tree)->assertOk()->json('code');

    $this->postJson('/tree/allocation', ['code' => $code])->assertOk()
        ->assertJsonPath('allocated', [4, 16, 30])
        ->assertJsonPath('questRewards', [34570, 59392]);
});

test('text with control characters and markup stays valid XML', function () {
    $plan = singlePlan();
    $plan['description'] = "a\x08b </Notes> \u{1F525}";

    expect((string) exportedXml(exportPlan($plan)->code)->Notes)->toBe("ab </Notes> \u{1F525}");
});

test('a passive tree is exported without gear or gems', function () {
    $tree = TreeSnapshot::fromArray(['className' => 'Witch', 'ascendId' => 'Witch1', 'allocated' => [4, 16, 30], 'attributeChoices' => [4 => 'int'], 'weaponSets' => [16 => 2]]);
    $snapshot = (new PobImport)->import(app(PobExporter::class)->tree($tree)->code);

    expect($snapshot->passiveNodes)->toBe([4, 16, 30])
        ->and($snapshot->ascendancy)->toBe('Infernalist')
        ->and($snapshot->attributeNodes['int'])->toBe([4])
        ->and($snapshot->weaponSets)->toBe([16 => 2])
        ->and($snapshot->items)->toBe([])
        ->and($snapshot->skillGroups)->toBe([]);
});

test('a code is what the import decodes', function () {
    expect((new PobImport)->decode(PobExportCode::encode('<a>ř</a>')))->toBe('<a>ř</a>');
});

test('an unsaved plan is exported without a title, a class is needed', function () {
    $plan = singlePlan();

    $code = $this->postJson(route('planner.export'), $plan)->assertOk()->json('code');
    expect((string) exportedXml($code)->Build['className'])->toBe('Witch');

    $this->postJson(route('planner.export'), singlePlan(class: null))->assertInvalid(['build' => 'Pick a class']);
    expect(BuildPlan::count())->toBe(0);
});

test('a reader exports a saved build, one of an older era has no export', function () {
    $attributes = ['title' => 'Saved', 'schema_version' => PlanSchema::CURRENT_VERSION, 'data' => singlePlan()];
    BuildPlan::create(['slug' => 'pobExport001', 'edit_token' => Str::random(64), ...$attributes]);
    BuildPlan::create(['slug' => 'pobExport002', 'edit_token' => Str::random(64), ...$attributes, 'game_patch' => '4.4.3.1']);

    $code = $this->getJson(route('planner.pob', 'pobExport001'))->assertOk()->assertJsonPath('leftOut', [])->json('code');
    expect((string) exportedXml($code)->Notes)->toBe('Saved');

    $this->getJson(route('planner.pob', 'pobExport002'))->assertNotFound();
});

test('a tree is exported from the editor and by its slug', function () {
    $build = ['className' => 'Witch', 'ascendId' => 'Witch1', 'allocated' => [4, 16, 30], 'treeVersion' => '1_0'];
    $tree = SharedTree::create(['slug' => 'pobExport003', 'edit_token' => Str::random(64), 'build' => $build]);
    $old = SharedTree::create(['slug' => 'pobExport004', 'edit_token' => Str::random(64), 'build' => $build, 'game_patch' => '4.4.3.1']);

    $fromEditor = $this->postJson(route('tree.export'), $build)->assertOk()->json('code');

    expect($this->getJson(route('shared.pob', $tree))->assertOk()->json('code'))->toBe($fromEditor);
    $this->getJson(route('shared.pob', $old))->assertNotFound();
});

/** The levels an exported Screamcatcher grants its skills at. */
function screamcatcherLevels(array $item, array $groups = []): array
{
    $export = exportPlan(singlePlan([
        'items' => ['slots' => ['weapon1' => ['base' => ['type' => 'unique', 'id' => 'Screamcatcher'], 'itemLevel' => 82, ...$item]]],
        'gems' => ['groups' => $groups],
    ]));
    preg_match_all('/Grants Skill: Level (\d+) (.+)/', (string) exportedXml($export->code)->Items->Item, $lines);

    return array_combine($lines[2], array_map(intval(...), $lines[1]));
}

test('a skill an item grants keeps the level the plan has of it', function (array $item, array $groups, array $levels) {
    expect(screamcatcherLevels($item, $groups))->toEqual($levels);
})->with([
    'the item\'s own' => [
        ['grantedLevels' => ['Metadata/items/Gems/SkillGemStaffUnleash' => 19, 'Metadata/Items/Gems/SkillGemEternalScreams' => 17]],
        [['id' => 'g1', 'gems' => [['type' => 'gem', 'id' => 'Metadata/items/Gems/SkillGemStaffUnleash', 'level' => 12]]]],
        ['Unleash' => 19, 'Eternal Screams' => 17],
    ],
    'its gem\'s, where the item has none' => [
        [],
        [['id' => 'g1', 'gems' => [['type' => 'gem', 'id' => 'Metadata/items/Gems/SkillGemStaffUnleash', 'level' => 19]]]],
        ['Unleash' => 19, 'Eternal Screams' => 18],
    ],
    'the item level\'s over a gem\'s held to a lower character' => [
        [],
        [['id' => 'g1', 'gems' => [['type' => 'gem', 'id' => 'Metadata/items/Gems/SkillGemStaffUnleash', 'level' => 13]]]],
        ['Unleash' => 18, 'Eternal Screams' => 18],
    ],
    'the item level\'s, once the author changed it' => [
        ['itemLevel' => 40, 'grantedLevels' => []],
        [['id' => 'g1', 'gems' => [['type' => 'gem', 'id' => 'Metadata/items/Gems/SkillGemStaffUnleash', 'level' => 19]]]],
        ['Unleash' => 10, 'Eternal Screams' => 10],
    ],
    'the highest of its gem in two groups' => [
        [],
        [['id' => 'g1', 'gems' => [['type' => 'gem', 'id' => 'Metadata/items/Gems/SkillGemStaffUnleash', 'level' => 19]]], ['id' => 'g2', 'gems' => [['type' => 'gem', 'id' => 'Metadata/items/Gems/SkillGemStaffUnleash', 'level' => 12]]]],
        ['Unleash' => 19, 'Eternal Screams' => 18],
    ],
    'the item level\'s, where neither has one' => [[], [], ['Unleash' => 18, 'Eternal Screams' => 18]],
]);

it('keeps a line its Catalyst raised past every tier the same however often it is exported', function () {
    $item = "Rarity: RARE\nPain Loop\nStellar Amulet\nCrafted: true\nCatalyst: Sibilant\nCatalystQuality: 40\nItem Level: 82\nImplicits: 0\n{tags:resource,life}{prefix}+40 to maximum Life\n{tags:caster,gem}{suffix}{custom}+4 to Level of all Spell Skills\nSanctified";
    $xml = '<PathOfBuilding2><Build level="80" className="Witch" /><Tree activeSpec="1"><Spec classId="1" treeVersion="1_0" nodes="" /></Tree><Skills />'
        ."<Items activeItemSet=\"1\"><Item id=\"1\">{$item}</Item><ItemSet id=\"1\"><Slot name=\"Amulet\" itemId=\"1\" /></ItemSet></Items></PathOfBuilding2>";
    $plan = PlanSchema::canonicalize(app(PobPlanMapper::class)->map(app(PobImport::class)->fromXml($xml)));
    $lines = static fn (array $plan): array => array_column($plan['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['amulet']['stats'], 'text');
    $again = planOfCode(exportPlan($plan)->code);

    expect($lines($plan))->toContain('+5 to Level of all Spell Skills')
        ->and($lines($again))->toEqualCanonicalizing($lines($plan))
        ->and($lines(planOfCode(exportPlan($again)->code)))->toEqualCanonicalizing($lines($plan));
});

it('does not raise a line kept as text again where it fits the range of an affix by then', function () {
    $jewel = "Rarity: RARE\nOblivion Creed\nSapphire\nCrafted: true\nItem Level: 73\nImplicits: 0\n{suffix}58% increased Effect of Prefixes\n{tags:energy_shield,caster}{prefix}{desecrated}{custom}9% increased maximum Energy Shield";
    $xml = '<PathOfBuilding2><Build level="80" className="Witch" /><Tree activeSpec="1"><Spec classId="1" treeVersion="1_0" nodes="" /></Tree><Skills />'
        ."<Items activeItemSet=\"1\"><Item id=\"1\">{$jewel}</Item><ItemSet id=\"1\"><Slot name=\"Ring 1\" itemId=\"1\" /></ItemSet></Items></PathOfBuilding2>";
    $plan = PlanSchema::canonicalize(app(PobPlanMapper::class)->map(app(PobImport::class)->fromXml($xml)));
    $shown = static function (array $plan): array {
        $item = $plan['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['ring1'];

        return new ShownItemLines(app(IconResolver::class), app(ModCatalogue::class), new ItemLines(app(IconResolver::class), RolledMods::of([['ring1' => $item]], app(IconResolver::class))))->stats($item);
    };

    expect($shown($plan))->toContain('14% increased maximum Energy Shield')
        ->and($shown(planOfCode(exportPlan($plan)->code)))->toEqualCanonicalizing($shown($plan));
});

it('marks a Vaal modifier of a unique and keeps which one it is', function (array $explicits, array $exported, array $ids) {
    $body = implode("\n", ["Rarity: UNIQUE\nAtziri&apos;s Splendour\nSacrificial Regalia\nItem Level: 82\nImplicits: 0", ...$explicits, 'Corrupted']);
    $xml = '<PathOfBuilding2><Build level="80" className="Witch" /><Tree activeSpec="1"><Spec classId="1" treeVersion="1_0" nodes="" /></Tree><Skills />'
        ."<Items activeItemSet=\"1\"><Item id=\"1\">{$body}</Item><ItemSet id=\"1\"><Slot name=\"Body Armour\" itemId=\"1\" /></ItemSet></Items></PathOfBuilding2>";
    $plan = PlanSchema::canonicalize(app(PobPlanMapper::class)->map(app(PobImport::class)->fromXml($xml)));
    $export = exportPlan($plan);
    $code = html_entity_decode(app(PobImport::class)->decode($export->code));

    expect(array_values(array_filter(array_column($plan['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['body']['uniqueMods'], 'id'), static fn (string $id): bool => str_contains($id, 'UniqueMutated'))))->toBe($ids);

    foreach ($exported as $line) {
        expect($code)->toContain($line);
    }

    expect(planOfCode($export->code)['sections'])->toBe($plan['sections']);
})->with([
    'a range others share values with, a second one after an own modifier' => [
        ['{tags:mutatedunique_vaal}{range:0.705882}+(66-100) to maximum Energy Shield', '{range:0.66}(200-300)% increased Energy Shield', '{tags:mutatedunique_vaal}{range:0.8}(10-20)% increased Cost Efficiency'],
        ['{mutated}{range:0.705882}+(66-100) to maximum Energy Shield', '{mutated}{range:0.8}(10-20)% increased Cost Efficiency'],
        ['UniqueMutatedVaalAtziriSplendourEnergyShield1', 'UniqueMutatedVaalSkillCostEfficiency2'],
    ],
    'a roll of either sign' => [
        ['{range:0.66}(200-300)% increased Energy Shield', '{mutated}{range:0.75}(-30-30)% reduced Cost Efficiency'],
        ['{mutated}{range:0.25}(-30-30)% increased Cost Efficiency'],
        ['UniqueMutatedVaalSkillCostEfficiency1'],
    ],
    'a roll below zero of a word Path of Building does not turn around' => [
        ['{range:0.66}(200-300)% increased Energy Shield', '{mutated}{range:0.9}Leech Life (-25-25)% slower'],
        ['{mutated}{range:0.1}Leech Life (-25-25)% faster'],
        ['UniqueMutatedVaalIncreasedLifeLeechRate'],
    ],
    'without Vaal in its id' => [
        ['{range:0.66}(200-300)% increased Energy Shield', '{mutated}Unaffected by Bleeding'],
        ['{mutated}Unaffected by Bleeding'],
        ['UniqueMutatedUnaffectedByBleed1'],
    ],
    'a roll past its range' => [
        ['{range:0.66}(200-300)% increased Energy Shield', '{mutated}+900 to Armour'],
        ['{mutated}+900 to Armour'],
        ['UniqueMutatedVaalLocalPhysicalDamageReductionRating'],
    ],
]);

it('keeps the Vaal modifier of gloves worn as Fists of Stone, whose text does not say they are corrupted', function () {
    $twin = app(IconResolver::class)->vaalMods(true)['HandWrapsUniqueMutatedVaalBleedMagnitude'];
    $body = implode("\n", ['Rarity: UNIQUE', 'Snakebite', 'Fists of Stone', 'Item Level: 82', 'Implicits: 2', 'Has +3 to Evasion Rating per 2 player levels', 'Has +1 to maximum Energy Shield per 2 player levels', '+12% to Chaos Resistance', '+1% to Maximum Chaos Resistance', '{mutated}{range:0.5}'.$twin['stats'][0]]);
    $xml = '<PathOfBuilding2><Build level="80" className="Monk" /><Tree activeSpec="1"><Spec classId="1" treeVersion="1_0" nodes="" /></Tree><Skills />'
        ."<Items activeItemSet=\"1\"><Item id=\"1\">{$body}</Item><ItemSet id=\"1\"><Slot name=\"Gloves\" itemId=\"1\" /></ItemSet></Items></PathOfBuilding2>";
    $plan = PlanSchema::canonicalize(app(PobPlanMapper::class)->map(app(PobImport::class)->fromXml($xml)));
    $gloves = $plan['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['gloves'];

    expect($gloves['corrupted'])->toBeTrue()
        ->and(array_column($gloves['uniqueMods'], 'id'))->toContain('HandWrapsUniqueMutatedVaalBleedMagnitude')
        ->and(app(PlanItemRules::class)->errors('gloves', $gloves))->toBe([])
        ->and(planOfCode(exportPlan($plan)->code)['sections'])->toBe($plan['sections']);
});

it('writes a skill\'s weapon sets, source and minion', function () {
    $gem = ['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemArc', 'level' => 20];
    $plan = singlePlan([
        'gems' => ['groups' => [
            ['gems' => [[...$gem, 'minion' => ['id' => 'Metadata/Monsters/B', 'skill' => 2]]], 'weaponSets' => [1, 3]],
            ['gems' => [$gem], 'source' => ['type' => 'item', 'slot' => 'weapon1']],
            ['gems' => [$gem], 'source' => ['type' => 'item', 'slot' => 'helmet']],
            ['gems' => [$gem], 'source' => ['type' => 'tree', 'node' => 42]],
            ['gems' => [$gem], 'source' => ['type' => 'tree', 'node' => 43]],
            ['gems' => [$gem], 'source' => ['type' => 'attack', 'slot' => 'weapon1swap']],
        ]],
        'tree' => ['allocation' => ['allocated' => [42]]],
        'items' => ['slots' => ['weapon1' => ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => 'Metadata/Items/Weapons/OneHandWeapons/Wands/FourWand1']]]],
    ]);
    $plan['build']['beastCompanions'] = ['Metadata/Monsters/B'];
    $xml = exportedXml(exportPlan($plan)->code);
    $skills = array_map(static fn (SimpleXMLElement $skill): array => array_values(array_map(strval(...), [$skill['set1'], $skill['set2'], $skill['set3'], $skill['source'], $skill['slot']])), iterator_to_array($xml->Skills->SkillSet->Skill, false));

    expect($skills)->toBe([
        ['true', 'false', 'true', '', ''],
        ['true', 'true', 'true', 'Item:1:Withered Wand', 'Weapon 1'],
        // Nothing in the plan is the item, or the passive, any more.
        ['true', 'true', 'true', '', ''],
        ['true', 'true', 'true', 'Tree:42', ''],
        ['true', 'true', 'true', '', ''],
        ['true', 'true', 'true', 'Default Attack', 'Weapon 1 Swap'],
    ])
        ->and((string) $xml->Skills->SkillSet->Skill[0]->Gem['skillMinion'])->toBe('Metadata/Monsters/B')
        ->and((string) $xml->Skills->SkillSet->Skill[0]->Gem['skillMinionSkill'])->toBe('2')
        ->and((string) $xml->Build->BeastCompanion['id'])->toBe('Metadata/Monsters/B');
});

it('fills in the source of an older plan\'s skill only where it is certain', function () {
    $group = static fn (string $id): array => ['id' => $id, 'gems' => [['type' => 'gem', 'id' => $id]]];
    $upgraded = static fn (array $groups, array $slots): array => array_map(
        static fn (array $group): array => array_diff_key($group, ['id' => 1, 'gems' => 1]),
        PlanSchema::normalize(['mode' => 'single', 'sections' => [PlanSchema::SINGLE_KEY => ['gems' => ['groups' => $groups], 'items' => ['slots' => $slots]]]], 7)['sections'][PlanSchema::SINGLE_KEY]['gems']['groups'],
    );
    $skill = 'Metadata/Items/Gems/SkillGemChaosbolt';
    $wand = ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => 'Metadata/Items/Weapons/OneHandWeapons/Wands/FourWand1']];

    expect($upgraded([$group($skill)], ['weapon1swap' => $wand]))->toBe([['weaponSets' => [2], 'source' => ['type' => 'item', 'slot' => 'weapon1swap']]])
        // Two items grant it, two copies of it are there, nothing grants it, a gem may be one the player cut.
        ->and($upgraded([$group($skill)], ['weapon1swap' => $wand, 'weapon1' => $wand]))->toBe([[]])
        ->and($upgraded([$group($skill), $group($skill)], ['weapon1' => $wand]))->toBe([[], []])
        ->and($upgraded([$group($skill)], []))->toBe([[]])
        ->and($upgraded([$group('Metadata/Items/Gems/SkillGemArc')], ['weapon1' => [...$wand, 'grantedLevels' => ['Metadata/Items/Gems/SkillGemArc' => 5]]]))->toBe([[]]);
});

it('keeps the main skill group and the weapon set in hand', function () {
    $group = static fn (string $gem): array => ['gems' => [['type' => 'gem', 'id' => $gem]]];
    $plan = singlePlan(['gems' => ['groups' => [$group('Metadata/Items/Gems/SkillGemArc'), [...$group('Metadata/Items/Gems/SkillGemSpark'), 'main' => true]]], 'items' => ['weaponSet' => 2]]);
    $export = exportPlan($plan);
    $again = planOfCode($export->code)['sections'][PlanSchema::SINGLE_KEY];

    expect((string) exportedXml($export->code)->Build['mainSocketGroup'])->toBe('2')
        ->and(array_map(static fn (array $group): bool => $group['main'] ?? false, $again['gems']['groups']))->toBe([false, true])
        ->and($again['items']['weaponSet'])->toBe(2);
});

it('keeps the character\'s attributes, and makes none up', function () {
    $of = static fn (?array $attributes): array => planOfCode(exportPlan(singlePlan(['gems' => ['characterLevel' => 90, ...($attributes === null ? [] : ['attributes' => $attributes])]]))->code)['sections'][PlanSchema::SINGLE_KEY]['gems'];

    expect($of(['str' => 51, 'dex' => 168, 'int' => 0])['attributes'])->toBe(['str' => 51, 'dex' => 168, 'int' => 0])
        ->and($of(null))->not->toHaveKey('attributes');
});

it('keeps which skill of a group is the main one', function () {
    $gems = [['type' => 'gem', 'id' => 'Metadata/Items/Gem/SkillGemSpellslinger'], ['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemArc']];
    $groups = static fn (array $picked): array => array_map(
        static fn (array $group): array => array_intersect_key($group, ['mainSkill' => 1, 'calcsMainSkill' => 1]),
        planOfCode(exportPlan(singlePlan(['gems' => ['groups' => [['gems' => $gems, ...$picked]]]]))->code)['sections'][PlanSchema::SINGLE_KEY]['gems']['groups'],
    );

    expect($groups(['mainSkill' => 2, 'calcsMainSkill' => 3]))->toBe([['mainSkill' => 2, 'calcsMainSkill' => 3]])
        ->and($groups(['mainSkill' => 1]))->toBe([[]])
        ->and($groups([]))->toBe([[]]);
});

it('keeps the part picked of a skill, and which flasks and charms are off', function () {
    $flask = ['rarity' => 'normal', 'base' => ['type' => 'base', 'id' => 'Metadata/Items/Flasks/FourFlaskLife1']];
    $plan = singlePlan([
        'gems' => ['groups' => [['gems' => [['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemArc', 'level' => 20, 'parts' => ['ArcPlayer' => 2], 'calcsParts' => ['ArcPlayer' => 1]]]]]],
        'items' => ['slots' => ['flask1' => $flask, 'flask2' => $flask], 'offSlots' => ['flask2', 'helmet']],
    ]);
    $again = planOfCode(exportPlan($plan)->code)['sections'][PlanSchema::SINGLE_KEY];

    expect($again['gems']['groups'][0]['gems'][0])->toMatchArray(['parts' => ['ArcPlayer' => 2], 'calcsParts' => ['ArcPlayer' => 1]])
        ->and($again['items']['offSlots'])->toBe(['flask2'])
        ->and($plan['sections'][PlanSchema::SINGLE_KEY]['items']['offSlots'])->toBe(['flask2']);
});

it('keeps the level of a skill a modifier grants', function (string $mod, string $gem) {
    $item = ['rarity' => 'rare', 'base' => ['type' => 'base', 'id' => 'Metadata/Items/Amulets/FourAmulet8'], 'name' => 'Rift Beads', 'grantedLevels' => [$gem => 18], 'stats' => [['modId' => null, 'text' => $mod, 'fractured' => true]]];
    $again = planOfCode(exportPlan(singlePlan(['items' => ['slots' => ['amulet' => $item]]]))->code)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']['amulet'];

    expect($again['grantedLevels'])->toBe([$gem => 18])
        ->and(array_column($again['stats'], 'text'))->toBe([$mod]);
})->with([
    ['Grants Skill: Impurity', 'Metadata/Items/Gems/SkillGemImpurity'],
    ['Trigger Blood Pool when your Sand Disks expire', 'Metadata/Items/Gems/SkillGemTriggeredSandDiskBloodGround'],
]);

/** An item of an export in the slot, in the code the plan is exported to and in the plan that code becomes. */
function reexported(string $slot, string $text, string $more = ''): array
{
    $xml = "<PathOfBuilding2><Build level=\"90\" className=\"Witch\" ascendClassName=\"None\" /><Tree activeSpec=\"1\"><Spec classId=\"1\" nodes=\"\" /></Tree><Skills /><Items activeItemSet=\"1\"><Item id=\"1\">{$text}</Item>{$more}<ItemSet id=\"1\"><Slot name=\"{$slot}\" itemId=\"1\" /><Slot name=\"{$slot} Jewel Socket 1\" itemId=\"2\" /></ItemSet></Items></PathOfBuilding2>";
    $plan = PlanSchema::canonicalize(app()->make(PobPlanMapper::class)->map((new PobImport)->fromXml($xml)));
    $code = exportPlan($plan)->code;

    return [
        'item' => current($plan['sections'][PlanSchema::SINGLE_KEY]['items']['slots']),
        'again' => current(planOfCode($code)['sections'][PlanSchema::SINGLE_KEY]['items']['slots']),
        'texts' => array_map(static fn (SimpleXMLElement $item): string => (string) $item, iterator_to_array(exportedXml($code)->Items->Item, false)),
    ];
}

it('keeps the base runeforging turned a unique\'s own into', function () {
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Helmet', "Rarity: UNIQUE\nConstricting Command\nRunemastered Viper Cap\nEvasion: 167\nQuality: 20\nImplicits: 0\n+114 to maximum Life");

    expect($item['runeforgedBase'])->toBe('Metadata/Items/Armours/Helmets/FourHelmetDex6VerisiumUnique1')
        ->and($again)->toBe($item)
        ->and($texts[0])->toContain("Constricting Command\nRunemastered Viper Cap");
});

it('has the line of a runeforged unique\'s base among its implicits', function () {
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Weapon 2', "Rarity: UNIQUE\nSvalinn\nRunemastered Crucible Tower Shield\nImplicits: 2\nGrants Skill: Raise Shield\nRecover 21 Runic Ward when you Block\n228% increased Armour");

    expect($texts[0])->toMatch('/Implicits: 2\nRecover 21 Runic Ward when you Block\nGrants Skill: Raise Shield\n/')
        ->and(substr_count($texts[0], 'Recover 21'))->toBe(1)
        ->and(array_column($item['uniqueMods'], 'values', 'id'))->toHaveKey('SvalinnVerisiumImplicitRunicWardOnBlock1', [21])
        ->and($again['stats'])->toBe($item['stats']);
});

it('marks a jewel\'s modifiers past what Path of Building crafts one with', function () {
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Belt', "Rarity: RARE\nGale Scar\nSapphire\nImplicits: 0\n17% increased Critical Damage Bonus\n26% increased Freeze Threshold\n6% of Damage is taken from Mana before Life\nCorrupted");

    expect(array_filter(array_column($item['stats'], 'modId')))->toHaveCount(3)
        ->and($again['stats'])->toBe($item['stats'])
        ->and(preg_match_all('/^Suffix: /m', $texts[0]))->toBe(2)
        ->and(preg_match_all('/\{custom\}/', $texts[0]))->toBe(1);
});

it('keeps an item and a jewel in it corrupted a second time', function () {
    $jewel = "<Item id=\"2\">Rarity: MAGIC\nSapphire\nImplicits: 0\n{prefix}12% increased Spell Damage\nTwice Corrupted</Item>";
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Body Armour', "Rarity: UNIQUE\nTabula Rasa\nGarment\nSockets: J J J J J J\nImplicits: 0\nTwice Corrupted", $jewel);

    expect($item)->toMatchArray(['corrupted' => true, 'twiceCorrupted' => true])
        ->and($item['jewels'][0])->toMatchArray(['corrupted' => true, 'twiceCorrupted' => true])
        ->and($again)->toBe($item)
        ->and(preg_match_all('/^Twice Corrupted$/m', implode("\n", $texts)))->toBe(2);
});

it('keeps the name and the item level of a jewel in an item', function () {
    $jewel = "<Item id=\"2\">Rarity: RARE\nGale Scar\nSapphire\nItem Level: 71\nImplicits: 0\n{prefix}12% increased Spell Damage</Item>";
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Body Armour', "Rarity: UNIQUE\nTabula Rasa\nGarment\nSockets: J J J J J J\nImplicits: 0", $jewel);

    expect($item['jewels'][0])->toMatchArray(['name' => 'Gale Scar', 'itemLevel' => 71])
        ->and($again['jewels'])->toBe($item['jewels'])
        ->and(implode("\n", $texts))->toContain("Gale Scar\nSapphire")->toContain('Item Level: 71');
});

it('leaves the line of a unique\'s sockets where the plan has none', function () {
    expect(reexported('Helmet', "Rarity: UNIQUE\nThe Bringer of Rain\nDecorated Helm\nImplicits: 0\n799% increased Armour and Evasion")['texts'][0])->toContain('Has 4 Augment Sockets');
});

it('says what grants a skill the author added to an item\'s', function () {
    $plan = singlePlan([
        'items' => ['slots' => ['belt' => ['rarity' => 'unique', 'base' => ['type' => 'unique', 'id' => 'Brynabas'], 'picks' => ['group1' => '2']]]],
        'gems' => ['groups' => [['gems' => [['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemByrnabasTornadoCold', 'level' => 15]]]]],
    ]);
    $skill = exportedXml(exportPlan($plan)->code)->Skills->SkillSet->Skill;

    expect((string) $skill['source'])->toStartWith('Item:')->toContain('Byrnabas')
        ->and((string) $skill['slot'])->toBe('Belt');
});

it('says which passive grants a skill only for a draft from before plans kept it', function (?int $version, string $source) {
    $plan = singlePlan(['tree' => ['allocation' => ['allocated' => [26282]]], 'gems' => ['groups' => [['gems' => [['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemExsanguinate']]]]]]);
    $plan['build']['ascendId'] = 'Blood Mage';

    $code = $this->postJson(route('planner.export'), ['title' => 'Mine', ...$plan, ...array_filter(['schemaVersion' => $version])])->assertOk()->json('code');

    expect((string) exportedXml($code)->Skills->SkillSet->Skill['source'])->toBe($source);
})->with([
    'an older draft' => [7, 'Tree:26282'],
    'a plan of this version' => [null, ''],
]);

it('writes a granted skill\'s line once where it is among the item\'s own', function () {
    $amulet = "Rarity: RARE\nRift Beads\nStellar Amulet\nImplicits: 0\n+40 to maximum Life\nGrants Skill: Level 18 Impurity";
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Amulet', $amulet);

    expect(substr_count($texts[0], 'Grants Skill: Level 18 Impurity'))->toBe(1)
        ->and($again['stats'])->toBe($item['stats'])
        ->and($again['grantedLevels'])->toBe(['Metadata/Items/Gems/SkillGemImpurity' => 18]);
});

it('knows a Bloodforged modifier by its fractured line, and Path of Building gets it as its own custom one', function () {
    $boots = static fn (string $marks): string => "Rarity: RARE\nPain Road\nVelour Shoes\nItem Level: 82\nImplicits: 0\n{tags:conquerors_ezomyte_mod,elemental,cold,ailment}{suffix}{$marks}{custom}Immune to Chill";
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Boots', $boots('{fractured}'));

    expect($item['stats'][0])->toMatchArray(['modId' => 'ConquerorsBootsImmuneToChill1', 'fractured' => true])
        ->and($again['stats'])->toBe($item['stats'])
        ->and($texts[0])->toContain('{suffix}{fractured}{custom}Immune to Chill')
        ->not->toContain('Suffix: ')
        ->and(reexported('Boots', $boots(''))['item']['stats'][0]['modId'])->toBeNull();
});

it('exports the attribute an author picked over the option imported', function () {
    $plan = singlePlan(['tree' => ['allocation' => ['allocated' => [2582, 12890], 'attributeChoices' => [2582 => 'str']], 'attributeOptions' => [2582 => 'Damage', 12890 => 'Damage']]]);
    $override = exportedXml(exportPlan($plan)->code)->Tree->Spec->Overrides->AttributeOverride;

    expect((string) $override['strNodes'])->toBe('2582')
        ->and(array_map(static fn (SimpleXMLElement $other): string => (string) $other['id'], iterator_to_array($override->other, false)))->toBe(['12890']);
});

it('gives the lines of an item no tags where Path of Building had none', function () {
    $ring = "Rarity: RARE\nPain Loop\nSapphire Ring\nImplicits: 1\n+25% to Cold Resistance\n+40 to maximum Life";
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Ring 1', $ring);

    expect($item['untagged'])->toBeTrue()
        ->and($again)->toBe($item)
        ->and($texts[0])->not->toContain('{tags:');

    ['item' => $raised, 'again' => $raisedAgain, 'texts' => $raisedTexts] = reexported('Belt', "Rarity: RARE\nViper Cord\nUtility Belt\nItem Level: 82\nImplicits: 0\n+52% to Cold Resistance\n{crafted}29% increased Explicit Resistance Modifier magnitudes");

    expect($raised['stats'][0]['values'])->toBe([41])
        ->and($raisedAgain['stats'])->toBe($raised['stats'])
        ->and($raisedTexts[0])->toContain('+52% to Cold Resistance')->not->toContain('Crafted: true');

    $tagged = reexported('Ring 1', str_replace('+40', '{tags:resource,life}+40', $ring));

    expect($tagged['item'])->not->toHaveKey('untagged')
        ->and($tagged['texts'][0])->toContain('{tags:resource,life}');
});

it('counts an implicit of two lines as two', function () {
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Weapon 1', "Rarity: RARE\nSkull Etcher\nBloodletting Dagger\nImplicits: 2\nAmbushing Hits with this Weapon inflict Corrupted Blood on\nHit equal to 35% of Damage dealt\n+18 to Accuracy Rating");

    expect($texts[0])->toContain('Implicits: 2')
        ->and($again)->toBe($item);
});

it('keeps the tags of a line the data has no modifier for', function () {
    $tags = '{tags:conquerors_ezomyte_mod,elemental,cold,ailment}';
    $text = static fn (string $line): array => reexported('Ring 1', "Rarity: RARE\nPain Loop\nSapphire Ring\nImplicits: 1\n+25% to Cold Resistance\n{$line}");
    ['item' => $item, 'again' => $again, 'texts' => $texts] = $text("{$tags}{suffix}{custom}Line of a Conqueror");

    expect($item['stats'][0])->toMatchArray(['modId' => null, 'tags' => ['conquerors_ezomyte_mod', 'elemental', 'cold', 'ailment']])
        ->and($again)->toBe($item)
        ->and($texts[0])->toContain("{$tags}Line of a Conqueror")
        ->and($text('Line of a Conqueror')['item']['stats'][0])->not->toHaveKey('tags')
        ->and($text("{$tags}+30% to Fire Resistance")['item']['stats'][0])->not->toHaveKey('tags');
});

it('has the sockets of a unique as sockets alone', function () {
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Helmet', "Rarity: UNIQUE\nThe Bringer of Rain\nDecorated Helm\nSockets: S S S S\nRune: Rune of Foundations\nRune: None\nRune: None\nRune: None\nImplicits: 0\n799% increased Armour and Evasion");

    expect($texts[0])->toContain('Sockets: S S S S')->not->toContain('Augment Sockets')
        ->and($item['sockets'])->toBe([['type' => 'rune', 'id' => 'Metadata/Items/SoulCores/RuneOfTheAncients20'], null, null, null])
        ->and($again['sockets'])->toBe($item['sockets']);
});

it('keeps the skill of a unique that has one of several', function (string $slot, string $unique, string $base, string $skill, string $gem) {
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported($slot, "Rarity: UNIQUE\n{$unique}\n{$base}\nItem Level: 80\nImplicits: 0\nGrants Skill: Level 15 {$skill}".($unique === 'Byrnabas' ? "\n+33% to Cold Resistance\nCannot be Chilled" : ''));

    expect($item['grantedLevels'])->toBe([$gem => 15])
        ->and($again['grantedLevels'][$gem])->toBe(15)
        ->and($again['picks']['group1'])->toBe($item['picks']['group1'])
        ->and($texts[0])->toContain("Grants Skill: Level 15 {$skill}");
})->with([
    'by its option' => ['Weapon 1', 'The Unborn Lich', 'Ravenous Staff', 'His Scattering Calamity', 'Metadata/Items/Gems/SkillGemScatteringCalamity'],
    'two gems of one name' => ['Belt', 'Byrnabas', 'Wide Belt', 'Storm Caster', 'Metadata/Items/Gems/SkillGemByrnabasTornadoCold'],
]);

it('reads the lines of a unique\'s modifier the game has changed some numbers of', function () {
    $lines = [
        'Non-Channelling Spells cost an additional 7% of your maximum Life',
        'Non-Channelling Skills have 1% increased Spell Critical Hit Chance per 100 maximum Life',
        'Non-Channelling Skills deal 8% increased Spell Damage per 100 maximum Life',
    ];
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Weapon 2', "Rarity: UNIQUE\nRathpith Globe\nSacred Focus\nImplicits: 0\n+81 to maximum Life\n".implode("\n", $lines));

    expect($item['stats'])->toBe([])
        ->and($again)->toBe($item)
        ->and(preg_match_all('/Non-Channelling .*$/m', $texts[0], $matches))->toBe(3)
        ->and($matches[0])->toBe($lines);
});

it('keeps the Catalyst of a jewel in an item', function () {
    $jewel = "<Item id=\"2\">Rarity: MAGIC\nSapphire\nCatalyst: Sibilant\nCatalystQuality: 20\nImplicits: 0\n{tags:caster_damage,damage,caster}{prefix}{range:1}(8-12)% increased Spell Damage</Item>";
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Body Armour', "Rarity: UNIQUE\nTabula Rasa\nGarment\nSockets: J J J J J J\nImplicits: 0", $jewel);

    expect($item['jewels'][0])->toMatchArray(['quality' => 20])->toHaveKey('qualityType')
        ->and($again['jewels'])->toBe($item['jewels'])
        ->and(implode("\n", $texts))->toContain("Catalyst: Sibilant\nCatalystQuality: 20");
});

it('names a gem as Path of Building does, and knows it by either name', function () {
    $code = exportPlan(singlePlan(['gems' => ['groups' => [['gems' => [['type' => 'gem', 'id' => 'Metadata/Items/Gems/SkillGemArc'], ['type' => 'gem', 'id' => 'Metadata/Items/Gems/SupportGemOisinsOath']]]]]]))->code;

    expect((string) exportedXml($code)->Skills->SkillSet->Skill->Gem[1]['nameSpec'])->toBe("Oisin's Oath")
        ->and(app(IconResolver::class)->skillGemKey("Oisin's Oath"))->toBe('Metadata/Items/Gems/SupportGemOisinsOath')
        ->and(app(IconResolver::class)->skillGemKey("Oisín's Oath"))->toBe('Metadata/Items/Gems/SupportGemOisinsOath');
});

it('names a rune as Path of Building does, without diacritics', function () {
    ['item' => $item, 'again' => $again, 'texts' => $texts] = reexported('Weapon 1', "Rarity: NORMAL\nFlanged Mace\nSockets: S\nRune: Legacy of Mjölner\nImplicits: 0");

    expect($item['sockets'])->toBe([['type' => 'rune', 'id' => 'Metadata/Items/SoulCores/RuneOlrothsLegacyMjölner']])
        ->and($again['sockets'])->toBe($item['sockets'])
        ->and($texts[0])->toContain('Rune: Legacy of Mjolner');
});

it('keeps the roll of a unique\'s line Path of Building has as text', function () {
    ['item' => $item, 'again' => $again] = reexported('Boots', "Rarity: UNIQUE\nThunderstep\nStudded Boots\nImplicits: 0\n{range:0.6}(15-25)% increased Movement Speed\n{range:1}+(10-15) to Dexterity");

    expect($item['stats'])->toBe([])
        ->and(array_column($item['uniqueMods'], 'values', 'id'))->toHaveKey('UniqueDexterity50', [15])
        ->and($again['stats'])->toBe([])
        ->and($again['uniqueMods'])->toBe($item['uniqueMods'])
        ->and($again['absentLines'])->toBe($item['absentLines']);
});

it('keeps each number of a unique\'s line of an older version in its place', function () {
    $line = 'Gain Redblade Ferocity for 7 seconds when your Warcry counts at least 17 Power';
    ['texts' => $texts] = reexported('Weapon 2', "Rarity: UNIQUE\nRedblade Banner\nHeraldric Tower Shield\nImplicits: 0\n20% increased Block chance\n{$line}");

    expect($texts[0])->toContain($line);
});

it('gives back what the Config tab of the export had', function () {
    $config = '<Config activeConfigSet="2"><ConfigSet id="1" title="Other"/><ConfigSet id="2" title="Boss"><Input name="conditionMoving" boolean="true"/><Input name="useFrenzyCharges" boolean="false"/><Input name="multiplierRage" number="30"/><Input name="enemyIsBoss" string="Pinnacle"/><Placeholder name="enemyLevel" number="84.5"/><CustomModifierBlock title="Mine" enabled="false">10% increased Damage
+5 to Strength</CustomModifierBlock></ConfigSet></Config>';
    $snapshot = (new PobImport)->fromXml("<PathOfBuilding2><Build level=\"90\" className=\"Witch\" ascendClassName=\"None\" />{$config}<Tree activeSpec=\"1\"><Spec classId=\"1\" nodes=\"\" /></Tree><Skills /><Items /></PathOfBuilding2>");
    $plan = PlanSchema::canonicalize(app()->make(PobPlanMapper::class)->map($snapshot));
    $code = exportPlan($plan)->code;

    expect($plan['sections'][PlanSchema::SINGLE_KEY]['config'])->toBe([
        'inputs' => ['conditionMoving' => true, 'useFrenzyCharges' => false, 'multiplierRage' => 30, 'enemyIsBoss' => 'Pinnacle'],
        'placeholders' => ['enemyLevel' => 84.5],
        'modifiers' => [['title' => 'Mine', 'enabled' => false, 'text' => "10% increased Damage\n+5 to Strength"]],
    ])
        ->and(planOfCode($code)['sections'][PlanSchema::SINGLE_KEY]['config'])->toBe($plan['sections'][PlanSchema::SINGLE_KEY]['config'])
        ->and($snapshot->notImported())->toBe(['Config set "Other": no imported tree belongs to it']);
});

it('gives each loadout its own config set only where they differ', function (array $second, array $titles) {
    $config = static fn (int $rage): array => ['inputs' => ['multiplierRage' => $rage], 'placeholders' => [], 'modifiers' => []];
    $plan = PlanSchema::blank();
    $plan['build'] = ['className' => 'Witch', 'ascendId' => null];
    $plan['tabs'] = [['id' => 'act-1', 'label' => 'Act I', 'kind' => 'base'], ['id' => 'act-2', 'label' => 'Act II', 'kind' => 'base']];
    $plan['sections'] = ['act-1' => ['config' => $config(10)], 'act-2' => ['config' => $config(...$second)]];
    $xml = exportedXml(exportPlan(PlanSchema::canonicalize($plan))->code);

    expect(array_map(static fn (SimpleXMLElement $set): string => "{$set['title']} {$set->Input['number']}", iterator_to_array($xml->Config->ConfigSet, false)))->toBe($titles)
        ->and((int) $xml->Config['activeConfigSet'])->toBe(count($titles));
})->with([
    'the same' => [[10], ['Default 10']],
    'different' => [[20], ['Act I 10', 'Act II 20']],
]);

it('keeps the items, runes and attribute options the planner does not draw', function () {
    $xml = '<PathOfBuilding2><Build level="90" className="Monk" ascendClassName="None" /><Tree activeSpec="1"><Spec treeVersion="1_0" classId="1" nodes="2582"><Overrides><AttributeOverride strNodes=""><other id="2582" dn="Damage"/></AttributeOverride></Overrides></Spec></Tree><Skills /><Items activeItemSet="1">'
        ."<Item id=\"1\">Rarity: NORMAL\nCaster Arm\nImplicits: 1\n8% increased Cast Speed</Item><Item id=\"2\">Rarity: MAGIC\nProspero's Coin - Sunder my Enemies\nImplicits: 0\n25% increased Attack Damage</Item><Item id=\"3\">Rarity: NORMAL\nSilver Charm\nImplicits: 0</Item>"
        .'<ItemSet id="1"><Slot name="Arm 2" itemId="1"/><Slot name="Prospero\'s Coin 1" itemId="2"/><Slot name="Charm 5" itemId="3"/><RuneSlot slotName="Helmet Rune #1" runeName="None"/><RuneSlot slotName="Body Armour Rune #2" runeName="Perfect Body Rune"/></ItemSet></Items></PathOfBuilding2>';
    $mapper = app()->make(PobPlanMapper::class);
    $section = PlanSchema::canonicalize($mapper->map((new PobImport)->fromXml($xml)))['sections'][PlanSchema::SINGLE_KEY];
    $again = planOfCode(exportPlan(PlanSchema::canonicalize($mapper->map((new PobImport)->fromXml($xml))))->code)['sections'][PlanSchema::SINGLE_KEY];

    expect(array_keys($section['items']['slots']))->toBe(['charm5', 'arm2', 'coin1'])
        ->and($section['items']['offSlots'])->toBe(['charm5'])
        ->and($section['items']['bodyRunes'])->toBe([null, null, ['type' => 'rune', 'id' => 'Metadata/Items/SoulCores/RuneLifePerfect'], null, null])
        ->and($section['tree']['allocation']['variantChoices'])->toBe([2582 => 46793])
        ->and($section['tree'])->not->toHaveKey('attributeOptions')
        ->and($mapper->droppedMods())->toBe([])
        ->and($again['items']['slots']['arm2'])->toBe($section['items']['slots']['arm2'])
        ->and($again['items']['slots']['coin1'])->toBe($section['items']['slots']['coin1'])
        ->and(array_intersect_key($again['items'], ['offSlots' => 1, 'bodyRunes' => 1]))->toBe(array_intersect_key($section['items'], ['offSlots' => 1, 'bodyRunes' => 1]))
        ->and($again['tree'])->toBe($section['tree']);

    foreach ($section['items']['slots'] as $slot => $item) {
        expect(app(PlanItemRules::class)->errors($slot, $item))->toBe([]);
    }
});

test('a passive tree brings the options of its attribute passives to Path of Building and back', function () {
    $tree = TreeSnapshot::fromArray(['className' => 'Ranger', 'ascendId' => 'Ranger3', 'allocated' => [46454, 2582, 12890], 'attributeChoices' => [12890 => 'dex'], 'variantChoices' => [2582 => 5375]]);
    $code = app(PobExporter::class)->tree($tree)->code;
    $overrides = exportedXml($code)->Tree->Spec->Overrides;

    expect((string) $overrides->AttributeOverride->other['dn'])->toBe('Cost Efficiency')
        ->and($overrides->VariantOverride)->toHaveCount(0);

    $this->postJson(route('tree.allocation'), ['code' => $code])
        ->assertSuccessful()
        ->assertJsonPath('variantChoices', [2582 => 5375])
        ->assertJsonPath('attributeChoices', [12890 => 'dex']);
});

it('leaves out the option of an attribute passive no longer allocated', function () {
    $xml = exportedXml(exportPlan(singlePlan(['tree' => ['allocation' => ['allocated' => [2]], 'attributeOptions' => [1 => 'Damage', 2 => 'Defences']]]))->code);

    expect(array_map(static fn (SimpleXMLElement $other): string => "{$other['id']} {$other['dn']}", iterator_to_array($xml->Tree->Spec->Overrides->AttributeOverride->other, false)))->toBe(['2 Defences']);
});

it('keeps the jewel of a unique on a Bejewelled base', function () {
    ['item' => $item, 'again' => $again] = reexported('Weapon 1', "Rarity: UNIQUE\nOro's Sacrifice\nTwilight Longsword\nSockets: J\nImplicits: 1\nBejewelled", "<Item id=\"2\">Rarity: MAGIC\nRuby\nImplicits: 0\n10% increased Fire Damage</Item>");

    expect($item['jewels'][0]['base']['id'])->toBe('Metadata/Items/Jewels/JewelStr')->and($again['jewels'])->toBe($item['jewels']);
});
