<?php

use App\Http\Controllers\ClientErrorController;
use App\Http\Controllers\GameDataReleaseController;
use App\Http\Controllers\PatchSubscriberController;
use Illuminate\Support\Facades\Route;

// Game-data release pipeline: CI downloads a staged release tarball, runs the
// Contract suite on it, and on green calls activate to swap it live, on red
// reject to say it will not be. The
// download is public (the site serves the same data); both calls require the
// shared bearer token.
Route::get('data/releases/{release}.tar.gz', [GameDataReleaseController::class, 'download'])
    ->where('release', '[0-9]+(?:\.[0-9]+)*(?:-[0-9]+)?');
Route::get('data/releases/{release}.tar.gz.sha256', [GameDataReleaseController::class, 'checksum'])
    ->where('release', '[0-9]+(?:\.[0-9]+)*(?:-[0-9]+)?');
Route::get('data/current', [GameDataReleaseController::class, 'current']);
Route::post('data/activate', [GameDataReleaseController::class, 'activate'])
    ->middleware('throttle:10,1');
Route::post('data/reject', [GameDataReleaseController::class, 'reject'])
    ->middleware('throttle:10,1');

// Public "new PoE2 patch" webhook subscription. Subscribe a URL, prove you own
// it (the verification ping must echo the challenge), and receive a signed POST
// when a new patch releases.
Route::middleware('throttle:20,1')->group(function (): void {
    Route::post('patch/subscribers', [PatchSubscriberController::class, 'store']);
    Route::post('patch/subscribers/{subscriber}/verify', [PatchSubscriberController::class, 'verify']);
    Route::delete('patch/subscribers/{subscriber}', [PatchSubscriberController::class, 'destroy']);
});

// Errors of drawing a page, sent by the visitor's browser. Here and not among the web
// routes: a tab left open past its session must still get its report through. Counted
// apart: routes throttled without a prefix share one counter per IP, so reports of a
// broken build would use up its author's saves.
Route::post('client-errors', [ClientErrorController::class, 'store'])
    ->middleware('throttle:20,1,client-errors')
    ->name('client-errors.store');
