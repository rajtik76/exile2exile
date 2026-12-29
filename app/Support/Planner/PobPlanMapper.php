<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\EquippedItem;
use App\Pob\Data\Gem;
use App\Pob\GameData\EnchantCatalog;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\Uniques\UniquePicks;
use App\Support\Markdown\RolledMods;
use App\Support\Planner\Matching\AffixMatcher;
use App\Support\Planner\Matching\EnchantMatcher;
use App\Support\Planner\Matching\ModLineText;
use App\Support\Planner\Matching\ModMagnitudes;
use App\Support\Planner\Matching\UniqueModMatcher;
use App\Support\Planner\Matching\WordedTags;
use App\Tree\ClassCatalog;
use App\Tree\RingSlots;
use App\Tree\TreeAllocation;
use App\Tree\TreeIndex;
use App\Tree\TreeJewelRules;
use App\Tree\TreeJewels;
use Illuminate\Support\Str;

/**
 * Turns a decoded {@see BuildSnapshot} (from a PoB export or pobb.in link) into the
 * build planner's stored JSON shape - a fresh plan carrying the build's class/ascendancy,
 * its passive-tree allocation, its gem groups and its equipment: a phase for each loadout
 * of an export with more of them, single-mode otherwise.
 *
 * The mapping is exact where the snapshot already carries GGPK identifiers (passive
 * node ids, gem ids, base-type and rune names) and best-effort where it carries only
 * PoB's rendered mod text: an item's author modifiers are reverse-matched against the
 * GGPK affix catalogue ({@see AffixMatcher} over {@see ModCatalogue}), each match frozen
 * into a full snapshot rather than a live id reference. A line that doesn't resolve to a
 * known affix with an in-range roll is not dropped either - it is stored as a plain-text
 * stat (no modId, just the literal wording), so the produced plan is always valid (it
 * passes the same {@see PlanSchema}/{@see ModCatalogue} rules the editor enforces) without
 * ever silently losing what the author's item actually carries. Uniques carry their own
 * mods in-game, so their author-mod lines are matched against the synced unique catalogue
 * instead ({@see UniqueModMatcher}).
 *
 * The result is pre-canonical: the caller runs it through {@see PlanSchema::canonicalize}
 * before storing, which drops empty items/slots and normalises everything else.
 *
 * @phpstan-import-type QualityType from EnchantCatalog
 */
final class PobPlanMapper
{
    private const string DESCRIPTION = 'Imported from Path of Building.';

    /** What the import reports of the gems is under, beside the slots. */
    private const string GEMS = 'Gems';

    private const string TREE = 'Passive tree';

    private const string BODY_RUNES = 'Runes on the body';

    /** PoB's slot for the ring a tree node grants ("+1 Ring Slot"). */
    private const string THIRD_RING = 'Ring 3';

    /**
     * PoB's equipment slot names mapped to the planner's slot keys. An item in any other
     * (a fourth charm, a limb) has no home in the planner's paper doll and is reported.
     *
     * @var array<string, string>
     */
    public const array SLOT_MAP = [
        'Weapon 1' => 'weapon1',
        'Weapon 2' => 'weapon2',
        'Weapon 1 Swap' => 'weapon1swap',
        'Weapon 2 Swap' => 'weapon2swap',
        'Weapon 1 Set 3' => 'weapon1set3',
        'Weapon 2 Set 3' => 'weapon2set3',
        'Helmet' => 'helmet',
        'Body Armour' => 'body',
        'Gloves' => 'gloves',
        'Boots' => 'boots',
        'Amulet' => 'amulet',
        'Ring 1' => 'ring1',
        'Ring 2' => 'ring2',
        self::THIRD_RING => 'ring3',
        'Belt' => 'belt',
        'Flask 1' => 'flask1',
        'Flask 2' => 'flask2',
        'Charm 1' => 'charm1',
        'Charm 2' => 'charm2',
        'Charm 3' => 'charm3',
    ];

    /**
     * What the last {@see map} could not put on the plan, per planner slot (or PoB's slot
     * where the planner has none), for the caller to tell the author: an item without a
     * slot, a socketed thing that is no known rune, a unique jewel in an item. A line no
     * known mod explains is not here: it stays on its item as text.
     *
     * @var array<string, list<string>>
     */
    private array $droppedMods = [];

    /**
     * What the last {@see map} dropped, told apart by phase.
     *
     * @var list<array{phase: ?string, slots: array<string, list<string>>}>
     */
    private array $droppedByPhase = [];

    /** @var list<string> */
    private array $leftOut = [];

    private readonly AffixMatcher $affixMatcher;

    private readonly UniqueModMatcher $uniqueMatcher;

    private readonly EnchantMatcher $enchantMatcher;

