<?php

use App\Http\Controllers\ContactController;
use App\Http\Controllers\FilterController;
use App\Http\Controllers\PlannerController;
use App\Http\Controllers\PlannerReferenceController;
use App\Http\Controllers\PobExportController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SharedTreeController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\TreeController;
use App\Http\Middleware\NegotiateMarkdown;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

// Every `throttle` here and in api.php names its counter: those without a name share one
// per IP, so searching for gems would use up the saves. What checks an edit token shares
// `edit-token` on purpose, so guessing gets no more tries by switching between the forms.

// Plain-text SEO descriptors, rendered from APP_URL and named routes (no hardcoded host).
Route::get('robots.txt', [SeoController::class, 'robots']);
Route::get('llms.txt', [SeoController::class, 'llms']);
Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');

Route::inertia('privacy', 'privacy')->name('privacy');
Route::inertia('terms', 'terms')->name('terms');
Route::inertia('credits', 'credits')->name('credits');
Route::inertia('news', 'news')->name('news');

Route::inertia('contact', 'contact')->name('contact');
Route::post('contact', [ContactController::class, 'store'])->name('contact.store');

// Download a generated in-game loot filter (public; built from local data, never a live
// API call). `economy` is the value-only layer; `build` adds a build's own overlay on top,
// resolved by the plan's public slug. Throttled as generation endpoints.
Route::get('filter/economy', [FilterController::class, 'economy'])
    ->middleware('throttle:30,1,filter')
    ->name('filter.economy');
Route::get('filter/build/{plan:slug}', [FilterController::class, 'build'])
    ->middleware('throttle:30,1,filter')
    ->name('filter.build');
// Sample labels for the on-page filter preview (JSON), read from the vendored NeverSink file.
Route::get('filter/preview', [FilterController::class, 'preview'])
    ->middleware('throttle:60,1,filter-preview')
    ->name('filter.preview');

// Developer docs for the public "new PoE2 patch" webhook (API lives in routes/api.php).
Route::inertia('patch-webhook', 'patch-webhook')->name('patch-webhook');
// The same patches as an RSS feed. Readers poll it around the clock, so it skips the
// session and cookies of a page visit.
Route::get('patches.rss', [SeoController::class, 'patches'])
    ->withoutMiddleware('web')
    ->middleware('cache.headers:public;max_age=300;etag')
    ->name('patches.feed');

// Build planner - a guest authors and saves a build guide under a public slug,
// editable only with the secret token minted at creation (no accounts). Store and
// update are throttled per IP (guest writes). Edit/update routes carry the token;
// the read viewer needs only the slug.
Route::get('build-planner', [PlannerController::class, 'create'])->name('planner.create');
Route::post('build-planner', [PlannerController::class, 'store'])
    ->middleware('throttle:10,1,planner-store')
    ->name('planner.store');
// Import a PoB export code / pobb.in link into a fresh plan (decoded and mapped
// server-side). Throttled per IP - it resolves and may fetch a pobb.in link.
Route::post('build-planner/import', [PlannerController::class, 'import'])
    ->middleware('throttle:10,1,planner-import')
    ->name('planner.import');
// The plan in the editor, saved or not, as a Path of Building code.
Route::post('build-planner/export', [PobExportController::class, 'planDraft'])
    ->middleware('throttle:30,1,pob-export')
    ->name('planner.export');
// A draft a browser kept from before a change of the plan's shape, brought to the current one.
Route::post('build-planner/drafts/upgrade', [PlannerController::class, 'upgradeDraft'])
    ->middleware('throttle:30,1,planner-draft')
    ->name('planner.drafts.upgrade');

// An item copied from the game, read into the planner's shape for a slot.
Route::post('build-planner/items/paste', [PlannerController::class, 'pasteItem'])
    ->middleware('throttle:30,1,item-read')
    ->name('planner.items.paste');
// Catalogue endpoints for the inline-reference picker (gems/runes/uniques).
// Declared before the slug viewer so the literal "references" segment isn't
// swallowed as a slug. `resolve` turns tokens back into live data on editor load,
// so the client never persists resolved references (only the token id).
Route::get('build-planner/references', [PlannerReferenceController::class, 'search'])
    ->middleware('throttle:60,1,references')
    ->name('planner.references');
Route::post('build-planner/references/resolve', [PlannerReferenceController::class, 'resolve'])
    ->middleware('throttle:60,1,references-resolve')
    ->name('planner.references.resolve');
// The item modifier picker: search the affixes a base can roll (grouped tier ladders),
// and resolve stored mod ids back to their live tier lines on editor load.
Route::get('build-planner/mods', [PlannerReferenceController::class, 'mods'])
    ->middleware('throttle:60,1,mods')
    ->name('planner.mods');
Route::post('build-planner/mods/resolve', [PlannerReferenceController::class, 'resolveMods'])
    ->middleware('throttle:60,1,mods-resolve')
    ->name('planner.mods.resolve');
// The whole guide as Markdown, for readers that run no JavaScript.
Route::get('build-planner/{plan:slug}.md', [PlannerController::class, 'showMarkdown'])
    ->whereAlphaNumeric('plan')
    ->name('planner.markdown');
Route::get('build-planner/{plan:slug}', [PlannerController::class, 'show'])
    ->middleware(NegotiateMarkdown::class)
    ->whereAlphaNumeric('slug')
    ->name('planner.show');
// A guide as a Path of Building code, open on the phase in `?phase=`.
Route::get('build-planner/{plan:slug}/pob', [PobExportController::class, 'plan'])
    ->middleware('throttle:30,1,pob-export')
    ->whereAlphaNumeric('plan')
    ->name('planner.pob');
