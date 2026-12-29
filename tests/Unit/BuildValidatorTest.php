<?php

declare(strict_types=1);

use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\Gem;
use App\Pob\Data\GemGroup;
use App\Pob\Decoding\BuildDecoder;
use App\Pob\Reference\BuildReference;
use App\Pob\Validation\BuildValidator;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

uses(TestCase::class);

/**
 * @param  list<int>  $nodes
 * @param  list<Gem>  $gems
 */
function snapshotWith(array $nodes, array $gems = []): BuildSnapshot
{
    return new BuildSnapshot(
        level: 1,
        class: 'Mercenary',
        ascendancy: null,
        classId: 0,
        treeVersion: '0_4',
        passiveNodes: $nodes,
        skillGroups: $gems === [] ? [] : [new GemGroup('Main', $gems)],
        items: [],
    );
}

function gem(?string $gemId, string $name = 'Gem'): Gem
{
    return new Gem(name: $name, skillId: null, gemId: $gemId, level: 1, quality: 0, isSupport: false);
}

/**
 * @param  array<int, true>  $nodes
 * @param  array<string, true>  $gems
 * @param  array<int, true>  $questRewards
 */
function reference(array $nodes, array $gems, array $questRewards = []): BuildReference
{
    return new readonly class($nodes, $gems, $questRewards) implements BuildReference
    {
        public function __construct(private array $nodes, private array $gems, private array $questRewards) {}

        public function questRewardNodeIds(): array
        {
            return $this->questRewards;
        }

        public function passiveNodeIds(): array
        {
            return $this->nodes;
        }

        public function gemIds(): array
        {
            return $this->gems;
        }
    };
}

function decoderReturning(BuildSnapshot $snapshot): BuildDecoder
{
    return new readonly class($snapshot) implements BuildDecoder
    {
        public function __construct(private BuildSnapshot $snapshot) {}

        public function import(string $code): BuildSnapshot
        {
            return $this->snapshot;
        }
    };
}

function decoderThrowing(): BuildDecoder
{
    return new class implements BuildDecoder
    {
        public function import(string $code): BuildSnapshot
        {
            throw new RuntimeException('boom');
        }
    };
}

it('accepts a build whose nodes and gems all exist in the current data', function () {
    $validator = new BuildValidator(
        decoderReturning(snapshotWith([1, 2], [gem('SkillGemX')])),
        reference([1 => true, 2 => true], ['SkillGemX' => true]),
    );

    $result = $validator->validate('code');

    expect($result->valid)->toBeTrue()
        ->and($result->errors)->toBe([])
        ->and($result->snapshot)->not->toBeNull();
});

it('rejects a build allocating a node that is not in the current tree', function () {
    $validator = new BuildValidator(
        decoderReturning(snapshotWith([1, 99])),
        reference([1 => true], []),
    );

    $result = $validator->validate('code');

    expect($result->valid)->toBeFalse()
        ->and($result->errors[0])->toContain('passive node');
});

it('tells the passives quests grant from those on the tree', function () {
    $validator = new BuildValidator(
        decoderReturning(snapshotWith([1, 34570])),
        reference([1 => true], [], [34570 => true]),
    );

    $validity = $validator->validate('code');

    expect($validity->valid)->toBeTrue()
        ->and($validity->snapshot?->passiveNodes)->toBe([1])
        ->and($validity->snapshot?->questRewards)->toBe([34570]);
});

it('keeps a quest passive whose picked option the tree does not know, without the option', function () {
    $snapshot = new BuildSnapshot(...[...get_object_vars(snapshotWith([34570])), 'variantChoices' => [34570 => 99]]);

    expect($snapshot->withQuestRewards([34570 => true])->questRewards)->toBe([34570])
        ->and($snapshot->withQuestRewards([34570 => true, 99 => true])->questRewards)->toBe([99]);
});

it('still rejects an unknown node beside a quest passive', function () {
    $validator = new BuildValidator(
        decoderReturning(snapshotWith([1, 2, 34570])),
        reference([1 => true], [], [34570 => true]),
    );

    expect($validator->validate('code')->errors)
        ->toBe(['This build allocates 1 passive node(s) that do not exist in the current passive tree.']);
});

it('rejects a build using a gem that is not in the current league', function () {
    $validator = new BuildValidator(
        decoderReturning(snapshotWith([1], [gem('SkillGemRemoved', 'Old Skill')])),
        reference([1 => true], ['SkillGemKnown' => true]),
    );

    $result = $validator->validate('code');

    expect($result->valid)->toBeFalse()
        ->and($result->errors[0])->toContain('Old Skill');
});

it('ignores gems without a gem id', function () {
    $validator = new BuildValidator(
        decoderReturning(snapshotWith([1], [gem(null, 'Eternal Mark')])),
        reference([1 => true], []),
    );

    expect($validator->validate('code')->valid)->toBeTrue();
});

it('treats a decode failure as invalid data and reports it', function () {
    Exceptions::fake();
    $validator = new BuildValidator(decoderThrowing(), reference([], []));

    $result = $validator->validate('garbage');

    expect($result->valid)->toBeFalse()
        ->and($result->errors[0])->toContain('corrupt');
    Exceptions::assertReportedCount(1);
});
