<?php

declare(strict_types=1);

namespace App\Support\Planner\PobExport;

use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\PobExportCode;
use App\Support\GameEra;
use App\Support\Markdown\ReferenceText;
use App\Support\Markdown\RolledMods;
use App\Support\Planner\ItemLines;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobPlanMapper;
use App\Tree\ClassCatalog;
use App\Tree\TreeAllocation;
use App\Tree\TreeIndex;
use App\Tree\TreeSnapshot;
use App\Tree\TreeSummaryBuilder;
use InvalidArgumentException;
use RuntimeException;

/**
 * Exports a build plan or a passive tree of the live game era for Path of Building: the way
 * back of {@see PobPlanMapper}. Each phase becomes a loadout of its name.
 */
final class PobExporter
{
    /** The path most gems are under, for one the data no longer has: PoB then finds it by its name. */
    private const string GEM_PATH = 'Metadata/Items/Gems/';

    /** @var list<string> */
    private array $leftOut = [];

    private int $gemsWithoutLevel = 0;

    /**
     * What grants a skill in the loadout being put together, by its gem: PoB pairs a group
     * with its item or passive by them.
     *
     * @var array<string, list<array{source: string, slot: ?string}>>
     */
    private array $granted = [];

    public function __construct(
        private readonly IconResolver $icons,
        private readonly ModCatalogue $mods,
        private readonly ClassCatalog $classes,
        private readonly TreeIndex $tree,
        private readonly GameEra $eras,
        private readonly GemLevels $levels,
    ) {}

    /**
     * @param  array<string, mixed>  $data  a canonical plan (see {@see PlanSchema::canonicalize})
     * @param  ?string  $openPhase  the id of the phase PoB opens on, else the last one
     *
     * @throws InvalidArgumentException when the plan has no class yet
     */
    public function plan(string $title, array $data, ?string $openPhase = null): PobExport
    {
        $this->leftOut = [];
        $this->gemsWithoutLevel = 0;
        $phases = $data['mode'] === 'single'
            ? [PlanSchema::SINGLE_KEY => null]
            : self::titles(array_column($data['tabs'], 'label', 'id'));
        $keys = array_keys($phases);
        $active = array_search($openPhase, $keys, true);
        $active = $active === false ? count($keys) - 1 : $active;

        $texts = $this->itemTexts(array_map(static fn (string $key): array => $data['sections'][$key], $keys));
        $xml = $this->build(
            $data['build']['className'],
            $data['build']['ascendId'],
            $data['sections'][$keys[$active]]['gems']['characterLevel'],
            new PobNotes(new ReferenceText($this->icons), new TreeSummaryBuilder($this->tree, $this->classes))->of($title, $data, $phases),
        );

        foreach ($phases as $key => $label) {
            $section = $data['sections'][$key];
            $allocation = TreeAllocation::fromArray($section['tree']['allocation']);
            $this->granted = $this->grantedByTree($data['build'], $allocation);

            $xml->loadout(
                $label,
                $this->allocation($allocation, $section['tree']['questRewards']),
                $this->jewels($xml, $texts, $allocation, $section['gems']['characterLevel'], $label),
                $this->slots($xml, $texts, $section['items']['slots'], $section['gems'], $label),
                $this->gemGroups($section['gems']),
            );
        }

        if ($this->gemsWithoutLevel > 0) {
            $this->leaveOut(null, "{$this->gemsWithoutLevel} ".($this->gemsWithoutLevel === 1 ? 'gem has' : 'gems have').' no level in the plan; Path of Building gets the highest the character can use');
        }

        return new PobExport(PobExportCode::encode($xml->toXml($active)), $this->leftOut);
    }

    public function tree(TreeSnapshot $snapshot): PobExport
    {
        $this->leftOut = [];
        $xml = $this->build($snapshot->className, $snapshot->ascendId, null, '');
        $texts = $this->itemTexts([['tree' => ['allocation' => $snapshot->allocation->toArray()]]]);

        $xml->loadout(null, $this->allocation($snapshot->allocation, $snapshot->questRewards), $this->jewels($xml, $texts, $snapshot->allocation, null, null), [], []);

        return new PobExport(PobExportCode::encode($xml->toXml(0)), $this->leftOut);
    }