    public function __construct(
        private readonly IconResolver $icons,
        private readonly ModCatalogue $mods,
        private ?RingSlots $ringSlots = null,
        private ?ClassCatalog $classes = null,
        private ?TreeJewelRules $jewelRules = null,
    ) {
        $this->affixMatcher = new AffixMatcher($mods);
        $this->uniqueMatcher = new UniqueModMatcher($icons);
        $this->enchantMatcher = new EnchantMatcher($icons->enchants(), $this->uniqueMatcher);
    }

    /**
     * The pre-canonical plan data for an imported build: a section set holding the tree,
     * gems and equipment for each of its loadouts, or one in single mode.
     *
     * @return array<string, mixed>
     */
    public function map(BuildSnapshot $snapshot): array
    {
        $this->droppedByPhase = [];
        $this->leftOut = $snapshot->notImported();

        if ($snapshot->loadouts !== []) {
            return $this->phases($snapshot);
        }

        return [
            'description' => self::DESCRIPTION,
            'mode' => 'single',
            'build' => [
                // The class is identified by name (PoB's numeric classId is not stable
                // across versions); the ascendancy is resolved to the live tree id the
                // planner stores.
                'className' => $snapshot->class,
                'ascendId' => $this->ascendId($snapshot),
            ],
            'tabs' => PlanSchema::initialTabs(),
            'sections' => [PlanSchema::SINGLE_KEY => $this->section($snapshot, null)],
        ];
    }

