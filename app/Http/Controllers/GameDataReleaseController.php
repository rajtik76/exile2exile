<?php

namespace App\Http\Controllers;

use App\Jobs\RestartWebApp;
use App\Jobs\StageGameData;
use App\Services\Deployments;
use App\Services\GameDataReleases;
use App\Services\ReleaseValidations;
use App\Support\GameDataProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The HTTP faces of the game-data release pipeline, called by the data-contract workflow.
 *
 * Download: CI fetches a staged release as a tarball to run the Contract suite
 * against it. Public - the same data is served by the site anyway.
 *
 * Approve and reject: CI's verdict on a commit with a release, guarded by a shared bearer
 * token. An approved pair is what a container of that commit may start with. A release
 * approved for the commit that serves goes live by a restart; a new commit is deployed by
 * the workflow, which moves the production branch.
 */
class GameDataReleaseController extends Controller
{
    public function download(GameDataReleases $releases, string $release): BinaryFileResponse
    {
        abort_unless(GameDataReleases::isValidRelease($release), 404);
        abort_unless(is_file($releases->tarballPath($release)), 404);

        return response()->download($releases->tarballPath($release));
    }

    public function approve(
        Request $request,
        GameDataReleases $releases,
        ReleaseValidations $validations,
        Deployments $deployments,
        GameDataProgress $progress,
    ): JsonResponse {
        ['commit' => $commit, 'release' => $release] = $this->validatedPair($request);

        abort_unless($releases->has($release), 404, "Release {$release} is not staged.");

        $validations->approve($commit, $release);

        $restarts = $commit === config()->string('app.commit') && $deployments->waitingRelease() === $release;

        if ($progress->isChecking($release)) {
            $progress->deploying($release, $restarts ? $deployments->restartableAt() : null);
        }

        if ($restarts) {
            RestartWebApp::dispatch()->delay($deployments->settledAt());
        }

        return response()->json(['status' => $restarts ? 'restarting' : 'approved', 'commit' => $commit, 'release' => $release]);
    }

    public function reject(Request $request, ReleaseValidations $validations, GameDataProgress $progress): JsonResponse
    {
        ['commit' => $commit, 'release' => $release] = $this->validatedPair($request);

        $validations->reject($commit, $release);

        if ($progress->isChecking($release)) {
            $progress->failed();
        }

        // The extraction service decides what comes next once its worker has done a job.
        Artisan::queue('poe2:prepare-game-data')->onQueue(StageGameData::QUEUE);

        return response()->json(['status' => 'rejected', 'commit' => $commit, 'release' => $release]);
    }

    /**
     * The commit and the release a workflow names, once its shared token checks out.
     *
     * @return array{commit: string, release: string}
     */
    private function validatedPair(Request $request): array
    {
        $token = config()->string('poe.data.activate_token', '');

        abort_if($token === '', 503, 'CI verdicts are not configured.');
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        $commit = $request->string('commit')->toString();
        $release = $request->string('release')->toString();

        abort_unless(ReleaseValidations::isValidCommit($commit), 422, 'Invalid commit.');
        abort_unless(GameDataReleases::isValidRelease($release), 422, 'Invalid release.');

        return ['commit' => $commit, 'release' => $release];
    }
}
