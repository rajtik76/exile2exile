<?php

declare(strict_types=1);

use App\Models\BuildPlan;
use App\Models\SharedTree;
use App\Pob\PobExportCode;
use App\Pob\PobImport;
use App\Pob\Validation\BuildValidator;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobExport\PobExport;
use App\Support\Planner\PobExport\PobExporter;
use App\Support\Planner\PobPlanMapper;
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
    $gems = [['type' => 'gem', 'id' => 'SkillGemParry'], ['type' => 'gem', 'id' => 'SkillGemStaffUnleash'], ['type' => 'gem', 'id' => 'SkillGemIceNova']];
    $xml = exportedXml(exportPlan(singlePlan(['gems' => ['groups' => [['id' => 'g', 'gems' => $gems]]]]))->code);

    expect(array_map(static fn (SimpleXMLElement $gem): string => (string) $gem['gemId'], iterator_to_array($xml->Skills->SkillSet->Skill->Gem, false)))
        ->toBe(['Metadata/Items/Gem/SkillGemParry', 'Metadata/items/Gems/SkillGemStaffUnleash', 'Metadata/Items/Gems/SkillGemIceNova']);
});

test('texts without a place of their own go to the notes', function () {
    $plan = singlePlan([
        'items' => ['notes' => 'Get <life> & resistances', 'slots' => ['belt' => ['base' => ['type' => 'base', 'id' => 'Linen Belt'], 'priority' => 1]]],
        'gems' => ['notes' => 'Level Spark'],
    ]);
    $plan['description'] = "First line\nSecond line";
    $notes = (string) exportedXml(exportPlan($plan, 'My build')->code)->Notes;

    expect($notes)->toBe("My build\n\nFirst line\nSecond line\n\nItems:\nGet <life> & resistances\n\nGearing order:\n1. Belt: Linen Belt\n\nGems:\nLevel Spark");
});

test('a gem without a level gets the highest the character can use, and the author is told', function (?int $character, int $level) {
    $export = exportPlan(singlePlan(['gems' => [
        'characterLevel' => $character,
        'groups' => [['id' => 'g', 'gems' => [['type' => 'gem', 'id' => 'SkillGemIceNova']]]],
    ]]));

    expect((int) exportedXml($export->code)->Skills->SkillSet->Skill->Gem['level'])->toBe($level)
        ->and($export->leftOut)->toBe(['1 gem has no level in the plan; Path of Building gets the highest the character can use']);
})->with([[7, 3], [null, 20]]);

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
