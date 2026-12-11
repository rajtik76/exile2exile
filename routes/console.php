<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Poll the PoE2 patch server every five minutes; on a new version, fan the
// "patch released" signal out to the webhook subscribers.
Schedule::command('poe2:watch-patch')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Drop subscribers that never verified their endpoint within the grace window.
Schedule::command('poe2:prune-patch-subscribers')
    ->daily()
    ->onOneServer();

// Sweep the game-data release store: releases past the rollback window, staging
// dirs from an extraction that died, tarballs whose release is already gone.
// Activation prunes as well, but only on the days a patch actually ships.
Schedule::command('poe2:prune-game-data')
    ->daily()
    ->onOneServer();

// Drop the cached game-data indices that a release or a cache-schema bump left
// behind. Daily, so the previous deploy's container is long gone by then.
Schedule::command('poe2:prune-game-data-cache')
    ->daily()
    ->onOneServer();

// Refresh the cached poe2scout economy prices on their 6-hour publish cadence; the
// loot-filter generator reads this snapshot instead of ever calling poe2scout live.
$economySync = Schedule::command('poe2:sync-economy')
    ->everySixHours()
    ->withoutOverlapping()
    ->onOneServer();

// Heartbeat: ping a push-style monitor (e.g. Uptime Kuma) only when the sync succeeds,
// so a failed or skipped run withholds the ping and the monitor raises the alarm.
$heartbeatUrl = config('poe.economy.heartbeat_url');

if (is_string($heartbeatUrl) && $heartbeatUrl !== '') {
    $economySync->pingOnSuccess($heartbeatUrl);
}

// Refresh the cached Path of Building unique-item mods once a day - independent of the
// GGPK patch cycle: unique mods aren't in GGG's own data files.
$pobUniquesSync = Schedule::command('poe2:sync-pob-uniques')
    ->daily()
    ->withoutOverlapping()
    ->onOneServer();

$pobUniquesHeartbeatUrl = config('poe.pob_uniques.heartbeat_url');

if (is_string($pobUniquesHeartbeatUrl) && $pobUniquesHeartbeatUrl !== '') {
    $pobUniquesSync->pingOnSuccess($pobUniquesHeartbeatUrl);
}

// Refresh the PoB gem list once a day: it decides which GGPK gems the gem picker
// offers (GGPK also carries gems no player can get, with nothing to tell them apart).
$pobGemsSync = Schedule::command('poe2:sync-pob-gems')
    ->daily()
    ->withoutOverlapping()
    ->onOneServer();

$pobGemsHeartbeatUrl = config('poe.pob_gems.heartbeat_url');

if (is_string($pobGemsHeartbeatUrl) && $pobGemsHeartbeatUrl !== '') {
    $pobGemsSync->pingOnSuccess($pobGemsHeartbeatUrl);
}
