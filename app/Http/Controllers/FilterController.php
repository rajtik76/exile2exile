<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Economy\PriceBook;
use App\Filter\Build\BuildFilterBuilder;
use App\Filter\Custom\CustomFilterTransformer;
use App\Filter\Custom\FilterCategory;
use App\Filter\Economy\EconomyFilterBuilder;
use App\Filter\FilterBlock;
use App\Filter\Neversink\NeversinkFilterRepository;
use App\Filter\Neversink\NeversinkPreviewBuilder;
use App\Filter\Neversink\NeversinkStrictness;
use App\Filter\Neversink\NeversinkStyle;
use App\Filter\Neversink\NeversinkStyleExtractor;
use App\Filter\Neversink\NeversinkStyleTheme;
use App\Models\BuildPlan;
use App\Models\EconomyPrice;
use App\Support\Planner\PlanSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;
use ZipArchive;

/**
 * Serves generated in-game loot filters. Every filter starts from a vendored NeverSink filter
 * ({@see NeversinkFilterRepository}) - so with no app overrides it behaves exactly like
 * NeverSink's - and the app then prepends override blocks that edit only what to highlight,
 * driven by the cached poe2scout economy ({@see EconomyPrice}) and, for a build's own filter,
 * the saved build. The overrides win via the game's first-match-wins rule; the rest of the
 * NeverSink file is untouched and styled 1:1 in the chosen NeverSink theme. Several strictness
 * levels at once download as a ZIP of their filters.
 */
class FilterController extends Controller
{
    /**
     * Stream the economy-only filter for a league: a NeverSink filter with the app's live
     * poe2scout highlights prepended. The league defaults to the configured/most-stocked one;
     * an unknown `?league=` or an empty snapshot 404s.
     */
    public function economy(Request $request, NeversinkFilterRepository $repo, EconomyFilterBuilder $economy): Response
    {
        $league = $this->resolveLeague($request->query('league'));

        abort_if($league === null, 404, 'No economy data is available yet.');

        $style = $this->resolveStyle($request->query('theme'));
        $disabled = $this->resolveDisabledCategories($request->query('off'));
        $prices = PriceBook::forLeague($league);
        $files = [];

        foreach ($this->resolveStrictnessLevels($request->query('strictness')) as $strictness) {
            [$filter, $applied] = $this->compose($repo, $style, $strictness, $economy, $prices, disabled: $disabled);
            $files[$this->filterName('Exile to Exile', null, $style, $strictness, $applied)] = $filter;
        }

        return $this->download($files, $this->archiveName('Exile to Exile', null, $style));
    }

    /**
     * Stream a build's own filter: the NeverSink base with the app's economy highlights and
     * the build-aware overlay (bases and mods the build wants) prepended. A plan from an
     * older game era has none: its bases and mods belong to that era's data, not the live
     * catalogues the overlay is built from.
     */
    public function build(Request $request, BuildPlan $plan, NeversinkFilterRepository $repo, EconomyFilterBuilder $economy, BuildFilterBuilder $buildAware): Response
    {
        abort_unless($plan->isFromCurrentEra(), 404);

        $style = $this->resolveStyle($request->query('theme'));
        $league = $this->resolveLeague($request->query('league'));
        $disabled = $this->resolveDisabledCategories($request->query('off'));

        $planData = PlanSchema::normalize($plan->data, $plan->schema_version);

        $prices = $league === null ? null : PriceBook::forLeague($league);
        $phase = $request->query('phase');
        $files = [];

        foreach ($this->resolveStrictnessLevels($request->query('strictness')) as $strictness) {
            [$filter, $applied] = $this->compose($repo, $style, $strictness, $economy, $prices, $buildAware, $planData, $plan->title, $disabled);
            $files[$this->filterName($plan->title, $phase, $style, $strictness, $applied)] = $filter;
        }

        return $this->download($files, $this->archiveName($plan->title, $phase, $style));
    }

    /**
     * Sample labels for the on-page preview of a theme and strictness, read from the vendored
     * NeverSink filter so the preview shows exactly how drops look under that pick. Custom
     * category picks (`?off=`) are applied to the body the same way the download does; the
     * economy/build override highlights layered on top of a download are not simulated here.
     */
    public function preview(Request $request, NeversinkFilterRepository $repo, NeversinkPreviewBuilder $preview): JsonResponse
    {
        $style = $this->resolveStyle($request->query('theme'));
        $strictness = $this->resolveStrictness($request->query('strictness'));
        $disabled = $this->resolveDisabledCategories($request->query('off'));

        $custom = (new CustomFilterTransformer)->apply($repo->body($style, $strictness), $disabled);

        return response()->json([
            'labels' => $preview->labels($custom->body),
        ]);
    }

