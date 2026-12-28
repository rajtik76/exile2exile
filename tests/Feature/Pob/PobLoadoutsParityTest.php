<?php

declare(strict_types=1);

use App\Pob\Data\Loadout;
use App\Pob\PobImport;

beforeEach(fn () => fakeClassCatalog());

/**
 * The cases Path of Building made and read itself, see tests/Fixtures/pob-loadouts/README.md.
 *
 * @return array<string, array{name: string, code: string, loadouts: list<array<string, mixed>>}>
 */
function pobLoadoutCases(): array
{
    $cases = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/pob-loadouts/cases.json'), true, flags: JSON_THROW_ON_ERROR);

    return array_column($cases, null, 'name');
}

/**
 * What Path of Building says of each loadout, in the shape of {@see importedLoadouts}.
 *
 * @param  list<array<string, mixed>>  $loadouts
 * @return list<array<string, mixed>>
 */
function pobLoadouts(array $loadouts): array
{
    return array_map(static fn (array $loadout): array => [
        // Colour codes are markup there, not a part of the name.
        'name' => trim((string) preg_replace('/\^(?:x[0-9A-Fa-f]{6}|[0-9])/', '', $loadout['name'])),
        'passives' => $loadout['passives'],
        'ring' => $loadout['ring'],
        'skills' => $loadout['skills'],
    ], $loadouts);
}

/**
 * @return list<array<string, mixed>>
 */
function importedLoadouts(string $code): array
{
    $build = (new PobImport)->import($code);

    return array_map(static function (Loadout $loadout): array {
        $passives = $loadout->build->passiveNodes;
        sort($passives);

        return [
            'name' => $loadout->name,
            'passives' => $passives,
            'ring' => $loadout->build->items[0]->name,
            'skills' => $loadout->build->skillGroups[0]->label,
        ];
    }, $build->loadouts);
}

it('reads the loadouts Path of Building reads', function (string $code, array $loadouts) {
    // An export of one loadout is the build itself, without a name to go by.
    if (count($loadouts) === 1) {
        $build = (new PobImport)->import($code);

        expect($build->loadouts)->toBe([])
            ->and($build->passiveNodes)->toEqualCanonicalizing($loadouts[0]['passives'])
            ->and($build->items[0]->name)->toBe($loadouts[0]['ring'])
            ->and($build->skillGroups[0]->label)->toBe($loadouts[0]['skills']);

        return;
    }

    expect(importedLoadouts($code))->toBe(pobLoadouts($loadouts));
})->with(fn (): array => array_map(
    static fn (array $case): array => [$case['code'], $case['loadouts']],
    array_filter(pobLoadoutCases(), static fn (string $name): bool => ! str_starts_with($name, 'differs: '), ARRAY_FILTER_USE_KEY),
));

it('differs from Path of Building only so that no tree is lost', function (string $case, array $itsNames, array $names, array $rings) {
    $case = pobLoadoutCases()["differs: {$case}"];
    $imported = importedLoadouts($case['code']);

    expect(array_column($case['loadouts'], 'name'))->toBe($itsNames)
        ->and(array_column($imported, 'name'))->toBe($names)
        ->and(array_column($imported, 'ring'))->toBe($rings)
        // Every phase has a tree of its own.
        ->and(array_unique(array_column($imported, 'passives'), SORT_REGULAR))->toHaveCount(count($names));
})->with([
    'the active tree needs no pair' => ['the active tree without a pair', ['Paired'], ['Alone', 'Paired'], ['Ring 1', 'Ring 2']],
    'config sets do not count' => ['no config set belongs', ['A'], ['A', 'B'], ['Ring 1', 'Ring 2']],
    'trees of one title are a loadout each' => ['trees of one title', ['A', 'A'], ['A', 'A'], ['Ring 1', 'Ring 1']],
    'the version of an old tree is not a part of its title' => ["an old league's tree", ['Now'], ['Now', 'Old'], ['Ring 1', 'Ring 2']],
]);
