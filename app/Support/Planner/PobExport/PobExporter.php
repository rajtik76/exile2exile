<?php

declare(strict_types=1);

namespace App\Support\Planner\PobExport;

use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\PobExportCode;
use App\Pob\PobName;
use App\Support\GameEra;
use App\Support\Markdown\ReferenceText;
use App\Support\Markdown\RolledMods;
use App\Support\Planner\GrantedSkills;
use App\Support\Planner\ItemLines;
use App\Support\Planner\PlanItemSchema;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobPlanMapper;
use App\Tree\AttributePicks;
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
    /** @var list<string> */
    private array $leftOut = [];

    private int $gemsWithoutLevel = 0;

    public function __construct(
        private readonly IconResolver $icons,
        private readonly ModCatalogue $mods,
        private readonly ClassCatalog $classes,
        private readonly TreeIndex $tree,
        private readonly GameEra $eras,
        private readonly GemLevels $levels,
        private readonly PobSkillGroups $skills,
        private readonly GrantedSkills $granted,
        private readonly AttributePicks $attributePicks,
    ) {}

    /**
     * @param  array<string, mixed>  $data  a canonical plan (see {@see PlanSchema::canonicalize})
     * @param  ?string  $openPhase  the id of the phase PoB opens on, else the one with the main skill group, else the last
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
        $openPhase ??= array_find($keys, static fn (string $key): bool => array_any($data['sections'][$key]['gems']['groups'], static fn (array $group): bool => isset($group['main'])));
        $active = array_search($openPhase, $keys, true);
        $active = $active === false ? count($keys) - 1 : $active;

        $texts = $this->itemTexts(array_map(static fn (string $key): array => $data['sections'][$key], $keys));
        $xml = $this->build(
            $data['build']['className'],
            $data['build']['ascendId'],
            $data['sections'][$keys[$active]]['gems']['characterLevel'],
            new PobNotes(new ReferenceText($this->icons), new TreeSummaryBuilder($this->tree, $this->classes))->of($title, $data, $phases),
            $data['build']['spectres'] ?? [],
            $data['build']['beastCompanions'] ?? [],
            $data['sections'][$keys[$active]]['gems']['attributes'] ?? null,
        );

        foreach ($phases as $key => $label) {
            $section = $data['sections'][$key];
            // The editor does not say which item grants a skill the author adds, as it does of a passive's.
            $section['gems']['groups'] = $this->granted->withCertain($section['gems']['groups'], $data['build'], $section, ['item']);
            $allocation = TreeAllocation::fromArray($section['tree']['allocation']);
            $this->gemsWithoutLevel += $this->skills->withoutLevel($section['gems']);

            $jewels = $this->jewels($xml, $texts, $allocation, $section['gems']['characterLevel'], $label);
            ['equipped' => $equipped, 'named' => $named] = $this->slots($xml, $texts, $section['items']['slots'], $section['gems'], $label);

            $xml->loadout(
                $label,
                $this->allocation($allocation, $section['tree']['questRewards'], $label),
                $jewels,
                $equipped,
                $this->skills->of($section['gems'], $named, $allocation->allocated),
                array_keys(array_intersect(PobPlanMapper::SLOT_MAP, $section['items']['offSlots'] ?? [])),
                $section['config'] ?? null,
                array_map(fn (?array $rune): string => PobName::of($this->icons->runeData($rune['id'] ?? null)['name'] ?? $rune['id'] ?? 'None'), $section['items']['bodyRunes'] ?? []),
                $this->attributePicks->names($allocation) + array_diff_key(array_intersect_key($section['tree']['attributeOptions'] ?? [], array_flip($allocation->allocated)), $allocation->attributeChoices),
                $section['items']['weaponSet'] ?? 1,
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

        $xml->loadout(null, $this->allocation($snapshot->allocation, $snapshot->questRewards, null), $this->jewels($xml, $texts, $snapshot->allocation, null, null), [], [], attributeOptions: $this->attributePicks->names($snapshot->allocation));

        return new PobExport(PobExportCode::encode($xml->toXml(0)), $this->leftOut);
    }

    /**
     * @param  list<string>  $spectres
     * @param  list<string>  $beastCompanions
     * @param  array{str: int, dex: int, int: int}|null  $attributes
     */
    private function build(?string $className, ?string $ascendId, ?int $level, string $notes, array $spectres = [], array $beastCompanions = [], ?array $attributes = null): PobBuildXml
    {
        $class = $this->classes->find($className)
            ?? throw new InvalidArgumentException('Pick a class before exporting the build.');
        $era = $this->eras->current()
            ?? throw new RuntimeException('The live game data belongs to no configured era; map its patch prefix in poe.eras.');

        $number = $class['integerId']
            ?? throw new RuntimeException('The class catalog has no `integerId`: extract the tree again.');

        return new PobBuildXml($class['name'], $number, $this->classes->ascendancy($class['name'], $ascendId), str_replace('.', '_', $era), $level, $notes, $spectres, $beastCompanions, $attributes);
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
     * The allocation as PoB saves it: with the passives quests granted among the others. A
     * passive that offers options and has none picked has none in PoB either, which the author
     * is told: the plan shows the first.
     *
     * @param  list<int>  $questRewards
     */
    private function allocation(TreeAllocation $allocation, array $questRewards, ?string $phase): TreeAllocation
    {
        $nodes = $allocation->allocated;
        // Path of Building has the option of an attribute passive by name, beside these.
        $choices = array_diff_key(array_intersect_key($allocation->variantChoices, array_flip($nodes)), $this->attributePicks->names($allocation));
        $index = $this->tree->nodes();

        foreach ($nodes as $node) {
            if (($index[$node]['variants'] ?? []) !== [] && ! isset($choices[$node])) {
                $this->leaveOut($phase, "{$index[$node]['name']}: no option of it is picked");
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
     * @return array{equipped: array<string, int>, named: array<string, string>} the items' ids by PoB's slot, and `<id>:<name>` by the planner's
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
        $named = [];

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

            $named[$slot] = "{$id}:".PobItemText::nameIn($text);

            // Its jewels are items beside it, in slots of their own.
            foreach (array_filter($item['jewels']) as $index => $jewel) {
                $equipped["{$names[$slot]} Jewel Socket ".($index + 1)] = $xml->item((string) $texts->of(PlanItemSchema::jewelAsItem($jewel), $characterLevel));
            }
        }

        return ['equipped' => $equipped, 'named' => $named];
    }

    private function leaveOut(?string $phase, string $what): void
    {
        $this->leftOut[] = $phase === null ? ucfirst($what) : "{$phase}: {$what}";
    }
}
