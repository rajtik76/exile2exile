<?php

use App\Support\TreeDataVersion;

/** Write a version.json with the given fields to a temp file and return its path. */
function versionFile(array $fields): string
{
    $path = tempnam(sys_get_temp_dir(), 'version').'.json';
    file_put_contents($path, json_encode($fields));

    return $path;
}

test('the cache stamp keys on the extracted-data fingerprint', function () {
    $path = versionFile(['v' => 'tree11111111', 'data' => 'data22222222', 'patch' => '0.5.5.10']);

    expect(TreeDataVersion::stamp($path))->toBe('0.5.5.10:data22222222');
});

test('a re-extraction that only changed items moves the stamp, not just a tree change', function () {
    $before = versionFile(['v' => 'tree11111111', 'data' => 'data22222222', 'patch' => '0.5.5.10']);
    $after = versionFile(['v' => 'tree11111111', 'data' => 'data33333333', 'patch' => '0.5.5.10']);

    expect(TreeDataVersion::stamp($after))->not->toBe(TreeDataVersion::stamp($before));
});

test('data stamped before the fingerprint existed falls back to the tree hash', function () {
    $path = versionFile(['v' => 'tree11111111', 'patch' => '0.5.5.10']);

    expect(TreeDataVersion::stamp($path))->toBe('0.5.5.10:tree11111111');
});
