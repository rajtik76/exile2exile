<?php

declare(strict_types=1);

use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\Loadout;
use App\Pob\Decoding\BuildDecoder;
use App\Pob\PobImport;
use App\Pob\Reference\BuildReference;
use App\Pob\Validation\BuildValidator;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PlanTabs;
use App\Support\Planner\PobPlanMapper;

beforeEach(fn () => fakeClassCatalog());

/** An item set wearing one named ring, so a test can tell the sets apart. */
function ringSet(int $id, ?string $title, int $itemId): string
{
    $title = $title === null ? '' : " title=\"{$title}\"";

    return "<ItemSet id=\"{$id}\"{$title}><Slot name=\"Ring 1\" itemId=\"{$itemId}\"/></ItemSet>";
}

function treeSpec(?string $title, string $nodes = '1', string $class = '1', string $ascendancy = 'Witch3'): string
{
    $title = $title === null ? '' : " title=\"{$title}\"";

    return "<Spec{$title} classInternalId=\"{$class}\" ascendancyInternalId=\"{$ascendancy}\" treeVersion=\"0_5\" nodes=\"{$nodes}\"/>";
}

/** @param  list<string>  $skillTitles */
function loadoutsExport(string $specs, string $itemSets, array $skillTitles = ['Default'], int $activeSpec = 1, int $activeItemSet = 1, string $ascendancy = 'Lich'): string
{
    $items = implode('', array_map(
        static fn (int $id): string => "<Item id=\"{$id}\">Rarity: RARE\nRing {$id}\nIron Ring\nImplicits: 0\n+15 to Strength</Item>",
        range(1, 3),
    ));
    $skillSets = implode('', array_map(
        static fn (string $title, int $index): string => '<SkillSet id="'.($index + 1)."\" title=\"{$title}\"/>",
        $skillTitles,
        array_keys($skillTitles),
    ));

    return '<?xml version="1.0"?><PathOfBuilding2>'
        ."<Build level=\"90\" className=\"Witch\" ascendClassName=\"{$ascendancy}\"/>"
        ."<Tree activeSpec=\"{$activeSpec}\">{$specs}</Tree>"
        ."<Skills activeSkillSet=\"1\">{$skillSets}</Skills>"
        ."<Items activeItemSet=\"{$activeItemSet}\">{$items}{$itemSets}</Items>"
        .'</PathOfBuilding2>';
}

/**
 * Each loadout as "name: ring worn", the active one starred.
 *
 * @return list<string>
 */
function wornByLoadout(BuildSnapshot $build): array
{
    return array_map(
        static fn (Loadout $loadout): string => ($loadout->active ? '*' : '')."{$loadout->name}: ".($loadout->build->items[0]->name ?? 'nothing'),
        $build->loadouts,
    );
}

it('pairs trees and sets of the same title, in the order of the trees', function () {
    $build = (new PobImport)->fromXml(loadoutsExport(
        treeSpec('Act 1', '1').treeSpec('^2Mapping', '1,2'),
        ringSet(1, '^2Mapping', 1).ringSet(2, 'Act 1', 2),
        activeSpec: 2,
    ));

    expect(wornByLoadout($build))->toBe(['Act 1: Ring 2', '*Mapping: Ring 1'])
        ->and($build->loadouts[0]->build->passiveNodes)->toBe([1])
        ->and($build->loadouts[1]->build->passiveNodes)->toBe([1, 2])
        ->and($build->notImported())->toBe([]);
});

it('pairs trees and sets by the identifiers in braces', function () {
    $build = (new PobImport)->fromXml(loadoutsExport(
        treeSpec('Early {1}').treeSpec('Late {2,3}'),
        ringSet(1, 'Cheap {1,2}', 1).ringSet(2, 'Expensive {3}', 2),
    ));

    expect(wornByLoadout($build))->toBe(['*Early: Ring 1', 'Late: Ring 1', 'Late: Ring 2']);
});

it('takes the last of the sets sharing an identifier, as Path of Building does', function () {
    $build = (new PobImport)->fromXml(loadoutsExport(
        treeSpec('A {1}').treeSpec('B {2}'),
        ringSet(1, 'Old {1}', 1).ringSet(2, 'New {1}', 2).ringSet(3, 'Other {2}', 3),
    ));

    expect(wornByLoadout($build))->toBe(['*A: Ring 2', 'B: Ring 3'])
        ->and($build->notImported())->toBe(['Item set "Old": no imported tree belongs to it']);
});

it('gives the only set of a kind to every tree', function () {
    $build = (new PobImport)->fromXml(loadoutsExport(treeSpec('A').treeSpec('B'), ringSet(1, 'Gear', 1)));

    expect(wornByLoadout($build))->toBe(['*A: Ring 1', 'B: Ring 1'])
        ->and($build->notImported())->toBe([]);
});

