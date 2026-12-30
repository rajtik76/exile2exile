<?php

declare(strict_types=1);

namespace App\Support\Markdown;

use App\Models\BuildPlan;
use App\Models\SharedTree;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Services\ArchivedGameData;
use App\Support\GameEra;
use App\Support\Planner\GemValues;
use App\Support\Planner\ItemLines;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\ShownItemLines;
use App\Tree\AttributePicks;
use App\Tree\ClassCatalog;
use App\Tree\TreeAllocation;
use App\Tree\TreeIndex;
use App\Tree\TreeSnapshot;
use App\Tree\TreeSummaryBuilder;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * A finished build as one Markdown document, so AI agents and other readers that run no
 * JavaScript get all of it. A build of an older game era is named by that era's archived
 * data; one whose era was never archived keeps only what the author wrote.
 */
final readonly class BuildMarkdown
{
    public function __construct(
        private GameEra $eras,
        private ArchivedGameData $archives,
        private IconResolver $icons,
        private ModCatalogue $mods,
        private ClassCatalog $classes,
        private TreeIndex $tree,
    ) {}

    public function response(string $markdown, string $pageUrl): Response
    {
        return response($markdown."\n")
            ->header('Content-Type', 'text/markdown; charset=UTF-8')
            ->header('Link', "<{$pageUrl}>; rel=\"canonical\"");
    }

    public function plan(BuildPlan $plan): string
    {
        $data = PlanSchema::normalize($plan->data, $plan->schema_version);
        $build = $data['build'];
        $catalogues = $this->catalogues($plan->game_patch);
        $references = new ReferenceText($catalogues['icons'] ?? $this->icons);

        $blocks = [
            '# '.(Str::squish($plan->title) ?: 'Untitled build'),
            $this->facts($build['className'], $catalogues === null ? null : $catalogues['classes']->ascendancyName($build['className'], $build['ascendId']), $plan->game_patch, route('planner.show', $plan->slug)),
        ];

        if (trim($data['description']) !== '') {
            $blocks[] = "## Description\n\n".$references->prose($data['description']);
        }

        if ($catalogues === null) {
            return implode("\n\n", [...$blocks, self::unarchived()]);
        }

        $data = new AttributePicks($catalogues['tree'])->withPicks($data);
        $trees = new TreeSummaryBuilder($catalogues['tree'], $catalogues['classes']);
        $phases = $data['mode'] === 'single'
            ? [['id' => PlanSchema::SINGLE_KEY, 'label' => 'Build']]
            : $data['tabs'];
        $slots = array_map(static fn (array $phase): array => $data['sections'][$phase['id']]['items']['slots'], $phases);
        $lines = new ItemLines($catalogues['icons'], RolledMods::of($slots, $catalogues['icons']));
        $equipment = new EquipmentMarkdown($catalogues['icons'], $references, $lines, new ShownItemLines($catalogues['icons'], $catalogues['mods'], $lines));

        foreach ($phases as $phase) {
            $section = $data['sections'][$phase['id']];
            $allocation = TreeAllocation::fromArray($section['tree']['allocation']);
            $snapshot = new TreeSnapshot((string) $build['className'], $build['ascendId'], $allocation);

            array_push(
                $blocks,
                '## '.Str::squish($phase['label']),
                ...self::section('Equipment', $equipment->render($section['items']['slots']), $references->prose($section['items']['notes'])),
                ...self::section('Skill gems', self::gems($section['gems'], $references), $references->prose($section['gems']['notes'])),
                ...self::section('Passive tree', PassiveTreeMarkdown::render($trees->build($snapshot), $allocation, $trees->ascendancyPassives($snapshot), $catalogues['tree']->nodes(), $section['tree']['notablePriority']).self::questRewards($section['tree']['questRewards'], $catalogues['tree']), $references->prose($section['tree']['notes'])),
            );
        }

        return implode("\n\n", $blocks);
    }

    public function tree(SharedTree $sharedTree): string
    {
        $build = $sharedTree->build;
        $catalogues = $this->eras->isLive($sharedTree->game_patch)
            ? ['tree' => $this->tree, 'classes' => $this->classes]
            : $this->archives->treeForPatch($sharedTree->game_patch);
        $url = route('shared.show', $sharedTree->slug);

        if ($catalogues === null) {
            return implode("\n\n", [
                "# {$build->className} passive tree",
                $this->facts($build->className, null, $sharedTree->game_patch, $url),
                self::unarchived(),
            ]);
        }

        $trees = new TreeSummaryBuilder($catalogues['tree'], $catalogues['classes']);
        $summary = $trees->build($build);

        return implode("\n\n", [
            '# '.($summary->ascendancy ?? $summary->class).' passive tree',
            $this->facts($summary->class, $summary->ascendancy, $sharedTree->game_patch, $url),
            PassiveTreeMarkdown::render($summary, $build->allocation, $trees->ascendancyPassives($build), $catalogues['tree']->nodes()).self::questRewards($build->questRewards, $catalogues['tree']),
        ]);
    }

    /**
     * The game data a build of the patch is named by, or null when its era has none.
     *
     * @return array{icons: IconResolver, mods: ModCatalogue, classes: ClassCatalog, tree: TreeIndex}|null
     */
    private function catalogues(string $gamePatch): ?array
    {
        if ($this->eras->isLive($gamePatch)) {
            return ['icons' => $this->icons, 'mods' => $this->mods, 'classes' => $this->classes, 'tree' => $this->tree];
        }

        $archive = $this->archives->forPatch($gamePatch);

        return $archive === null ? null : ['icons' => $archive->icons, 'mods' => $archive->mods, 'classes' => $archive->classes, 'tree' => $archive->tree];
    }

    private function facts(?string $className, ?string $ascendancy, string $gamePatch, string $url): string
    {
        $era = $this->eras->forPatch($gamePatch);
        $version = $era === null ? "patch {$gamePatch}" : trim("{$era} {$this->eras->nameOf($era)}");

        return implode("\n", EquipmentMarkdown::bullets([
            'Game: Path of Exile 2, '.$version,
            'Class: '.($className ?: 'not chosen'),
            $ascendancy === null ? '' : "Ascendancy: {$ascendancy}",
            "Page: {$url}",
        ]));
    }

    /**
     * The passives quests granted, each with its lines; one the data lacks is left out.
     *
     * @param  list<int>  $ids
     */
    private static function questRewards(array $ids, TreeIndex $tree): string
    {
        $rewards = array_intersect_key($tree->questRewards(), array_flip($ids));

        return $rewards === [] ? '' : "\n\nQuest rewards:\n\n".implode("\n", EquipmentMarkdown::bullets(array_map(
            static fn (array $reward): string => $reward['name'].($reward['stats'] === [] ? '' : ': '.implode(', ', $reward['stats'])),
            array_values($rewards),
        )));
    }

    /**
     * @return list<string>
     */
    private static function section(string $title, string $content, string $notes): array
    {
        return array_values(array_filter([
            "### {$title}",
            $content === '' && $notes === '' ? 'Nothing here.' : $content,
            $notes === '' ? '' : "Author's notes:\n\n{$notes}",
        ], static fn (string $block): bool => $block !== ''));
    }

    /**
     * Each group's first gem is the skill, the rest its supports; a meta gem holds other
     * skills beside them.
     *
     * @param  array{characterLevel: ?int, groups: list<array{id: string, gems: non-empty-list<array{type: string, id: string, level?: int, quality?: int, corrupted?: true, levelFromCorruption?: int}>}>}  $section
     */
    private static function gems(array $section, ReferenceText $references): string
    {
        $lines = $section['characterLevel'] === null ? [] : ["Character level: {$section['characterLevel']}"];

        foreach ($section['groups'] as $group) {
            $socketed = array_slice($group['gems'], 1);
            $line = self::gem($group['gems'][0], $references);

            foreach ([
                'socketed skills' => array_filter($socketed, $references->isSkill(...)),
                'supports' => array_filter($socketed, static fn (array $gem): bool => ! $references->isSkill(['type' => $gem['type'], 'id' => $gem['id']])),
            ] as $label => $gems) {
                $line .= $gems === [] ? '' : " - {$label}: ".implode(', ', array_map(static fn (array $gem): string => self::gem($gem, $references), $gems));
            }

            $lines[] = $line;
        }

        return implode("\n", EquipmentMarkdown::bullets($lines));
    }

    /**
     * A gem by its name, with the level it works at, its quality and corruption where the
     * author gave them.
     *
     * @param  array{type: string, id: string, level?: int, quality?: int, corrupted?: true, levelFromCorruption?: int}  $gem
     */
    private static function gem(array $gem, ReferenceText $references): string
    {
        $values = GemValues::text(GemValues::canonical($gem));

        return $references->name($gem).($values === '' ? '' : " ({$values})");
    }

    private static function unarchived(): string
    {
        return 'This build was made on an older version of the game whose data is no longer available, so its items, gems and passives cannot be listed.';
    }
}