    /**
     * Compose the final filter: the app's override blocks (economy, then the build overlay)
     * prepended above the verbatim NeverSink body. The overrides are styled 1:1 from the same
     * NeverSink file, so they read as NeverSink's own tiers. With Custom category picks the
     * body's blocks in disabled categories are flipped to Hide ({@see CustomFilterTransformer})
     * and the economy overlay skips their base types - a pick is the player's word, live
     * prices never re-show a hidden category. Only the build overlay always stays on top.
     *
     * Returns the filter text plus the picks that actually flipped something at this
     * strictness, so the banner and file name never claim a hide that did not happen.
     *
     * @param  array<string, mixed>|null  $planData
     * @param  list<FilterCategory>  $disabled
     * @return array{string, list<FilterCategory>}
     */
    private function compose(
        NeversinkFilterRepository $repo,
        NeversinkStyle $style,
        NeversinkStrictness $strictness,
        EconomyFilterBuilder $economy,
        ?PriceBook $prices,
        ?BuildFilterBuilder $buildAware = null,
        ?array $planData = null,
        ?string $buildName = null,
        array $disabled = [],
    ): array {
        $body = $repo->body($style, $strictness);
        $extractor = new NeversinkStyleExtractor($body);

        $custom = (new CustomFilterTransformer)->apply($body, $disabled);
        $body = $custom->body;

        $currencyTheme = NeversinkStyleTheme::currency($extractor);
        $uniqueTheme = NeversinkStyleTheme::unique($extractor);
        $buildTheme = NeversinkStyleTheme::build($extractor);

        /** @var list<FilterBlock> $overlay */
        $overlay = [];

        if ($buildAware !== null && $planData !== null) {
            $overlay = [
                ...$overlay,
                ...$buildAware->blocks($planData, $buildTheme, $this->buildFloor($strictness)),
            ];
        }

        if ($prices !== null) {
            $overlay = [
                ...$overlay,
                ...$economy->blocks($prices, $currencyTheme, $uniqueTheme, $custom),
            ];
        }

        $sections = [$this->overlayHeader($style, $strictness, $prices?->league(), $buildName, $custom->applied)];

        foreach ($overlay as $block) {
            $sections[] = $block->render();
        }

        $sections[] = $body;

        return [implode("\n\n", $sections), $custom->applied];
    }

    /**
     * The banner that opens the app's override section, above NeverSink's own file. Carries the
     * project name and URL, the build it was made for and the generation date, and credits
     * NeverSink and its MIT licence, since the body below is theirs.
     *
     * @param  list<FilterCategory>  $disabled
     */
    private function overlayHeader(NeversinkStyle $style, NeversinkStrictness $strictness, ?string $league, ?string $buildName, array $disabled = []): string
    {
        $lines = [
            '#===============================================================================',
            '# '.config()->string('app.name').' - loot filter',
            '# '.config()->string('app.url'),
        ];

        if ($buildName !== null && trim($buildName) !== '') {
            $lines[] = '# Build: '.trim($buildName);
        }

        $lines[] = '# Generated: '.now()->format('Y-m-d H:i:s T');
        $lines[] = "# Theme: {$style->label()}  |  Strictness: {$strictness->label()}".($league === null ? '' : "  |  League: {$league}");

        if ($disabled !== []) {
            $lines[] = '# Hidden categories: '.implode(', ', array_map(
                static fn (FilterCategory $category): string => $category->label(),
                $disabled,
            ));
        }

        $lines[] = '#';
        $lines[] = '# Built on NeverSink\'s Indepth Loot Filter for Path of Exile 2, used under the MIT';
        $lines[] = '# License (Copyright (c) 2026 NeverSink). The blocks in this section override what';
        $lines[] = '# to highlight, from live poe2scout prices and your build; everything below is';
        $lines[] = '# NeverSink\'s filter, unchanged.';
        $lines[] = '# NeverSink: https://github.com/NeverSinkDev/NeverSink-Filter-for-PoE2';
        $lines[] = '#===============================================================================';

        return implode("\n", $lines);
    }

