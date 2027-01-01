<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Filter\Custom\FilterCategory;
use App\Filter\Neversink\NeversinkFilterRepository;
use App\Filter\Neversink\NeversinkStrictness;
use App\Filter\Neversink\NeversinkStyle;
use App\Http\Requests\DestroyPlanRequest;
use App\Http\Requests\ImportPlanRequest;
use App\Http\Requests\PlanRequest;
use App\Http\Requests\StorePlanRequest;
use App\Http\Requests\UpdatePlanRequest;
use App\Models\BuildPlan;
use App\Pob\GameItemText;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Services\ArchivedGameData;
use App\Support\ArchivedBuild;
use App\Support\GameEra;
use App\Support\Markdown\BuildMarkdown;
use App\Support\Planner\ImportedCodes;
use App\Support\Planner\Matching\UniqueModMatcher;
use App\Support\Planner\PlanConversion;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\PlanReferences;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobPlanMapper;
use App\Support\Planner\Upgrades\LegacyUniqueMods;
use App\Tree\AllocatedGrants;
use App\Tree\AttributePicks;
use App\Tree\ClassCatalog;
use App\Tree\PhaseEquipment;
use App\Tree\RingSlots;
use App\Tree\TreeAllocation;
use App\Tree\TreeIndex;
use App\Tree\TreeJewelRules;
use App\Tree\WeaponSets;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The build planner: a guest authors a build guide (a description, plus per-phase
 * items/gems/tree lists with priorities and notes) and saves it under a public
 * slug. Editing is gated by a secret token handed back at creation - same
 * account-less guest model as {@see SharedTreeController}. The stored JSON shape
 * and all its rules live in {@see PlanSchema}.
 */
class PlannerController extends Controller
{
    /**
     * Length of the generated public slug. 12 base62 chars ≈ 71 bits - unguessable
     * with vanishing collision odds.
     */
    private const int SLUG_LENGTH = 12;

    /**
     * Length of the secret edit token. Longer than the slug: it is the only thing
     * standing between a public link and a mutable guide.
     */
    private const int TOKEN_LENGTH = 64;

    /** Wrong unlock attempts (per plan + IP) before a cool-off kicks in. */
    private const int UNLOCK_MAX_ATTEMPTS = 3;

    /** How long the unlock cool-off lasts once the attempt cap is hit, in seconds. */
    private const int UNLOCK_LOCK_SECONDS = 900;

    /**
     * The empty editor for a brand-new plan, seeded with only the first phase ("Act I").
     */
    public function create(TreeIndex $tree): Response
    {
        return Inertia::render('planner/edit', [
            'mode' => 'create',
            'slug' => null,
            'editToken' => null,
            'title' => '',
            'plan' => PlanSchema::blank(),
            'references' => (object) [],
            'mods' => (object) [],
            // A blank plan has no class yet, so there is nothing to label.
            'ascendancyName' => null,
            'skillLevelPassives' => $tree->skillLevelPassives(...),
        ]);
    }

    /**
     * Persist a new plan under a fresh slug, mint its secret edit token and send the
     * author to the editor with the token in hand. Shape and integrity live in
     * {@see StorePlanRequest} / {@see PlanSchema}.
     */
    public function store(StorePlanRequest $request, ImportedCodes $codes): RedirectResponse
    {
        return $this->persist($request, $request->title(), $request->planData(), $codes->columns($request->importId()));
    }

