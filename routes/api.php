<?php

use App\Http\Controllers\ClientErrorController;
use App\Http\Controllers\GameDataReleaseController;
use App\Http\Controllers\PatchSubscriberController;
use Illuminate\Support\Facades\Route;

// Game-data release pipeline: CI downloads a staged release tarball, runs a commit's
// Contract suite on it, and says whether the two passed together. The download is
// public (the site serves the same data); both verdicts require the shared bearer token.
Route::get('data/releases/{release}.tar.gz', [GameDataReleaseController::class, 'download'])
    ->where('release', '[0-9]+(?:\.[0-9]+)*(?:-[0-9]+)?');
Route::post('data/approve', [GameDataReleaseController::class, 'approve'])
    ->middleware('throttle:10,1,data-release');
Route::post('data/reject', [GameDataReleaseController::class, 'reject'])
    ->middleware('throttle:10,1,data-release');

// Public "new PoE2 patch" webhook subscription. Subscribe a URL, prove you own
// it (the verification ping must echo the challenge), and receive a signed POST
// when a new patch releases.
Route::middleware('throttle:20,1,patch-subscribers')->group(function (): void {
    Route::post('patch/subscribers', [PatchSubscriberController::class, 'store']);
    Route::post('patch/subscribers/{subscriber}/verify', [PatchSubscriberController::class, 'verify']);
    Route::delete('patch/subscribers/{subscriber}', [PatchSubscriberController::class, 'destroy']);
});

// Errors of drawing a page, sent by the visitor's browser. Here and not among the web
// routes: a tab left open past its session must still get its report through.
Route::post('client-errors', [ClientErrorController::class, 'store'])
    ->middleware('throttle:20,1,client-errors')
    ->name('client-errors.store');