    private function build(?string $className, ?string $ascendId, ?int $level, string $notes): PobBuildXml
    {
        $class = $this->classes->find($className)
            ?? throw new InvalidArgumentException('Pick a class before exporting the build.');
        $era = $this->eras->current()
            ?? throw new RuntimeException('The live game data belongs to no configured era; map its patch prefix in poe.eras.');

        $number = $class['integerId']
            ?? throw new RuntimeException('The class catalog has no `integerId`: extract the tree again.');

        return new PobBuildXml($class['name'], $number, $this->classes->ascendancy($class['name'], $ascendId), str_replace('.', '_', $era), $level, $notes);
    }

    /**
     * The phases' names as titles Path of Building pairs sets by: each its own, and none with
     * an identifier in braces, which would pair by that alone.
     *
     * @param  array<string, string>  $labels
     * @return array<string, string>
     */
    private static function titles(array $labels): array
    {
        $titles = [];

        foreach ($labels as $id => $label) {
            $title = $label = strtr($label, '{}', '()');

            for ($number = 2; in_array($title, $titles, true); $number++) {
                $title = "{$label} ({$number})";
            }

            $titles[$id] = $title;
        }

        return $titles;
    }

    /**
     * The writer of item texts, with the lines of every item worded at once.
     *
     * @param  list<array<string, mixed>>  $sections
     */
    private function itemTexts(array $sections): PobItemText
    {
        $items = [];

        foreach ($sections as $section) {
            $items[] = $section['items']['slots'] ?? [];
            $items[] = array_filter(array_map(static fn (array $jewel): ?array => $jewel['item'] ?? null, $section['tree']['allocation']['jewels'] ?? []));
        }

        return new PobItemText($this->icons, $this->mods, new ItemLines($this->icons, RolledMods::of($items, $this->icons)), $this->levels);
    }

    /**
     * The allocation as PoB saves it: with the passives quests granted among the others, and
     * the option of every passive that offers some, the first where none was picked.
     *
     * @param  list<int>  $questRewards
     */
    private function allocation(TreeAllocation $allocation, array $questRewards): TreeAllocation
    {
        $nodes = $allocation->allocated;
        $choices = array_intersect_key($allocation->variantChoices, array_flip($nodes));
        $index = $this->tree->nodes();

        foreach ($nodes as $node) {
            $options = array_keys($index[$node]['variants'] ?? []);

            if ($options !== []) {
                $choices[$node] ??= $options[0];
            }
        }

        $rewards = $this->icons->questRewards();

        foreach ($questRewards as $reward) {
            $node = $rewards[$reward]['choiceOf'] ?? $reward;
            $nodes[] = $node;

            if ($node !== $reward) {
                $choices[$node] = $reward;
            }
        }

        return new TreeAllocation(
            allocated: array_values(array_unique($nodes)),
            attributeChoices: $allocation->attributeChoices,
            weaponSets: $allocation->weaponSets,
            variantChoices: $choices,
        );
    }

    /**
     * @return array<int, int> tree socket => item id
     */
    private function jewels(PobBuildXml $xml, PobItemText $texts, TreeAllocation $allocation, ?int $characterLevel, ?string $phase): array
    {
        $jewels = [];

        foreach ($allocation->jewels as $node => $jewel) {
            $text = isset($jewel['item']) ? $texts->of($jewel['item'], $characterLevel, radius: $jewel['radius'] ?? null) : PobItemText::ofShownJewel($jewel);

            if ($text === null) {
                $this->leaveOut($phase, 'a jewel of the passive tree without a base');

                continue;
            }

            $jewels[(int) $node] = $xml->item($text);
        }

        return $jewels;
    }

