<?php

use App\Support\TreeHash;

test('a build without variant picks hashes like one saved before they existed', function () {
    $build = ['className' => 'Ranger', 'ascendId' => null, 'allocated' => [16433], 'attributeChoices' => [], 'jewels' => [], 'treeVersion' => '1_0'];

    expect(TreeHash::canonical([...$build, 'variantChoices' => []]))->toBe(TreeHash::canonical($build));
});

test('variant picks change the hash', function () {
    $build = ['className' => 'Ranger', 'ascendId' => null, 'allocated' => [16433], 'attributeChoices' => [], 'jewels' => [], 'treeVersion' => '1_0'];

    expect(TreeHash::canonical([...$build, 'variantChoices' => [16433 => 57253]]))
        ->not->toBe(TreeHash::canonical([...$build, 'variantChoices' => [16433 => 12795]]))
        ->not->toBe(TreeHash::canonical($build));
});