    /**
     * The one filter as the plain-text file the player drops into their PoE2 config folder,
     * several as a ZIP of such files.
     *
     * @param  non-empty-array<string, string>  $files  filter name => filter text
     */
    private function download(array $files, string $archiveName): Response
    {
        if (count($files) > 1) {
            return response($this->zip($files), 200, [
                'Content-Type' => 'application/zip',
                'Content-Disposition' => "attachment; filename=\"{$archiveName}.zip\"",
            ]);
        }

        $name = array_key_first($files);

        return response($files[$name], 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$name}.filter\"",
        ]);
    }

    /** @param  non-empty-array<string, string>  $files  filter name => filter text */
    private function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'filters');
        throw_if($path === false, RuntimeException::class, 'No temporary file for the filters.');

        try {
            $zip = new ZipArchive;
            throw_if($zip->open($path, ZipArchive::OVERWRITE) !== true, RuntimeException::class, 'The ZIP of the filters cannot be opened.');

            foreach ($files as $name => $filter) {
                $zip->addFromString("{$name}.filter", $filter, ZipArchive::FL_ENC_UTF_8);
            }

            throw_if(! $zip->close(), RuntimeException::class, 'The ZIP of the filters cannot be written.');

            return (string) file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    /**
     * A readable download basename. Path of Exile 2 shows the file name as the filter's name
     * in-game, so keep it human ("Cold Witch - Early Endgame (Cobalt, Strict)"); custom
     * category picks are flagged as "Strict custom".
     *
     * @param  list<FilterCategory>  $disabled
     */
    private function filterName(string $title, mixed $phase, NeversinkStyle $style, NeversinkStrictness $strictness, array $disabled = []): string
    {
        $strictnessLabel = $strictness->label().($disabled === [] ? '' : ' custom');

        return $this->fileName($title, $phase, "{$style->label()}, {$strictnessLabel}");
    }

    /** The name of the ZIP of several strictness levels: the filters' own, less the strictness. */
    private function archiveName(string $title, mixed $phase, NeversinkStyle $style): string
    {
        return $this->fileName($title, $phase, $style->label());
    }

    private function fileName(string $title, mixed $phase, string $variant): string
    {
        $name = trim($title) !== '' ? trim($title) : 'Exile to Exile';

        if (is_string($phase) && trim($phase) !== '') {
            $name .= ' - '.trim($phase);
        }

        return trim((string) preg_replace('#[/\\\\:*?"<>|]+#', ' ', "{$name} ({$variant})"));
    }

    private function resolveStyle(mixed $requested): NeversinkStyle
    {
        return is_string($requested) ? NeversinkStyle::tryFrom($requested) ?? NeversinkStyle::default() : NeversinkStyle::default();
    }

    private function resolveStrictness(mixed $requested): NeversinkStrictness
    {
        return is_string($requested) ? NeversinkStrictness::tryFrom($requested) ?? NeversinkStrictness::default() : NeversinkStrictness::default();
    }

    /**
     * The strictness levels to download: `?strictness=` is a comma-separated list of slugs.
     * Unknown ones are ignored; with none left it is the default level.
     *
     * @return non-empty-list<NeversinkStrictness>
     */
    private function resolveStrictnessLevels(mixed $requested): array
    {
        $slugs = is_string($requested) ? array_map(trim(...), explode(',', $requested)) : [];

        $levels = array_values(array_filter(
            NeversinkStrictness::cases(),
            static fn (NeversinkStrictness $level): bool => in_array($level->value, $slugs, true),
        ));

        return $levels === [] ? [NeversinkStrictness::default()] : $levels;
    }

    /**
     * The Custom picks: `?off=` is a comma-separated list of category slugs to hide on top of
     * the chosen strictness. Unknown slugs are ignored, so a stale bookmarked URL still works.
     *
     * @return list<FilterCategory>
     */
    private function resolveDisabledCategories(mixed $requested): array
    {
        if (! is_string($requested) || trim($requested) === '') {
            return [];
        }

        $categories = [];

        foreach (explode(',', $requested) as $slug) {
            $category = FilterCategory::tryFrom(trim($slug));

            if ($category !== null && ! in_array($category, $categories, true)) {
                $categories[] = $category;
            }
        }

        return $categories;
    }

    /** The UnidentifiedItemTier floor for the build's base-upgrade highlight, rising with strictness. */
    private function buildFloor(NeversinkStrictness $strictness): int
    {
        return match (true) {
            $strictness->level() >= 4 => 4,
            $strictness->level() >= 2 => 3,
            default => 2,
        };
    }

    /**
     * The league to build for: a valid explicit request wins; otherwise the first configured
     * league that has cached prices, falling back to the most-stocked league. Null when no
     * league has any prices yet.
     */
    private function resolveLeague(mixed $requested): ?string
    {
        /** @var list<string> $available */
        $available = EconomyPrice::query()->distinct()->pluck('league')->all();

        if ($available === []) {
            return null;
        }

        if (is_string($requested) && $requested !== '') {
            return in_array($requested, $available, true) ? $requested : null;
        }

        /** @var list<string> $configured */
        $configured = config()->array('poe.economy.leagues');

        foreach ($configured as $league) {
            if (in_array($league, $available, true)) {
                return $league;
            }
        }

        $mostStocked = EconomyPrice::query()
            ->getQuery()
            ->select('league')
            ->groupBy('league')
            ->orderByRaw('count(*) desc')
            ->value('league');

        return is_string($mostStocked) ? $mostStocked : null;
    }
}