    /**
     * @param  array<string, array<string, mixed>>  $slots
     * @param  array{characterLevel: ?int, groups: list<array{gems: list<array<string, mixed>>, ...}>, ...}  $gems
     * @return array<string, int> PoB's slot => item id
     */
    private function slots(PobBuildXml $xml, PobItemText $texts, array $slots, array $gems, ?string $phase): array
    {
        $characterLevel = $gems['characterLevel'];
        $active = array_filter(array_map(static fn (array $group): ?array => $group['gems'][0] ?? null, $gems['groups']));
        $skills = array_column($active, 'id');
        $skillLevels = [];

        foreach ($active as $gem) {
            $skillLevels[$gem['id']] = max($skillLevels[$gem['id']] ?? 0, $gem['level'] ?? 0);
        }

        $names = array_flip(PobPlanMapper::SLOT_MAP);
        $equipped = [];

        foreach ($slots as $slot => $item) {
            $text = $texts->of($item, $characterLevel, $skills, skillLevels: $skillLevels);

            if ($text === null) {
                $this->leaveOut($phase, "{$names[$slot]}: an item without a base");

                continue;
            }

            $id = $equipped[$names[$slot]] = $xml->item($text);

            if (($base = $texts->untoldSkill($item, $skills)) !== null) {
                $this->leaveOut($phase, "{$names[$slot]}: which skill the {$base} grants");
            }

            if (($base = $texts->untoldBase($item)) !== null) {
                $this->leaveOut($phase, "{$names[$slot]}: which {$base} it is; Path of Building takes the first of that name");
            }

            foreach (PobItemText::skillsIn($text) as $skill) {
                $gemId = $this->icons->skillGemKey($skill);

                if ($gemId !== null) {
                    $this->granted[$gemId][] = ['source' => "Item:{$id}:".PobItemText::nameIn($text), 'slot' => $names[$slot]];
                }
            }

            // Its jewels are items beside it, in slots of their own.
            foreach (array_filter($item['jewels']) as $index => $jewel) {
                $equipped["{$names[$slot]} Jewel Socket ".($index + 1)] = $xml->item((string) $texts->of(self::jewelItem($jewel), $characterLevel));
            }
        }

        return $equipped;
    }

    /**
     * A jewel in an item in the shape of an item.
     *
     * @param  array<string, mixed>  $jewel
     * @return array<string, mixed>
     */
    private static function jewelItem(array $jewel): array
    {
        /** @var array<string, mixed> $item a jewel has a base */
        $item = PlanItemSchema::canonicalItem($jewel);

        return $item;
    }

    /**
     * @param  array{characterLevel: ?int, groups: list<array{gems: list<array{type: string, id: string, level?: int, quality?: int, corrupted?: true, levelFromCorruption?: int}>, ...}>, ...}  $section
     * @return list<array{gems: list<array{name: string, itemId: string, level: int, quality: int, corrupted: bool, levelFromCorruption: int}>, source: ?string, slot: ?string}>
     */
    private function gemGroups(array $section): array
    {
        $references = new ReferenceText($this->icons);
        $groups = [];

        foreach ($section['groups'] as $group) {
            $gems = [];

            foreach ($group['gems'] as $gem) {
                $isSupport = ! ($this->icons->gemLimits($gem['id'])['corruptible'] ?? true);
                $this->gemsWithoutLevel += isset($gem['level']) || $isSupport ? 0 : 1;
                $gems[] = [
                    'name' => $references->name($gem),
                    'itemId' => $this->icons->gemItemId($gem['id']) ?? self::GEM_PATH.$gem['id'],
                    'level' => $gem['level'] ?? ($isSupport ? 1 : $this->levels->usable($gem['id'], $section['characterLevel'])),
                    'quality' => $gem['quality'] ?? 0,
                    'corrupted' => $gem['corrupted'] ?? false,
                    'levelFromCorruption' => $gem['levelFromCorruption'] ?? 0,
                ];
            }

            $source = isset($group['gems'][0]) ? $this->takeGrant($group['gems'][0]['id']) : null;
            $groups[] = ['gems' => $gems, 'source' => $source['source'] ?? null, 'slot' => $source['slot'] ?? null];
        }

        return $groups;
    }

    /**
     * @param  array{className: ?string, ascendId: ?string}  $build
     * @return array<string, list<array{source: string, slot: null}>>
     */
    private function grantedByTree(array $build, TreeAllocation $allocation): array
    {
        $ascendancy = $this->classes->ascendancy($build['className'], $build['ascendId'])['id'] ?? null;
        $granted = [];

        foreach ($this->icons->ascendancySkills($ascendancy, $allocation->allocated, $allocation->variantChoices) as $node => $gemId) {
            $granted[$gemId][] = ['source' => "Tree:{$node}", 'slot' => null];
        }

        return $granted;
    }

    /**
     * What grants the gem's skill, each of its sources once.
     *
     * @return array{source: string, slot: ?string}|null
     */
    private function takeGrant(string $gemId): ?array
    {
        $sources = $this->granted[$gemId] ?? [];
        $source = array_shift($sources);
        $this->granted[$gemId] = $sources;

        return $source;
    }

    private function leaveOut(?string $phase, string $what): void
    {
        $this->leftOut[] = $phase === null ? ucfirst($what) : "{$phase}: {$what}";
    }
}