Route::get('build-planner/{plan:slug}/edit', [PlannerController::class, 'edit'])
    ->whereAlphaNumeric('slug')
    ->name('planner.edit');
// A copy of a guide from an older game era, mapped onto the live data in the editor.
Route::get('build-planner/{plan:slug}/convert', [PlannerController::class, 'convert'])
    ->middleware('throttle:20,1,planner-convert')
    ->whereAlphaNumeric('slug')
    ->name('planner.convert');
// Verify the secret edit token (submitted in the form body, never a URL) and unlock the
// editor for this session. Throttled per IP so the token can't be brute-forced.
Route::post('build-planner/{plan:slug}/unlock', [PlannerController::class, 'unlock'])
    ->middleware('throttle:10,1,edit-token')
    ->whereAlphaNumeric('slug')
    ->name('planner.unlock');
Route::put('build-planner/{plan:slug}', [PlannerController::class, 'update'])
    ->middleware('throttle:20,1,planner-update')
    ->whereAlphaNumeric('slug')
    ->name('planner.update');

// Delete a build. The edit token is re-typed into the delete form and travels only in
// the request body (never a URL); throttled per IP like the unlock form.
Route::delete('build-planner/{plan:slug}', [PlannerController::class, 'destroy'])
    ->middleware('throttle:10,1,edit-token')
    ->whereAlphaNumeric('slug')
    ->name('planner.destroy');

// Internal record-count dashboard. No login system yet, so it sits behind
// HTTP Basic Auth (STATS_USER / STATS_PASS) instead of the auth guard.
Route::get('stats', [StatsController::class, 'index'])
    ->middleware('stats.auth')
    ->name('stats');

// Public page for building the new data-driven passive-tree renderer. `?from={slug}`
// seeds it with a shared build's allocation so the user can edit it as a snapshot.
Route::get('tree', [TreeController::class, 'index'])->name('tree');
// The passive tree of the Atlas: nothing of it is stored yet.
Route::inertia('atlas-tree', 'atlas')->name('atlas');
// Decode a PoB code/pobb.in link into the renderer's allocation (class +
// ascendancy + allocated node ids).
Route::post('tree/allocation', [TreeController::class, 'allocation'])->name('tree.allocation');
// The tree in the editor, saved or not, as a Path of Building code.
Route::post('tree/export', [PobExportController::class, 'treeDraft'])
    ->middleware('throttle:30,1,pob-export')
    ->name('tree.export');
// The item of a tree jewel stored as text alone, for the jewel editor to open on.
Route::post('tree/jewel-item', [TreeController::class, 'jewelItem'])
    ->middleware('throttle:60,1,jewel-read')
    ->name('tree.jewelItem');
// Save the current passive-tree allocation under a public slug and mint its secret
// edit token - same guest model as the build planner. Throttled per IP (guest
// action, no auth) so the endpoint can't be hammered to fill the table.
Route::post('tree/share', [SharedTreeController::class, 'store'])
    ->middleware('throttle:10,1,tree-store')
    ->name('shared.store');
// The machine-readable build document (class, ascendancy, named passives) for a
// shared build. Declared before the HTML viewer so the `.json` suffix wins, and
// the viewer's slug is constrained to alphanumerics so it never swallows it.
// Plain slug, not route-model binding: showJson serves a cached document and
// only touches the DB on a cache miss, so a hot build never re-reads the row.
Route::get('t/{slug}.json', [SharedTreeController::class, 'showJson'])
    ->whereAlphaNumeric('slug')
    ->name('shared.json');
// The whole tree as Markdown, for readers that run no JavaScript.
Route::get('t/{sharedTree}.md', [SharedTreeController::class, 'showMarkdown'])
    ->whereAlphaNumeric('sharedTree')
    ->name('shared.markdown');
// The read-only viewer for a shared build, resolved by its public slug.
Route::get('t/{sharedTree}', [SharedTreeController::class, 'show'])
    ->middleware(NegotiateMarkdown::class)
    ->whereAlphaNumeric('sharedTree')
    ->name('shared.show');
// A shared tree as a Path of Building code.
Route::get('t/{sharedTree}/pob', [PobExportController::class, 'tree'])
    ->middleware('throttle:30,1,pob-export')
    ->whereAlphaNumeric('sharedTree')
    ->name('shared.pob');
// The editor for a saved tree. Shows the unlock form until the session holds the
// verified edit token; legacy token-less shares bounce back to the viewer.
Route::get('t/{sharedTree}/edit', [SharedTreeController::class, 'edit'])
    ->whereAlphaNumeric('sharedTree')
    ->name('shared.edit');
// Verify the secret edit token (submitted in the form body, never a URL) and unlock
// the editor for this session. Throttled per IP so the token can't be brute-forced.
Route::post('t/{sharedTree}/unlock', [SharedTreeController::class, 'unlock'])
    ->middleware('throttle:10,1,edit-token')
    ->whereAlphaNumeric('sharedTree')
    ->name('shared.unlock');
Route::put('t/{sharedTree}', [SharedTreeController::class, 'update'])
    ->middleware('throttle:20,1,tree-update')
    ->whereAlphaNumeric('sharedTree')
    ->name('shared.update');
// Delete a saved tree. The edit token is re-typed into the delete form and travels
// only in the request body (never a URL); throttled per IP like the unlock form.
Route::delete('t/{sharedTree}', [SharedTreeController::class, 'destroy'])
    ->middleware('throttle:10,1,edit-token')
    ->whereAlphaNumeric('sharedTree')
    ->name('shared.destroy');

// Test-only harness for the class/ascendancy portrait snapshot test. Never
// exposed in production.
if (app()->environment('local', 'testing')) {
    Route::inertia('__test/class-portraits', 'test/class-portraits')
        ->name('test.class-portraits');
}