it('keeps an active tree without a pair and names the others left out', function () {
    $build = (new PobImport)->fromXml(loadoutsExport(
        treeSpec('Alone').treeSpec('Paired').treeSpec('Orphan'),
        ringSet(1, 'Open', 1).ringSet(2, 'Paired', 2).ringSet(3, 'Spare', 3),
    ));

    expect(wornByLoadout($build))->toBe(['*Alone: Ring 1', 'Paired: Ring 2'])
        ->and($build->notImported())->toBe([
            'Tree "Orphan": no item set and skill set belong to it',
            'Item set "Spare": no imported tree belongs to it',
        ]);
});

it('leaves out a loadout of another class or ascendancy, not one without an ascendancy', function () {
    $build = (new PobImport)->fromXml(loadoutsExport(
        treeSpec('Main').treeSpec('Levelling', ascendancy: '').treeSpec('Other ascendancy', ascendancy: 'Witch1').treeSpec('Other class', class: '6', ascendancy: ''),
        ringSet(1, null, 1),
    ));

    expect(wornByLoadout($build))->toBe(['*Main: Ring 1', 'Levelling: Ring 1'])
        ->and($build->notImported())->toBe([
            'Loadout "Other ascendancy": another class or ascendancy',
            'Loadout "Other class": another class or ascendancy',
        ]);
});

it('reads a build with one loadout as the build alone', function () {
    $build = (new PobImport)->fromXml(loadoutsExport(treeSpec(null), ringSet(1, null, 1)));

    expect($build->loadouts)->toBe([])
        ->and($build->notImported())->toBe([])
        ->and($build->items[0]->name)->toBe('Ring 1');
});

it('bounds the loadouts read of one export and keeps the active one', function () {
    $specs = implode('', array_map(static fn (int $n): string => treeSpec("T{$n}"), range(1, 5000)));
    $build = (new PobImport)->fromXml(loadoutsExport($specs, ringSet(1, null, 1), activeSpec: 5000));

    expect($build->loadouts)->toHaveCount(16)
        ->and($build->loadouts[15]->active)->toBeTrue()
        ->and($build->loadouts[15]->name)->toBe('T5000');
});

/**
 * The build as the validator passes it on.
 *
 * @param  list<int>  $passives  those of the current league
 * @param  list<string>  $gems
 */
function validated(BuildSnapshot $build, array $passives, array $gems = []): BuildSnapshot
{
    $validator = new BuildValidator(
        Mockery::mock(BuildDecoder::class, ['import' => $build]),
        Mockery::mock(BuildReference::class, [
            'questRewardNodeIds' => [],
            'passiveNodeIds' => array_fill_keys($passives, true),
            'gemIds' => array_fill_keys($gems, true),
        ]),
    );

    return $validator->validate('code')->snapshot ?? throw new RuntimeException('The build is not valid.');
}

it('reports the sets a build of one loadout is not made of, not the open ones', function () {
    $build = (new PobImport)->fromXml(loadoutsExport(
        treeSpec(null),
        ringSet(1, null, 1).ringSet(2, 'Boss', 2),
        activeItemSet: 2,
    ));

    expect($build->items[0]->name)->toBe('Ring 2')
        ->and($build->notImported())->toBe(['Item set "Default": no imported tree belongs to it']);
});

it('falls back to the open sets where the active loadout has a removed gem', function () {
    $xml = str_replace(
        '<SkillSet id="2" title="A"/>',
        '<SkillSet id="2" title="A"><Skill><Gem gemId="Metadata/Items/Gem/SkillGemRemoved" nameSpec="Removed"/></Skill></SkillSet>',
        loadoutsExport(treeSpec('A').treeSpec('B', '1,2'), ringSet(1, null, 1), ['Current', 'A', 'B']),
    );

    $build = validated((new PobImport)->fromXml($xml), [1, 2]);

    expect(wornByLoadout($build))->toBe(['*A: Ring 1', 'B: Ring 1'])
        ->and($build->loadouts[0]->build->skillGroups)->toBe([])
        ->and($build->notImported())->toBe(['Skill set "A": no imported tree belongs to it']);
});

it('takes no ascendancy from a loadout of an old league', function () {
    $build = validated((new PobImport)->fromXml(loadoutsExport(
        treeSpec('Levelling', ascendancy: '').treeSpec('Old', '99', ascendancy: 'Witch1').treeSpec('Mapping').treeSpec('Other', ascendancy: 'Witch2'),
        ringSet(1, null, 1),
        ascendancy: 'None',
    )), [1]);

    expect(wornByLoadout($build))->toBe(['*Levelling: Ring 1', 'Mapping: Ring 1'])
        ->and($build->notImported())->toBe([
            'Loadout "Old": has passives or gems that are not in the current league',
            'Loadout "Other": another class or ascendancy',
        ]);
});

it('gives no room in the limit to loadouts of another class', function () {
    $others = implode('', array_map(static fn (int $n): string => treeSpec("Other {$n}", class: '6'), range(1, 20)));
    $build = (new PobImport)->fromXml(loadoutsExport($others.treeSpec('Main').treeSpec('Late'), ringSet(1, null, 1), activeSpec: 21));

    expect(wornByLoadout($build))->toBe(['*Main: Ring 1', 'Late: Ring 1']);
});

