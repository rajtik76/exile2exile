<?php

namespace App\Http\Middleware;

use App\Support\GameDataProgress;
use App\Support\GameEra;
use App\Support\Poe2PatchStatus;
use App\Support\SiteRelease;
use App\Support\TreeDataVersion;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    #[\Override]
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    #[\Override]
    public function share(Request $request): array
    {
        $eras = app(GameEra::class);
        $era = $eras->current();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // Latest PoE2 version + last poll + release time for the nav. Polled
            // client-side (see usePatchStatus), so this refreshes without a nav.
            'patch' => app(Poe2PatchStatus::class)->current(),
            // What the server render and the browser's first one measure relative times from.
            'renderedAt' => now()->toIso8601String(),
            // The patch the app's own committed data was built from. Request-only
            // (never polled): it only moves when a data refresh ships a new build.
            'dataVersion' => app(TreeDataVersion::class)->current(),
            // The refresh of that data while one runs or has just ended, polled with `patch`.
            'dataProgress' => app(GameDataProgress::class)->current(),
            // The release of the site itself, or its commit until it has one, polled with `patch` too.
            'siteRelease' => app(SiteRelease::class)->current(),
            // The game era of that data (poe.eras). Editors send it back on save, so a
            // tab opened before a swap to a new era can't stamp an old-era build as new.
            'gameEra' => $era,
            'gameEraName' => $eras->nameOf($era),
            // The same cache-busting stamp the root view prints as a <meta> tag. The
            // server render has no document to read that tag from, so it takes the
            // stamp from here and builds the URLs the browser will.
            'treeAssetVersion' => view()->shared('treeAssetVersion', ''),
            // Head title and description of a static page (config/seo.php); pages with
            // their own `meta` prop override it.
            'meta' => config()->array('seo.pages')[$request->route()?->getName() ?? ''] ?? null,
        ];
    }
}