    /**
     * Import a Path of Building export (or pobb.in link) into the editor, WITHOUT
     * persisting anything. The decoded build is mapped into the planner's shape by
     * {@see PobPlanMapper} - class, ascendancy, passive tree, gem groups and equipment -
     * and handed back as JSON for the create editor to seed its local state from. The
     * plan only reaches the database when the author saves it (the normal store action),
     * so an import is throwaway until then and never leaves a stray row behind.
     * The code itself waits in {@see ImportedCodes} to be stored with it.
     * Resolution and validity are enforced in {@see ImportPlanRequest}.
     */
    public function import(ImportPlanRequest $request, PobPlanMapper $mapper, ClassCatalog $classes, ImportedCodes $codes): JsonResponse
    {
        $snapshot = $request->snapshot();
        $plan = PlanSchema::canonicalize($mapper->map($snapshot));

        return response()->json([
            'title' => $mapper->title($snapshot),
            'plan' => $plan,
            // The mapper stores GGG's internal ascendancy id; the editor labels the build
            // with the display name and never loads the tree just to resolve it.
            'ascendancyName' => $classes->ascendancyName($plan['build']['className'], $plan['build']['ascendId']),
            // What the import left off, for the editor to tell the author (read after map()):
            // lines the reverse-match could not resolve, by phase and slot, and the
            // loadouts and sets that became no phase.
            'dropped' => $mapper->droppedByPhase(),
            'leftOut' => $mapper->leftOut(),
            'importId' => $codes->remember($request->resolvedCode()),
        ]);
    }

    /**
     * A browser's draft of an older schema version in the current one, for the editor to show:
     * nothing is stored, and saving it is validated as any other plan.
     */
    public function upgradeDraft(Request $request): JsonResponse
    {
        $request->validate([
            'plan' => ['required', 'array'],
            'schemaVersion' => ['required', 'integer', 'between:'.PlanSchema::FIRST_DRAFT_VERSION.','.PlanSchema::CURRENT_VERSION],
            ...Arr::prependKeysWith(PlanRequest::contentRules(), 'plan.'),
        ]);

        $plan = $request->array('plan');
        $plan['sections'] = PlanRequest::withConfigAsSent($plan['sections'] ?? [], json_decode($request->getContent(), true)['plan']['sections'] ?? []);

        return response()->json(['plan' => PlanSchema::normalize($plan, $request->integer('schemaVersion'))]);
    }

