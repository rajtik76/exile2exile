<?php

use App\Services\Deployments;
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

// The sign of life that tells which container serves the site. Every container gives its
// own, so this one must not run on one server only.
Schedule::call(fn (Deployments $deployments) => $deployments->beat())
    ->everyMinute()
    ->name('deployment-beat');

// Find the release tag of the deployed commit for the footer; does nothing once it is known.
// During a deploy two containers run, each with a commit of its own, so not on one server only.
Schedule::command('site:look-up-release')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Drop subscribers that never verified their endpoint within the grace window.
Schedule::command('poe2:prune-patch-subscribers')
    ->daily()
    ->onOneServer();

// Sweep the game-data release store: releases past the rollback window, staging
// dirs from an extraction that died, tarballs whose release is already gone.
Schedule::command('poe2:prune-game-data')
    ->daily()
    ->onOneServer();

// Drop the cached game-data indices that a release or a cache-schema bump left behind.
Schedule::command('poe2:prune-game-data-cache')
    ->daily()
    ->onOneServer();

// Delete the database backups past their limit, which has to hold without a deploy too.
Schedule::command('poe2:prune-database-backups')
    ->daily()
    ->onOneServer();

// Keep the frontend files of the running build from expiring while it serves. During a deploy
// two containers run, each with a build of its own, so not on one server only.
Schedule::exec(base_path('docker/keep-build-assets.sh'))
    ->daily()
    ->environments(['production']);

// Failed jobs can hold a message of the contact form; the privacy policy promises 30 days.
Schedule::command('queue:prune-failed --hours=720')
    ->daily()
    ->onOneServer();

// Refresh the cached poe2scout economy prices on their 6-hour publish cadence; the
// loot-filter generator reads this snapshot instead of ever calling poe2scout live.
// The command pings the heartbeat monitor itself, only once it has refreshed prices.
Schedule::command('poe2:sync-economy')
    ->everySixHours()
    ->withoutOverlapping()
    ->onOneServer();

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

// Move the loot filters' NeverSink base to NeverSink's latest GitHub release. A release
// goes live only once its files check out; until then the filters keep the one they have.
$neversinkSync = Schedule::command('poe2:sync-neversink')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

$neversinkHeartbeatUrl = config('poe.neversink.heartbeat_url');

if (is_string($neversinkHeartbeatUrl) && $neversinkHeartbeatUrl !== '') {
    $neversinkSync->pingOnSuccess($neversinkHeartbeatUrl);
}
