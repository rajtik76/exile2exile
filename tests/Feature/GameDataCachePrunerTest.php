<?php

declare(strict_types=1);

use App\Http\Controllers\SharedTreeController;
use App\Pob\GameData\GameDataStore;
use App\Pob\ModCatalogue;
use App\Services\GameDataReleases;
use App\Support\GameDataCachePruner;
use App\Support\TreeDataVersion;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

function livePruner(?Repository $cache = null): GameDataCachePruner
{
    return new GameDataCachePruner($cache ?? Cache::store('array'), '1.0.0.2:abc');
}

test('keys of the live data version and schema are kept', function (string $key) {
    expect(livePruner()->isStale($key))->toBeFalse();
})->with([
    'whole index' => 'icons.gems:1.0.0.2:abc:'.GameDataStore::CACHE_SCHEMA,
    'per-gem entry' => 'icons.gem_scaling.entry:1.0.0.2:abc:'.GameDataStore::CACHE_SCHEMA.':SkillGemAlpha',
    'shared tree summary' => 'tree.summary:v'.SharedTreeController::SUMMARY_VERSION.':1.0.0.2:abc:slug',
    'unrelated key' => 'planner.filter-categories.abc',
]);

test('keys of another data version or schema are stale', function (string $key) {
    expect(livePruner()->isStale($key))->toBeTrue();
})->with([
    'older patch' => 'icons.gem_scaling.entry:0.4.0.6:def:'.GameDataStore::CACHE_SCHEMA.':SkillGemAlpha',
    'same patch, re-extracted' => 'mods.all:1.0.0.2:old:'.ModCatalogue::CACHE_SCHEMA,
    'fingerprint sharing the live one as prefix' => 'icons.gems:1.0.0.2:abcd:'.GameDataStore::CACHE_SCHEMA,
    'older schema' => 'icons.gems:1.0.0.2:abc:v1',
    'schema sharing the live one as prefix' => 'mods.all:1.0.0.2:abc:'.ModCatalogue::CACHE_SCHEMA.'0',
    'older summary version' => 'tree.summary:v1:1.0.0.2:abc:slug',
]);

test('keys of a staged release are kept until it goes live', function () {
    $pruner = new GameDataCachePruner(Cache::store('array'), '1.0.0.2:abc', ['1.0.0.2:new']);

    expect($pruner->isStale('icons.gem_scaling.split:1.0.0.2:new:'.GameDataStore::CACHE_SCHEMA))->toBeFalse()
        ->and($pruner->isStale('icons.gems:1.0.0.2:abc:'.GameDataStore::CACHE_SCHEMA))->toBeFalse()
        ->and($pruner->isStale('icons.gems:1.0.0.2:old:'.GameDataStore::CACHE_SCHEMA))->toBeTrue();
});

test('the pruner command spares the data versions of every release on disk', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('1.0.0.2-20261218103000');
    $staged = TreeDataVersion::stamp(app(GameDataReleases::class)->releasePath('1.0.0.2-20261218103000').'/public/tree/current/version.json');

    expect(app(GameDataCachePruner::class)->isStale('mods.all:'.$staged.':'.ModCatalogue::CACHE_SCHEMA))->toBeFalse();
});

test('the caches of another commit are kept while its deployment may come or come back', function () {
    fakeGameDataRoot();
    fakeGameDataRelease('1.0.0.2-20261218103000');
    $stamp = TreeDataVersion::stamp(app(GameDataReleases::class)->releasePath('1.0.0.2-20261218103000').'/public/tree/current/version.json');
    fakeDeployment('1.0.0.2-20261218103000', schemas: ['icons.' => 'v-previous', 'tree.summary:' => '1']);
    $pruner = app(GameDataCachePruner::class);

    expect($pruner->isStale("icons.gems:{$stamp}:v-previous"))->toBeFalse()
        ->and($pruner->isStale("tree.summary:v1:{$stamp}:slug"))->toBeFalse()
        ->and($pruner->isStale("icons.gems:{$stamp}:".GameDataStore::CACHE_SCHEMA))->toBeFalse()
        ->and($pruner->isStale("icons.gems:{$stamp}:v-older"))->toBeTrue();
});

test('pruning deletes only the stale entries from Redis', function (string $client) {
    config(['database.redis.client' => $client]);
    app()->forgetInstance('redis');
    Redis::clearResolvedInstances();

    try {
        Redis::connection('cache')->ping();
    } catch (Throwable) {
        $this->markTestSkipped('Redis is not reachable.');
    }

    $cache = Cache::build(['driver' => 'redis', 'connection' => 'cache', 'prefix' => 'prune-test-'.Str::random(12).':']);
    $live = 'icons.gems:1.0.0.2:abc:'.GameDataStore::CACHE_SCHEMA;
    $stale = 'icons.gem_scaling.entry:0.4.0.6:def:'.GameDataStore::CACHE_SCHEMA.':SkillGemAlpha';
    $unrelated = 'planner.filter-categories.abc';

    $cache->putMany([$live => 1, $stale => 2, $unrelated => 3], 60);

    expect(livePruner($cache)->prune())->toBe(1)
        ->and($cache->has($live))->toBeTrue()
        ->and($cache->has($stale))->toBeFalse()
        ->and($cache->has($unrelated))->toBeTrue();

    $cache->forget($live);
    $cache->forget($unrelated);
})->with(['phpredis', 'predis']);

test('pruning leaves a store that cannot list its keys alone', function () {
    $cache = Cache::store('array');
    $cache->forever('icons.gems:0.4.0.6:def:v1', true);

    expect(livePruner($cache)->prune())->toBe(0)
        ->and($cache->has('icons.gems:0.4.0.6:def:v1'))->toBeTrue();
});

test('pruning deletes nothing while the live data version is unknown', function () {
    $pruner = new GameDataCachePruner(Cache::store('array'), TreeDataVersion::UNVERSIONED);

    expect($pruner->prune())->toBeNull();
});