    /**
     * An item copied from the game (Ctrl+C on it), read into the planner's shape for the
     * slot it is pasted in: its mods matched as an imported build's are, its references
     * and catalogue mods beside it, and its rune lines with every augment to find its runes
     * among. Whether the item is one the game can have is poe2-toolkit's rule
     * (`assembleItem`), checked by the editor before it takes it.
     */
    public function pasteItem(Request $request, GameItemText $parser, PobPlanMapper $mapper, IconResolver $icons, ModCatalogue $catalogue): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:20000'],
            'slot' => ['required', 'string', 'in:'.implode(',', PlanSchema::EQUIPMENT_SLOTS)],
        ]);

        try {
            $equipped = $parser->parse($validated['text']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['text' => $e->getMessage()]);
        }

        $item = PlanItemSchema::canonicalSlots([$validated['slot'] => $mapper->mapItem($equipped, $validated['slot'])])[$validated['slot']] ?? null;

        if ($item === null) {
            throw ValidationException::withMessages(['text' => 'The game data knows no item of this name.']);
        }

        $mods = [];

        foreach ($item['stats'] as $stat) {
            $mod = is_string($stat['modId']) ? $catalogue->resolve($stat['modId']) : null;

            if ($mod !== null) {
                $mods[$stat['modId']] = $mod;
            }
        }

        $runeLines = $parser->runeLines($validated['text']);
        $dropped = $mapper->droppedMods()[$validated['slot']] ?? [];
        $unsureBase = PobPlanMapper::unsureBase($equipped->baseType);

        return response()->json([
            'item' => $item,
            'dropped' => array_values(array_diff($dropped, [$unsureBase])),
            // Several bases of its name fit its text: the editor takes it and says so.
            'unsureBase' => in_array($unsureBase, $dropped, true) ? $equipped->baseType : null,
            // What was put on it over its own mods: one the data lacks stays as text.
            'enchantLines' => $equipped->enchants,
            // The rolls of its unique's lines no mod has, which stay as text too.
            'uniqueLines' => UniqueModMatcher::inPlaceOf(array_column($item['stats'], 'text'), $item['absentLines'] ?? []),
            'references' => (object) PlanReferences::resolveMap(['sections' => [['items' => ['slots' => [$item]]]]], $icons),
            'mods' => (object) $mods,
            // What its runes add and how many sockets hold them: the editor finds the runes
            // among every augment's (poe2-toolkit's augmentsFromLines), as the game names none.
            'runeLines' => $runeLines,
            'socketCount' => $equipped->socketCount ?? 0,
            'runes' => (object) ($runeLines !== [] ? $icons->runeReferences() : []),
        ]);
    }

    /**
     * Persist a plan under a fresh slug, mint its secret edit token and send the author to
     * the editor holding it. The unlock is remembered in the session so the author lands
     * straight in the editor without the token ever touching the URL - they must save the
     * token (shown once in the editor) to unlock again from another browser.
     *
     * @param  array<string, mixed>  $data  already-canonical plan JSON
     * @param  array{imported_code?: ?string, imported_at?: ?CarbonImmutable}  $importedFrom
     */
    private function persist(Request $request, string $title, array $data, array $importedFrom): RedirectResponse
    {
        $token = Str::random(self::TOKEN_LENGTH);

        $plan = BuildPlan::create([
            'slug' => $this->freshSlug(),
            'edit_token' => $token,
            'title' => $title,
            'schema_version' => PlanSchema::CURRENT_VERSION,
            'data' => $data,
            ...$importedFrom,
        ]);

        $request->session()->put($plan->unlockSessionKey(), $token);

        // The editor hands the token over once, right after this first save.
        Inertia::flash('firstSave', true);

        return to_route('planner.edit', ['plan' => $plan->slug]);
    }

    /**
     * The read-only guide, resolved by its public slug. An unknown slug 404s. A guide of
     * an older era is resolved against that era's archived catalogues, never the live ones.
     */
    public function show(BuildPlan $plan, IconResolver $icons, ModCatalogue $catalogue, NeversinkFilterRepository $filters, ClassCatalog $classes, ArchivedBuild $archived, ArchivedGameData $archives, TreeIndex $tree, WeaponSets $weaponSets, AttributePicks $attributePicks): Response|HttpResponse
    {
        // Record the visit so a future cleanup can prune guides nobody opens, without
        // touching `updated_at` or firing model events.
        $plan->forceFill(['last_viewed_at' => now()])->saveQuietly();

        $archive = $plan->isFromCurrentEra() ? null : $archives->forPatch($plan->game_patch);
        $data = PlanSchema::normalize($plan->data, $plan->schema_version, $archive?->grantedSkills());
        $data = $archive === null ? $attributePicks->withPicks($data) : $data;
        $description = Str::limit(trim((string) $data['description']), 160);

        if (! $plan->isFromCurrentEra()) {
            if ($archive === null) {
                return $archived->render('plan', $plan->slug, $plan->title, $data['build']['className'], $plan->game_patch, $description);
            }

            [$icons, $catalogue, $classes] = [$archive->icons, $archive->mods, $archive->classes];
        }

        // The costly props are closures: an open page polls the patch status every minute
        // (usePatchStatus), a partial reload that must not resolve the whole build again.
        return Inertia::render('planner/show', [
            'slug' => $plan->slug,
            'title' => $plan->title,
            'archive' => $archive?->toArray(),
            'plan' => $data,
            'references' => fn (): object => (object) PlanReferences::resolveMap($data, $icons),
            'mods' => fn (): object => (object) PlanReferences::resolveModMap($data, $catalogue),
            'phaseEquipment' => fn (): object => $this->phaseEquipment($data, new PhaseEquipment($archive->tree ?? $tree)),
            'thirdWeaponSets' => fn (): array => $this->sectionsWhereTree($data, ($archive === null ? $weaponSets : new WeaponSets($archive->tree, new AllocatedGrants($archive->tree)))->hasThirdSet(...)),
            'skillLevelPassives' => ($archive->tree ?? $tree)->skillLevelPassives(...),
            // Resolved here, not in the browser: the class/ascendancy label and its
            // backdrop art are above the fold, and the frontend's own lookup would
            // have to download the whole passive tree first (~450 kB gzipped) just to
            // turn a stored id into a name - delaying the page's largest paint on a
            // read-only guide that may never scroll to the tree at all.
            'ascendancyName' => $classes->ascendancyName($data['build']['className'], $data['build']['ascendId']),
            // Loot-filter theme palettes and strictness levels for the download panel's
            // live preview + pickers.
            // An old-era guide gets no loot filter: its item tiers belong to the live game.
            'filterThemes' => $archive === null ? NeversinkStyle::all() : [],
            'filterStrictness' => $archive === null ? NeversinkStrictness::all() : [],
            'filterCategories' => fn (): array|object => $archive === null ? $this->filterCategoriesByStrictness($filters) : (object) [],
            'meta' => [
                'title' => $archive === null ? $plan->title : "{$plan->title} (PoE2 {$archive->gameEra})",
                'description' => $description,
                'alternateMarkdown' => route('planner.markdown', $plan->slug),
            ],
        ]);
    }

    /**
     * The whole guide as Markdown, for readers that run no JavaScript.
     */
    public function showMarkdown(BuildPlan $plan, BuildMarkdown $markdown): HttpResponse
    {
        $plan->forceFill(['last_viewed_at' => now()])->saveQuietly();

        return $markdown->response($markdown->plan($plan), route('planner.show', $plan->slug));
    }

    /**
     * A copy of an older-era guide mapped onto the live catalogues, opened in the editor
     * as a new plan. The browser maps the passive trees; nothing is stored until saved.
     */
    public function convert(BuildPlan $plan, ArchivedGameData $archives, IconResolver $icons, ModCatalogue $catalogue, ClassCatalog $classes, TreeIndex $tree): Response
    {
        $archive = $plan->isFromCurrentEra() ? null : $archives->forPatch($plan->game_patch);

        abort_if($archive === null, 404);

        ['data' => $data, 'report' => $report] = new PlanConversion($archive, $icons, $catalogue, app(TreeJewelRules::class))
            ->convert(PlanSchema::normalize($plan->data, $plan->schema_version, $archive->grantedSkills()));

        return Inertia::render('planner/edit', [
            'mode' => 'create',
            'slug' => null,
            'editToken' => null,
            'title' => $plan->title,
            'plan' => $data,
            'references' => fn (): object => (object) PlanReferences::resolveMap($data, $icons),
            'mods' => fn (): object => (object) PlanReferences::resolveModMap($data, $catalogue),
            'ascendancyName' => $classes->ascendancyName($data['build']['className'], $data['build']['ascendId']),
            'skillLevelPassives' => $tree->skillLevelPassives(...),
            'conversion' => [...$archive->toArray(), 'slug' => $plan->slug, 'gear' => $report],
        ]);
    }

    /**
     * The editor for an existing plan. Reachable only once the session has been unlocked
     * with the secret token (via {@see unlock()}); otherwise it shows the unlock form
     * instead of the editor, so the public slug alone can't reach it. A legacy `?token=`
     * link is honoured once - it unlocks the session and redirects to the clean URL, so
     * the token never lingers in the address bar, history or server logs.
     */
    public function edit(BuildPlan $plan, Request $request, IconResolver $icons, ModCatalogue $catalogue, ClassCatalog $classes, WeaponSets $weaponSets, RingSlots $ringSlots, LegacyUniqueMods $legacy, TreeIndex $tree, AttributePicks $attributePicks): Response|RedirectResponse
    {
        // A plan from an older game era is read-only: it has no editor at all.
        if (! $plan->isFromCurrentEra()) {
            return to_route('planner.show', ['plan' => $plan->slug]);
        }

        $token = $request->query('token');

        if (is_string($token) && $plan->matchesEditToken($token)) {
            $request->session()->put($plan->unlockSessionKey(), $token);
        }

        // A wrong token leaves the URL too: it may be one typo away from the right one.
        if ($request->query->has('token')) {
            return to_route('planner.edit', ['plan' => $plan->slug]);
        }

        if (! $plan->isUnlockedIn($request->session())) {
            return Inertia::render('planner/unlock', [
                'slug' => $plan->slug,
                'title' => $plan->title,
                'className' => $plan->data['build']['className'] ?? null,
                'ascendId' => $plan->data['build']['ascendId'] ?? null,
            ]);
        }

        // A plan saved before schema v5 moves onto the unique definitions before it can be
        // edited: the editor would save its uniques without their stored lines.
        $legacy->upgrade($plan);
        $data = $attributePicks->withPicks(PlanSchema::normalize($plan->data, $plan->schema_version));

        return Inertia::render('planner/edit', [
            'mode' => 'edit',
            'slug' => $plan->slug,
            'editToken' => $plan->edit_token,
            'savedVersion' => $plan->savedVersion(),
            'title' => $plan->title,
            'plan' => $data,
            'references' => fn (): object => (object) PlanReferences::resolveMap($data, $icons),
            'mods' => fn (): object => (object) PlanReferences::resolveModMap($data, $catalogue),
            // The stored build's label, resolved server-side for the same reason as in
            // {@see show()}. The editor keeps it in state from here on, since a gallery
            // pick or a PoB import changes the build without a page load.
            'ascendancyName' => $classes->ascendancyName($data['build']['className'], $data['build']['ascendId']),
            // Phases whose stored tree grants a third weapon set, so the gear section
            // offers it before the (lazily loaded) tree arrives.
            'thirdWeaponSets' => fn (): array => $this->sectionsWhereTree($data, $weaponSets->hasThirdSet(...)),
            // Likewise the phases whose stored tree grants a third ring slot.
            'thirdRings' => fn (): array => $this->sectionsWhereTree($data, $ringSlots->hasThirdRing(...)),
            'phaseEquipment' => fn (): object => $this->phaseEquipment($data, new PhaseEquipment($tree)),
            'skillLevelPassives' => $tree->skillLevelPassives(...),
        ]);
    }

    /**
     * What each phase's stored tree and quest rewards let its gear use, by section key, for
     * the gear to draw before the (lazily loaded) tree arrives.
     *
     * @param  array<string, mixed>  $data
     */
    private function phaseEquipment(array $data, PhaseEquipment $equipment): object
    {
        return (object) array_map(
            static fn (array $section): array => $equipment->of(
                TreeAllocation::fromArray($section['tree']['allocation'] ?? []),
                $section['tree']['questRewards'] ?? [],
            ),
            $data['sections'],
        );
    }

    /**
     * The keys of the plan's sections whose tree allocation passes `$grants`.
     *
     * @param  array<string, mixed>  $data
     * @param  callable(TreeAllocation): bool  $grants
     * @return list<string>
     */
    private function sectionsWhereTree(array $data, callable $grants): array
    {
        $keys = [];

        foreach ($data['sections'] ?? [] as $key => $section) {
            $allocation = $section['tree']['allocation'] ?? null;

            if (is_array($allocation) && $grants(TreeAllocation::fromArray($allocation))) {
                $keys[] = (string) $key;
            }
        }

        return $keys;
    }

    /**
     * Verify the secret token submitted through the unlock form and, on success, remember
     * it in the session before sending the author into the editor. The token travels only
     * in this POST body - never a URL - and a wrong token bounces back with an error.
     */
    public function unlock(BuildPlan $plan, Request $request): RedirectResponse
    {
        abort_unless($plan->isFromCurrentEra(), 404);

        $validated = $request->validate([
            'token' => ['required', 'string'],
        ]);

        // Hard lock after a few wrong tries. The 64-char token is unbruteforceable, so
        // this is abuse/typo control rather than a real defence: three misses per plan+IP
        // buy a cool-off, and a correct unlock clears the counter.
        $throttleKey = "planner-unlock:{$plan->slug}|".$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::UNLOCK_MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'token' => "Too many attempts. Try again in {$seconds} seconds.",
            ]);
        }

        if (! $plan->matchesEditToken($validated['token'])) {
            RateLimiter::hit($throttleKey, self::UNLOCK_LOCK_SECONDS);

            return back()->withErrors(['token' => 'That edit token is not valid for this build.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->put($plan->unlockSessionKey(), $validated['token']);

        return to_route('planner.edit', ['plan' => $plan->slug]);
    }

    /**
     * Save an edit. The token is verified in {@see UpdatePlanRequest::authorize()};
     * the blob is canonicalised and re-stamped to the current schema version.
     */
    public function update(BuildPlan $plan, UpdatePlanRequest $request, GameEra $eras, ImportedCodes $codes): RedirectResponse
    {
        $plan->update([
            // Re-stamped with the live patch read here, never one the client sent.
            'game_patch' => $eras->livePatchOrFail(),
            'title' => $request->title(),
            'schema_version' => PlanSchema::CURRENT_VERSION,
            'data' => $request->planData(),
            // Left as it is unless the build was imported anew.
            ...$codes->columns($request->importId(), $plan->imported_code),
        ]);

        // No token in the redirect URL: the session is already unlocked (UpdatePlanRequest
        // required it), so re-appending the secret would only leak it into logs and history.
        return to_route('planner.edit', ['plan' => $plan->slug]);
    }

    /**
     * Delete a plan for good. Double-gated: {@see DestroyPlanRequest::authorize()}
     * requires the unlocked session, and the token re-typed into the delete form must
     * match - timing-safe, rate-limited like {@see unlock()} so a lingering unlock
     * can't be abused to guess a rotated token. The token arrives only in the POST
     * body and is never echoed, logged or flashed; the redirect carries none of it.
     */
    public function destroy(BuildPlan $plan, DestroyPlanRequest $request): RedirectResponse
    {
        $throttleKey = "planner-destroy:{$plan->slug}|".$request->ip();

        // Errors land back on the editor even when the Referer is stripped.
        $fallback = route('planner.edit', ['plan' => $plan->slug]);

        if (RateLimiter::tooManyAttempts($throttleKey, self::UNLOCK_MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back(fallback: $fallback)->withErrors([
                'token' => "Too many attempts. Try again in {$seconds} seconds.",
            ]);
        }

        if (! $plan->matchesEditToken($request->string('token')->toString())) {
            RateLimiter::hit($throttleKey, self::UNLOCK_LOCK_SECONDS);

            return back(fallback: $fallback)->withErrors(['token' => 'That edit token is not valid for this build.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->forget($plan->unlockSessionKey());
        $plan->delete();

        return to_route('planner.create');
    }

    /**
     * A random base62 slug no live row uses yet. Re-rolls rather than risk a
     * unique-constraint failure on insert.
     */
    private function freshSlug(): string
    {
        do {
            $slug = Str::random(self::SLUG_LENGTH);
        } while (BuildPlan::where('slug', $slug)->exists());

        return $slug;
    }

    /**
     * The Custom picker's categories per strictness level, keyed by the strictness slug.
     * Stricter NeverSink levels drop or pre-hide whole sections, so each level only lists
     * the categories that still have a visible block to toggle there. The default-style files
     * stand in for every style (block counts differ per style, but the per-category
     * availability comes out identical). The cache key carries the vendored files'
     * fingerprint, so a NeverSink update invalidates it even on persistent cache stores.
     *
     * @return array<string, list<array{value: string, label: string}>>
     */
    private function filterCategoriesByStrictness(NeversinkFilterRepository $filters): array
    {
        $key = 'planner.filter-categories.'.$filters->version(NeversinkStyle::default());

        return Cache::remember($key, now()->addDay(), static function () use ($filters): array {
            $map = [];

            foreach (NeversinkStrictness::cases() as $strictness) {
                $map[$strictness->value] = array_map(
                    static fn (FilterCategory $category): array => [
                        'value' => $category->value,
                        'label' => $category->label(),
                    ],
                    FilterCategory::availableIn($filters->body(NeversinkStyle::default(), $strictness)),
                );
            }

            return $map;
        });
    }
}
