<?php

namespace App\Http\Controllers;

use App\Jobs\WarmGameDataCache;
use App\Services\GameDataReleases;
use App\Support\GameDataProgress;
use App\Support\GameEra;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The HTTP faces of the game-data release pipeline.
 *
 * Download: CI fetches a staged release as a tarball to run the Contract suite
 * against it. Public - the same data is served by the site anyway.
 *
 * Activate: called by the data-contract workflow after a green run. Swaps the
 * `current` symlink to the validated release atomically; the app never serves a
 * release that has not passed the Contract suite. Guarded by a shared bearer
 * token and idempotent, so a re-run of the workflow is harmless. An older
 * extraction of the live patch is refused, so of two re-extractions validated
 * out of order the newer one stays live.
 *
 * Reject: called by the same workflow after a red run, for the footer's read-out.
 */
class GameDataReleaseController extends Controller
{
    public function download(GameDataReleases $releases, string $release): BinaryFileResponse
    {
        abort_unless(GameDataReleases::isValidRelease($release), 404);
        abort_unless(is_file($releases->tarballPath($release)), 404);

        return response()->download($releases->tarballPath($release));
    }

    /**
     * The release tarball's sha256, as plain text. CI keys its tarball cache on
     * this, so a re-extraction of the SAME patch (an extractor change) busts the
     * cache - the version.json `v` stamp only moves with the tree data.
     */
    public function checksum(GameDataReleases $releases, string $release): Response
    {
        abort_unless(GameDataReleases::isValidRelease($release), 404);

        $checksum = $releases->checksum($release);

        abort_if($checksum === null, 404);

        return response($checksum, 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * The live release's name, as plain text: what a code push's Contract run
     * downloads, since a patch can have more than one release.
     */
    public function current(GameDataReleases $releases): Response
    {
        $release = $releases->currentRelease();

        abort_if($release === null, 404);

        return response($release, 200, ['Content-Type' => 'text/plain']);
    }

    public function activate(Request $request, GameDataReleases $releases, GameEra $eras, GameDataProgress $progress): JsonResponse
    {
        $release = $this->authorizedRelease($request);

        if ($releases->currentRelease() === $release) {
            if ($progress->isChecking($release)) {
                $progress->clear();
            }

            return response()->json(['status' => 'already-active', 'release' => $release]);
        }

        abort_unless($releases->has($release), 404, "Release {$release} is not staged.");

        abort_if($releases->isSuperseded($release), 409, "Release {$release} is older than the live release of its patch.");

        // An era change is a human call: a patch with no mapping in poe.eras stays
        // staged until someone maps it, however green its Contract run was.
        abort_if($eras->forPatch(GameDataReleases::versionOf($release)) === null, 409, "Release {$release} belongs to no configured game era.");

        $releases->activate($release);
        $releases->prune();
        $progress->updated();

        // The cache stamp is read from the swapped-in version.json at runtime, but a
        // long-running queue worker keeps the catalogues it already resolved: have
        // every worker restart before its next job. The warm-up below runs in its
        // own process anyway.
        Artisan::call('queue:restart');

        WarmGameDataCache::dispatch();

        return response()->json(['status' => 'activated', 'release' => $release]);
    }

    /**
     * Called by the data-contract workflow when a release did not pass, so the footer
     * stops waiting for it. A run of any release but the one being checked changes nothing.
     */
    public function reject(Request $request, GameDataProgress $progress): JsonResponse
    {
        $release = $this->authorizedRelease($request);

        if (! $progress->isChecking($release)) {
            return response()->json(['status' => 'ignored', 'release' => $release]);
        }

        $progress->failed();

        return response()->json(['status' => 'rejected', 'release' => $release]);
    }

    /** The release a workflow names, once its shared token checks out. */
    private function authorizedRelease(Request $request): string
    {
        $token = config()->string('poe.data.activate_token', '');

        abort_if($token === '', 503, 'Activation is not configured.');
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        $release = $request->string('release')->toString();

        abort_unless(GameDataReleases::isValidRelease($release), 422, 'Invalid release.');

        return $release;
    }
}