it('leaves out a loadout with passives of an old league', function () {
    $build = (new PobImport)->fromXml(loadoutsExport(
        treeSpec('Now', '1,2').treeSpec('Early', '1').treeSpec('Old', '1,99'),
        ringSet(1, null, 1),
    ));
    $decoder = Mockery::mock(BuildDecoder::class, ['import' => $build]);
    $reference = Mockery::mock(BuildReference::class, [
        'questRewardNodeIds' => [2 => true],
        'passiveNodeIds' => [1 => true],
        'gemIds' => [],
    ]);

    $validity = (new BuildValidator($decoder, $reference))->validate('code');

    expect($validity->valid)->toBeTrue()
        ->and(wornByLoadout($validity->snapshot))->toBe(['*Now: Ring 1', 'Early: Ring 1'])
        ->and($validity->snapshot->loadouts[0]->build->questRewards)->toBe([2])
        ->and($validity->snapshot->notImported())->toBe(['Loadout "Old": has passives or gems that are not in the current league']);
});

it('maps every loadout to a phase of its own', function () {
    $build = (new PobImport)->fromXml(loadoutsExport(
        treeSpec('Act 2', '1', ascendancy: '').treeSpec('Mapping', '1,2'),
        ringSet(1, 'Act 2', 1).ringSet(2, 'Mapping', 2),
        ascendancy: 'None',
    ));
    $mapper = app(PobPlanMapper::class);
    $plan = PlanSchema::canonicalize($mapper->map($build));

    expect($plan['mode'])->toBe('phases')
        // The active tree has no ascendancy yet; the plan takes the later one's.
        ->and($plan['build'])->toBe(['className' => 'Witch', 'ascendId' => 'Witch3'])
        ->and($plan['tabs'])->toBe([
            ['id' => 'act-2', 'label' => 'Act 2', 'kind' => 'base'],
            ['id' => 'c-import-2', 'label' => 'Mapping', 'kind' => 'custom'],
        ])
        ->and($plan['sections']['act-2']['tree']['allocation']['allocated'])->toBe([1])
        ->and($plan['sections']['c-import-2']['tree']['allocation']['allocated'])->toBe([1, 2])
        ->and($plan['sections']['act-2']['items']['slots']['ring1']['name'])->toBe('Ring 1')
        ->and($plan['sections']['c-import-2']['items']['slots']['ring1']['name'])->toBe('Ring 2')
        ->and($plan['sections']['act-2']['gems']['characterLevel'])->toBe(90)
        ->and($plan['sections']['c-import-2']['gems']['characterLevel'])->toBeNull()
        ->and($mapper->leftOut())->toBe([]);
});

it('names the loadouts past the limit of phases', function () {
    $specs = implode('', array_map(static fn (int $n): string => treeSpec("T{$n}"), range(1, 12)));
    $mapper = app(PobPlanMapper::class);
    $plan = $mapper->map((new PobImport)->fromXml(loadoutsExport($specs, ringSet(1, null, 1), activeSpec: 12)));

    expect(array_column($plan['tabs'], 'label'))->toBe(['T1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8', 'T9', 'T12'])
        ->and(PlanTabs::error($plan['tabs']))->toBeNull()
        ->and($mapper->leftOut())->toHaveCount(2);
});

it('reads the weapon set in hand, of older exports too', function (string $attributes, int $set) {
    $build = (new PobImport)->fromXml(loadoutsExport(treeSpec(null), "<ItemSet id=\"1\" {$attributes}/>"));

    expect($build->weaponSetInHand)->toBe($set);
})->with([
    'not said' => ['', 1],
    'the third' => ['weaponSet="3"', 3],
    'an older export' => ['useSecondWeaponSet="true"', 2],
    'an older export on the first' => ['useSecondWeaponSet="false"', 1],
    'both, the newer counts' => ['weaponSet="1" useSecondWeaponSet="true"', 1],
]);

it('marks the main skill group in the open skill set alone', function (int $openSkillSet, array $main) {
    $skills = '<Skill><Gem nameSpec="Arc" gemId="Metadata/Items/Gems/SkillGemArc"/></Skill>';
    $xml = strtr(loadoutsExport(treeSpec('Mapping').treeSpec('Bossing'), ringSet(1, null, 1), ['Mapping', 'Bossing']), [
        '<Build ' => '<Build mainSocketGroup="1" ',
        'activeSkillSet="1"' => "activeSkillSet=\"{$openSkillSet}\"",
        '<SkillSet id="1" title="Mapping"/>' => "<SkillSet id=\"1\" title=\"Mapping\">{$skills}</SkillSet>",
    ]);

    $build = (new PobImport)->fromXml($xml);

    expect($build->loadouts[0]->active)->toBeTrue()
        ->and(array_column($build->loadouts[0]->build->skillGroups, 'isMain'))->toBe($main);
})->with(['the one of the loadout' => [1, [true]], 'another' => [2, [false]]]);