    /**
     * The plan of a build with more loadouts. Its ascendancy is the one any of them has:
     * the active may be a levelling tree without one.
     *
     * @return array<string, mixed>
     */
    private function phases(BuildSnapshot $snapshot): array
    {
        $loadouts = $snapshot->loadouts;
        $active = (int) array_search(true, array_column($loadouts, 'active'), true);
        $tabs = PlanTabs::named(array_column($loadouts, 'name'), $active);
        $ascendId = $this->ascendId($snapshot);
        $sections = [];

        foreach ($loadouts as $index => $loadout) {
            $tab = $tabs[$index];

            if ($tab === null) {
                $this->leftOut[] = sprintf('Loadout "%s": a build has at most %d phases of its own', $loadout->name, PlanTabs::MAX_CUSTOM_TABS);

                continue;
            }

            $ascendId ??= $this->ascendId($loadout->build);
            $sections[$tab['id']] = $this->section($loadout->build, $tab['label']);
        }

        return [
            'description' => self::DESCRIPTION,
            'mode' => 'phases',
            'build' => ['className' => $snapshot->class, 'ascendId' => $ascendId],
            'tabs' => array_values(array_filter($tabs)),
            'sections' => $sections,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function section(BuildSnapshot $snapshot, ?string $phase): array
    {
        $this->droppedMods = [];

        $section = [
            'tree' => ['allocation' => $this->allocation($snapshot), 'questRewards' => $snapshot->questRewards],
            'gems' => ['groups' => $this->gemGroups($snapshot), 'characterLevel' => $snapshot->level],
            'items' => ['slots' => $this->slots($snapshot)],
        ];

        foreach (array_count_values($snapshot->otherAttributeNodes) as $choice => $count) {
            $this->recordDropped(self::TREE, ["{$count} attribute ".Str::plural('passive', $count)." set to {$choice}"]);
        }

        if ($snapshot->bodyRunes !== []) {
            $this->recordDropped(self::BODY_RUNES, $snapshot->bodyRunes);
        }

        if ($this->droppedMods !== []) {
            $this->droppedByPhase[] = ['phase' => $phase, 'slots' => $this->droppedMods];
        }

        return $section;
    }

    /**
     * What the last {@see map} dropped of each phase, as {@see droppedMods}; the phase is
     * null in single mode.
     *
     * @return list<array{phase: ?string, slots: array<string, list<string>>}>
     */
    public function droppedByPhase(): array
    {
        return $this->droppedByPhase;
    }

    /**
     * The trees, sets and loadouts of the export the last {@see map} has no phase for, each
     * with the reason.
     *
     * @return list<string>
     */
    public function leftOut(): array
    {
        return $this->leftOut;
    }

    /**
     * One item in the planner's shape, for the slot it goes in (an item pasted from the
     * game); what it dropped is read after it, as after {@see map}.
     *
     * @return array<string, mixed>
     */
    public function mapItem(EquippedItem $item, string $slotKey): array
    {
        $this->droppedMods = [];

        return $this->item($item, $slotKey);
    }

    /**
     * The author-mod lines the last {@see map} or {@see mapItem} dropped, keyed by planner slot, in the
     * order they appeared on the item. Empty when everything mapped. Read after map(); with
     * phases it has the last one's alone, see {@see droppedByPhase}.
     *
     * @return array<string, list<string>>
     */
    public function droppedMods(): array
    {
        return $this->droppedMods;
    }

    /**
     * A concise default title from the build's identity: its ascendancy (or class) and
     * level, e.g. "Blood Mage · Level 80".
     */
    public function title(BuildSnapshot $snapshot): string
    {
        $identity = $snapshot->ascendancy ?? $snapshot->class;

        return Str::limit("{$identity} · Level {$snapshot->level}", 120, '');
    }

    /**
     * The snapshot's passive allocation in the planner's shape: allocated node ids, the
     * per-node attribute choices (inverted from the snapshot's per-attribute lists),
     * weapon-set tags, socketed jewels, the tree version and the variant picks.
     *
     * @return array{allocated: list<int>, attributeChoices: array<int, string>, weaponSets: array<int, int>, jewels: array<int, mixed>, treeVersion: string, variantChoices: array<int, int>}
     */
    private function allocation(BuildSnapshot $snapshot): array
    {
        $attributeChoices = [];

        foreach ($snapshot->attributeNodes as $attribute => $nodeIds) {
            foreach ($nodeIds as $nodeId) {
                $attributeChoices[$nodeId] = $attribute;
            }
        }

        return [
            'allocated' => $snapshot->passiveNodes,
            'attributeChoices' => $attributeChoices,
            'weaponSets' => $snapshot->weaponSets,
            'jewels' => $this->treeJewels($snapshot),
            'treeVersion' => $snapshot->treeVersion,
            'variantChoices' => $snapshot->variantChoices,
        ];
    }

    /**
     * The jewels in the build's passive tree, each with the item it is where the editor can
     * take it ({@see TreeJewelRules::savable}).
     *
     * @return array<int, array<string, mixed>>
     */
    public function treeJewels(BuildSnapshot $snapshot): array
    {
        $jewels = $snapshot->jewels;

        foreach ($snapshot->jewelItems as $node => $jewel) {
            $item = PlanItemSchema::canonicalItem($this->item($this->withOwnEnchants($jewel), 'jewel'));

            // An option no line of the jewel shows would be a modifier it does not have.
            if ($item !== null && ! $this->uniqueMatcher->hasOpenOption($item)) {
                $jewels[$node]['item'] = $item;

                if (isset($jewels[$node]['mods'])) {
                    $jewels[$node]['mods'] = $this->shownLines($item) ?? $jewels[$node]['mods'];
                }
            }
        }

        $this->jewelRules ??= new TreeJewelRules(new PlanItemRules($this->icons, $this->mods), $this->icons, app(TreeIndex::class));

        return $this->jewelRules->savable($jewels, $snapshot->passiveNodes);
    }

    /**
     * The item a tree jewel known by its text alone describes, read as an import reads it;
     * null for one that stays text.
     *
     * @param  array{name?: string, rarity?: string, baseType?: string, mods?: list<string>, ...}  $jewel  see {@see TreeJewels}
     * @return array<string, mixed>|null
     */
    public function treeJewelItem(array $jewel): ?array
    {
        if (! isset($jewel['rarity'], $jewel['baseType'], $jewel['mods'])) {
            return null;
        }

        $item = new EquippedItem(
            slot: 'Jewel',
            rarity: $jewel['rarity'],
            name: $jewel['name'] ?? '',
            baseType: $jewel['baseType'],
            itemLevel: null,
            implicitsCount: 0,
            // A modifier of more lines is one text.
            mods: explode("\n", implode("\n", $jewel['mods'])),
        );

        return $this->treeJewels(new BuildSnapshot(
            level: 1,
            class: '',
            ascendancy: null,
            classId: 0,
            treeVersion: '',
            passiveNodes: [],
            skillGroups: [],
            items: [],
            jewelItems: [0 => $item],
        ))[0]['item'] ?? null;
    }

    /**
     * A unique jewel with the lines PoB exports as enchantments, but its definition has as
     * its own (Megalomaniac's notables), among its mods.
     */
    private function withOwnEnchants(EquippedItem $jewel): EquippedItem
    {
        $definition = $jewel->rarity === 'UNIQUE' ? $this->icons->uniqueDefinition($this->icons->uniqueKey($jewel->name)) : null;
        $own = array_values(array_intersect($jewel->enchants, array_column($definition['explicits'] ?? [], 'shown')));

        return $own === [] ? $jewel : new EquippedItem(...[
            ...get_object_vars($jewel),
            'mods' => [...$jewel->mods, ...$own],
            'enchants' => array_values(array_diff($jewel->enchants, $own)),
        ]);
    }

    /**
     * The build's skill groups as the planner's visual gem groups: each group's gems in
     * source order (the active skill first, then its supports), keeping only gems whose
     * id resolves to a known GGPK gem.
     *
     * @return list<array{id: string, gems: list<array{type: string, id: string, level?: int, quality?: int, corrupted?: true, levelFromCorruption?: int}>}>
     */
    private function gemGroups(BuildSnapshot $snapshot): array
    {
        $groups = [];

        foreach ($snapshot->skillGroups as $index => $group) {
            $gems = [];

            foreach ($group->gems as $gem) {
                if ($gem->gemId !== null && $this->icons->resolveReference('gem', $gem->gemId) !== null) {
                    $gems[] = ['type' => 'gem', 'id' => $gem->gemId, ...$this->gemValues($gem, $gem->gemId)];
                }
            }

            if ($gems !== []) {
                $groups[] = ['id' => 'g-'.($index + 1), 'gems' => $gems];
            }
        }

        return $groups;
    }

    /**
     * The gem's level, quality and corruption, which older exports leave unsaid
     * ({@see GemValues::withImpliedCorruption}). A value past what the gem can have is
     * reported, not kept: the plan could not be saved with it. A support is always level 1
     * without quality, so it has none to keep.
     *
     * @return array{level?: int, quality?: int, corrupted?: true, levelFromCorruption?: int}
     */
    private function gemValues(Gem $gem, string $gemId): array
    {
        $values = GemValues::withImpliedCorruption(
            GemValues::canonical([
                'level' => $gem->level,
                'quality' => $gem->quality,
                'corrupted' => $gem->corrupted,
                'levelFromCorruption' => $gem->levelFromCorruption,
            ]),
            $this->icons->gemLimits($gemId),
            $this->icons->gemLimits($gemId, true),
        );
        $problems = GemValues::problems($values, $this->icons->gemLimits($gemId, isset($values['corrupted'])));

        foreach ($problems as $problem) {
            $this->droppedMods[self::GEMS][] = "{$gem->name}: {$problem}";
        }

        return $gem->isSupport ? [] : GemValues::canonical(array_diff_key($values, $problems));
    }

    /**
     * The build's equipped items as the planner's slot map: known slots only, each
     * turned into a planner item (base/unique reference, requirements, matched author
     * modifiers and rune sockets).
     *
     * @return array<string, array<string, mixed>>
     */
    private function slots(BuildSnapshot $snapshot): array
    {
        $slots = [];

        foreach ($snapshot->items as $item) {
            $slotKey = self::SLOT_MAP[$item->slot] ?? null;

            if ($slotKey === null) {
                // Its jewels go in the item they are beside (see withJewels).
                if (! str_contains($item->slot, ' Jewel Socket ')) {
                    $this->recordDropped($item->slot, [$item->name]);
                }

                continue;
            }

            // PoB keeps a ring in "Ring 3" but ignores it until the tree grants the
            // slot (CalcSetup.lua, `AdditionalRingSlot`).
            if ($item->slot === self::THIRD_RING && ! $this->hasThirdRing($snapshot)) {
                continue;
            }

            $slots[$slotKey] = $this->item($item, $slotKey);
        }

        return $this->withJewels($slots, $snapshot);
    }

    /**
     * The items with the jewels PoB keeps beside them, in slots of their own ("Gloves Jewel
     * Socket 1"). The planner's jewel sockets take base jewels: a unique
     * one is reported, as is one in a socket the item is not known to have.
     *
     * @param  array<string, array<string, mixed>>  $slots
     * @return array<string, array<string, mixed>>
     */
    private function withJewels(array $slots, BuildSnapshot $snapshot): array
    {
        foreach ($snapshot->items as $item) {
            if (preg_match('/^(.+) Jewel Socket (\d+)$/', $item->slot, $match) !== 1) {
                continue;
            }

            $slotKey = self::SLOT_MAP[$match[1]] ?? null;

            if ($slotKey === null || ! isset($slots[$slotKey])) {
                $this->recordDropped($slotKey ?? $match[1], [$item->name]);

                continue;
            }

            $rarity = $this->rarity($item->rarity);
            $base = $this->baseReference($item, $rarity === 'unique');

            $index = (int) $match[2] - 1;
            $sockets = $this->icons->jewelSockets($slots[$slotKey]['base'], PlanItemSchema::runeNames($slots[$slotKey]));

            if ($base === null || $base['type'] !== 'base' || $index >= $sockets) {
                $this->recordDropped($slotKey, [$item->name]);

                continue;
            }

            $jewels = $slots[$slotKey]['jewels'] ?? [];
            $slots[$slotKey]['jewels'] = [
                ...array_replace(array_fill(0, max(count($jewels), $index + 1), null), $jewels),
            ];
            $slots[$slotKey]['jewels'][$index] = [
                'base' => $base,
                'rarity' => $rarity,
                'corrupted' => $item->corrupted,
                'stats' => [...$this->matchMods($item, $rarity, []), ...$this->plainTextStats($item->enchants)],
            ];
        }

        return $slots;
    }

    private function hasThirdRing(BuildSnapshot $snapshot): bool
    {
        $this->ringSlots ??= app(RingSlots::class);

        return $this->ringSlots->hasThirdRing(new TreeAllocation(allocated: $snapshot->passiveNodes, variantChoices: $snapshot->variantChoices));
    }

    /**
     * One equipped item in the planner's shape. A unique carries its own modifiers in
     * game, so its author-mod lines are left off; a base/magic/rare item keeps the
     * reverse-matched affixes that resolve. The item's own rolled name (e.g. "Rift
     * Pelt" on a "Slipstrike Vest") and defensive properties (quality, armour, evasion,
     * energy shield, block) come across for every rarity.
     *
     * @return array{rarity: string, base: array{type: string, id: string}|null, wornAs?: string, baseVariant: ?string, grantedSkill?: string, grantedLevels?: array<string, int>, absentLines?: list<string>, implicits: list<array{id: string, values: list<int|float>}>, name: string, corrupted: bool, sanctified: bool, mirrored: bool, foil: bool, qualityType: ?string, enchants: list<array{id: string, values: list<int|float>}>, itemLevel: ?int, props: array{quality: int, armour: int, evasion: int, energyShield: int, block: int}, stats: list<array{modId: ?string, text: string, name: ?string, type: ?string, family: ?string, tier: ?int, rolls: ?list<array{stat: string, min: int|float, max: int|float}>, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true}>, uniqueMods: list<array{id: string, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true}>, picks: array<string, string>, sockets: list<array{type: string, id: string}|null>}
     */
    private function item(EquippedItem $item, string $slotKey): array
    {
        $rarity = $this->rarity($item->rarity);
        $isUnique = $rarity === 'unique';
        $sockets = $this->sockets($item, $slotKey);
        $base = $this->baseReference($item, $isUnique);
        $isTransformed = $this->icons->isTransformedBase($item->baseType);
        // A unique pair of gloves on the base a Martial Artist's gloves turn into.
        $wornAs = $isUnique && $isTransformed ? $item->baseType : null;
        $definition = $base !== null && $base['type'] === 'unique' ? $this->icons->uniqueDefinition($base['id'], $wornAs) : null;
        $vaalLines = $definition !== null && $this->icons->takesVaalMods($base['id']) ? $item->vaalLines : [];
        $uniqueRecords = $definition === null ? [] : [...$this->icons->uniqueModRecords($definition), ...($vaalLines === [] ? [] : $this->icons->vaalMods($wornAs !== null))];
        $raised = $this->magnitudes($item, $uniqueRecords);
        $uniqueImplicits = array_values(array_filter(array_column($definition['implicits'] ?? [], 'id'), is_string(...)));
        $asRolled = static fn (string $line): string => $raised->rolledLine($line, $uniqueRecords, $uniqueImplicits);
        // What a Vaal Cultivation Orb put on it, told by its text: its own modifiers are read off the rest.
        ['mods' => $vaal, 'lines' => $mods] = $this->uniqueMatcher->vaalMods(
            $base['id'] ?? '',
            array_map($asRolled, $item->mods),
            array_combine(array_map($asRolled, array_keys($vaalLines)), $vaalLines),
            $wornAs,
        );
        // The unique's own PoB variant pick (e.g. Guiding Palm's Cold variant) as its
        // definition's options, so the planner shows the lines the build has.
        $picks = $definition !== null
            ? $this->uniqueMatcher->inferPicks($base['id'], UniquePicks::fromSelection($item->variantSelection, $item->baseType, $definition), $mods, $wornAs)
            : [];
        $onBase = $base !== null && $base['type'] === 'base';
        $baseVariant = $onBase ? $this->icons->baseRowShown($base['id'], $item->implicitMods(), $item->baseId, $item->baseRequirements) : null;
        $rolled = $onBase ? $this->icons->baseImplicits($base['id'], $baseVariant) : null;
        $implicits = $rolled === null ? [] : $this->uniqueMatcher->implicits($rolled['ids'], $rolled['records'], array_map(static fn (string $line): string => $raised->rolledLine($line, $rolled['records'], $rolled['ids']), $item->implicitMods()));
        // A line no mod of its definition shows (a corrupted roll, a unique with no
        // definition) stays on the item as text.
        $uniqueMods = $definition !== null
            ? $this->uniqueMatcher->match($base['id'], $picks, $mods, clamp: false, marks: self::marksOf($item->marks, $asRolled), wornAs: $wornAs, vaal: $vaal)
            : ['mods' => [], 'unmatched' => $item->mods, 'absent' => []];
        // A Martial Artist's gloves have the lines of another definition, by other ids: what they
        // lack is told where a Vaal Cultivation Orb replaced it.
        $absent = match (true) {
            $wornAs === null => $uniqueMods['absent'],
            $vaal === [] => [],
            default => array_values(array_filter(array_map(static fn (string $id): ?string => $uniqueRecords[$id]['transformedFrom'] ?? null, $uniqueMods['absent']))),
        };
        // What the data does not know of them stays on the item as text too.
        $enchants = $this->enchantMatcher->match($item->enchants, $this->icons->itemTags($item->baseType));
        $marks = $isUnique ? self::marksOf($item->marks, $asRolled) : $item->marks;
        $stats = [
            ...array_map(
                static function (array $stat) use (&$marks): array {
                    $shown = $stat['shown'] ?? $stat['text'];
                    unset($stat['shown']);

                    return [...$stat, ...ModMarks::takeOfLines($marks, explode("\n", $shown))];
                },
                $isUnique ? $this->plainTextStats($uniqueMods['unmatched']) : $this->matchMods($item, $rarity, $sockets),
            ),
            ...$this->plainTextStats($enchants['unmatched']),
        ];

        return [
            'rarity' => $rarity,
            'base' => $base,
            // The row of its base's name its implicits show (a Two-Stone Ring's own pair of
            // resistances, a Shrine Sceptre's Purity); a unique's is its definition's.
            'baseVariant' => $baseVariant,
            ...($onBase && ($skill = $this->chosenSkill($base['id'], $baseVariant, $item->mods)) !== null ? ['grantedSkill' => $skill] : []),
            ...($base !== null && ($levels = $this->grantedLevels($item->mods)) !== [] ? ['grantedLevels' => $levels] : []),
            ...($absent !== [] ? ['absentLines' => $absent] : []),
            // Its base's implicits as rolled; a unique's are among its own mods.
            'implicits' => $implicits,
            // A unique's own name equals the reference it resolves through (the game's
            // canonical unique name), so it never duplicates as a redundant subtitle;
            // canonicalize() trims/caps this before storage.
            'name' => $item->name,
            'corrupted' => $item->corrupted || $vaal !== [] || ($isTransformed && $this->showsCorruption($enchants['enchants'], [...$stats, ...$uniqueMods['mods']])),
            ...($wornAs === null ? [] : ['wornAs' => $wornAs]),
            'sanctified' => $item->sanctified,
            // The PoB export's "Item Level:" line; canonicalize() clamps it to 1..100.
            'itemLevel' => $item->itemLevel,
            // The item's computed defensive properties as the game shows them; block is
            // only present on shields. Carried for every rarity - for a unique these are
            // the only way to record its defences (the planner holds no base defence data).
            'props' => [
                'quality' => $item->quality ?? 0,
                'armour' => $item->armour ?? 0,
                'evasion' => $item->evasion ?? 0,
                'energyShield' => $item->energyShield ?? 0,
                'block' => $item->block ?? 0,
            ],
            'stats' => $stats,
            'enchants' => $enchants['enchants'],
            'mirrored' => $item->mirrored,
            'foil' => $item->foil,
            'qualityType' => $item->qualityKind === null ? null : $this->icons->enchants()->qualityType($item->qualityKind, $this->icons->itemClass($item->baseType)),
            'uniqueMods' => $absent !== [] || $wornAs === null
                ? array_values(array_filter($uniqueMods['mods'], static fn (array $mod): bool => ! in_array($mod['id'], $uniqueMods['absent'], true)))
                : $uniqueMods['mods'],
            'picks' => $picks,
            'sockets' => $sockets,
        ];
    }

    /**
     * Whether an item has what only a corrupted one does: a corruption's enchantment, or more
     * than one desecrated mod. The export of transformed gloves leaves "Corrupted" itself out.
     *
     * @param  list<array{id: string}>  $enchants
     * @param  list<array{modId?: ?string, desecrated?: true}>  $mods
     */
    private function showsCorruption(array $enchants, array $mods): bool
    {
        $desecrated = array_filter($mods, fn (array $mod): bool => isset($mod['desecrated']) || $this->mods->hasDesecrated([$mod['modId'] ?? '']));

        return count($desecrated) > 1
            || array_intersect_key($this->icons->enchants()->corruptions(), array_column($enchants, null, 'id')) !== [];
    }

    /**
     * The gem of the skill an item has of the several its base grants one of, by its "Grants
     * Skill" line.
     *
     * @param  list<string>  $lines
     */
    private function chosenSkill(string $base, ?string $row, array $lines): ?string
    {
        foreach ($this->icons->skillChoices($base, $row) as $skill) {
            if (array_any($lines, static fn (string $line): bool => preg_match('/^Grants Skill: (?:Level \S+ )?(.+?)(?: \(Max Level \d+\))?$/', $line, $match) === 1 && $match[1] === $skill['name'])) {
                return $skill['gem'];
            }
        }

        return null;
    }

    /**
     * The levels an item's "Grants Skill" lines give, by the gem of the skill.
     *
     * @param  list<string>  $lines
     * @return array<string, int>
     */
    private function grantedLevels(array $lines): array
    {
        $levels = [];

        foreach ($lines as $line) {
            // A character too low for it has the item's own level after the name.
            $gem = preg_match('/^Grants Skill: Level (\d+) (.+?)(?: \(Max Level (\d+)\))?$/', $line, $match) === 1 ? $this->icons->skillGemKey($match[2]) : null;

            if ($gem !== null) {
                $levels[$gem] = (int) ($match[3] ?? $match[1]);
            }
        }

        return $levels;
    }

    /**
     * The item's base/unique reference: a unique points at the unique by its key (the name
     * the game shows, whichever name PoB gives it), everything else at its base type. Null
     * when neither is a known GGPK item (a defunct or mis-parsed name), which drops the
     * reference but keeps any mods/runes the item has.
     *
     * @return array{type: string, id: string}|null
     */
    private function baseReference(EquippedItem $item, bool $isUnique): ?array
    {
        $key = $this->icons->uniqueKey($item->name);

        if ($isUnique && $this->icons->knowsUnique($key)) {
            return ['type' => 'unique', 'id' => $key];
        }

        if ($this->icons->isBaseType($item->baseType)) {
            return ['type' => 'base', 'id' => $item->baseType];
        }

        return null;
    }

    /**
     * Reverse-match an item's rendered author-mod lines to GGPK affix ids via
     * {@see AffixMatcher}, feeding it the base's domain/tags/class, the prefixes and
     * suffixes it takes. A line that doesn't resolve is not dropped: it is kept as a
     * plain-text stat (no modId, just its literal wording), so nothing the author's item
     * actually carries is ever silently lost - only genuinely blank input produces an empty list.
     *
     * @param  list<array{type: string, id: string}|null>  $sockets  its runes, which give it tags
     * @return list<array{shown?: string, modId: ?string, text: string, name: ?string, type: ?string, family: ?string, tier: ?int, rolls: ?list<array{stat: string, min: int|float, max: int|float}>, values: list<int|float>}>
     */
    private function matchMods(EquippedItem $item, string $rarity, array $sockets): array
    {
        $runes = PlanItemSchema::runeNames(['sockets' => $sockets]);
        $result = $this->affixMatcher->match(
            $item->explicitMods(),
            $this->icons->itemModDomain($item->baseType),
            $this->icons->itemTags($item->baseType),
            $this->icons->itemClass($item->baseType),
            // Its rarity's prefixes and suffixes, its base's implicits' (a Dusk Amulet's) and
            // its runes' (Serle's Triumph's).
            $this->mods->affixLimits($rarity, [], $this->icons->itemImplicitRolls($item->baseType, $runes), $this->icons->itemClass($item->baseType), $item->corrupted),
            $this->icons->augmentTags($item->baseType, $runes),
            $rarity,
            $item->itemLevel,
            $item->affixes,
            $item->baseType,
            $this->magnitudes($item, []),
        );

        $asText = array_map(function (string $line) use ($item, $result): array {
            $shown = $this->asShown($line, $result['wordedAs'][$line] ?? null, $item);

            return [...$this->plainTextStats([$shown])[0], ...($shown === $line ? [] : ['shown' => $line])];
        }, $result['dropped']);

        return [...$result['stats'], ...$asText];
    }

    /**
     * A line kept as text as the item shows it, since nothing raises a text later. Raised as
     * Path of Building does it, by the tags and the affix type its text gives the line alone:
     * by the Catalyst where it is tagged, by other modifiers on an item of known rolls. The
     * affix worded so only tells its rolls from the numbers of its wording.
     */
    private function asShown(string $line, ?string $modId, EquippedItem $item): string
    {
        $of = in_array($line, $item->unraisedLines(), true) ? $item->lineTags[$line] ?? null : null;
        $mod = $modId === null || $of === null ? null : $this->mods->resolve($modId);

        if ($mod === null) {
            return $line;
        }

        return ModMagnitudes::of($item->magnitudesApplied ? [] : $item->mods, $this->mods->raising(), $this->catalyst($item), $item->quality ?? 0)
            ->raisedLine($line, ['rolls' => $mod['rawRolls'] ?? $mod['rolls'], 'tagIds' => WordedTags::withUnworded($of['tags']), 'generationType' => ucfirst($of['type'] ?? '')] + $mod);
    }

    /**
     * The lines of a jewel whose modifiers something raises, null for any other: it shows its
     * own already.
     *
     * @param  array<string, mixed>  $item
     * @return list<string>|null
     */
    private function shownLines(array $item): ?array
    {
        $lines = new ShownItemLines($this->icons, $this->mods, new ItemLines($this->icons, RolledMods::of([['jewel' => $item]], $this->icons)));

        return $lines->isRaised($item)
            ? explode("\n", implode("\n", [...$lines->implicits($item), ...$lines->uniqueExplicits($item), ...$lines->stats($item)]))
            : null;
    }

    /**
     * The marks of an item's lines by the lines worded another way.
     *
     * @param  array<string, list<list<string>>>  $marks
     * @param  \Closure(string): string  $worded
     * @return array<string, list<list<string>>>
     */
    private static function marksOf(array $marks, \Closure $worded): array
    {
        $byLine = [];

        foreach ($marks as $line => $ofLine) {
            $byLine[$worded((string) $line)] = [...($byLine[$worded((string) $line)] ?? []), ...$ofLine];
        }

        return $byLine;
    }

    /**
     * What raises the rolls an item's lines show: its own modifiers of modifiers and its Catalyst.
     *
     * @param  array<string, array<string, mixed>>  $uniqueRecords  the mods of its unique
     */
    private function magnitudes(EquippedItem $item, array $uniqueRecords): ModMagnitudes
    {
        if (! $item->magnitudesApplied && $item->lineTags === null) {
            return ModMagnitudes::none();
        }

        return ModMagnitudes::of($item->mods, [...$uniqueRecords, ...$this->mods->raising()], $this->catalyst($item), $item->quality ?? 0, $item->unraisedLines(), areRolled: ! $item->magnitudesApplied);
    }

    /**
     * What the item's Catalyst raises, null without one.
     *
     * @return QualityType|null
     */
    private function catalyst(EquippedItem $item): ?array
    {
        $enchants = $this->icons->enchants();
        $type = $item->qualityKind === null ? null : $enchants->qualityType($item->qualityKind, $this->icons->itemClass($item->baseType));

        return $enchants->qualityTypes()[$type ?? ''] ?? null;
    }

    /**
     * Turn author-mod lines the reverse-match couldn't explain into plain-text stats:
     * no modId (so no family/tier/range rule ever applies to them), the literal line as
     * `text`, and whatever numbers the line itself contains as a best-effort `values` -
     * empty when it has none, which is fine, nothing relies on it.
     *
     * @param  list<string>  $lines
     * @return list<array{modId: null, text: string, name: null, type: null, family: null, tier: null, rolls: null, values: list<int|float>}>
     */
    private function plainTextStats(array $lines): array
    {
        return array_map(
            static fn (string $line): array => [
                'modId' => null,
                'text' => $line,
                'name' => null,
                'type' => null,
                'family' => null,
                'tier' => null,
                'rolls' => null,
                'values' => ModLineText::numbers($line),
            ],
            $lines,
        );
    }

    /**
     * Record author-mod lines the reverse-match left off, appended to the slot's running
     * list so {@see droppedMods} can report them after the map.
     *
     * @param  list<string>  $lines
     */
    private function recordDropped(string $slotKey, array $lines): void
    {
        if ($lines === []) {
            return;
        }

        $this->droppedMods[$slotKey] = [...($this->droppedMods[$slotKey] ?? []), ...$lines];
    }

    /**
     * The item's socketed runes as planner rune references, keeping only runes that
     * resolve to a known GGPK rune; empty sockets where its runes are not named.
     *
     * @return list<array{type: string, id: string}|null>
     */
    private function sockets(EquippedItem $item, string $slotKey): array
    {
        // The game's text names no rune: its sockets are there, empty.
        if ($item->socketCount !== null) {
            return array_fill(0, $item->socketCount, null);
        }

        $sockets = [];

        foreach ($item->runes as $rune) {
            $name = $rune['name'];
            $known = $this->icons->resolveReference('rune', $name) !== null;
            $sockets[] = $known ? ['type' => 'rune', 'id' => $name] : null;

            if (! $known && $name !== 'None') {
                $this->recordDropped($slotKey, ["Socketed {$name}"]);
            }
        }

        return $sockets;
    }

    /**
     * The ascendancy the planner stores for a PoB import: GGG's internal id (e.g.
     * "Witch2"). Null when the build has not ascended or the class has no such ascendancy.
     */
    private function ascendId(BuildSnapshot $snapshot): ?string
    {
        return $this->classes()->ascendancy($snapshot->class, $snapshot->ascendancy)['internalId'] ?? null;
    }

    private function classes(): ClassCatalog
    {
        return $this->classes ??= new ClassCatalog;
    }

    /**
     * Map PoB's uppercase rarity to the planner's, defaulting to rare for anything
     * unexpected (relics and the like keep author mods).
     */
    private function rarity(string $rarity): string
    {
        return match (mb_strtolower($rarity)) {
            'normal' => 'normal',
            'magic' => 'magic',
            'unique' => 'unique',
            default => 'rare',
        };
    }
}
