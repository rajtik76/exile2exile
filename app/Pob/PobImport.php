<?php

declare(strict_types=1);

namespace App\Pob;

use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\EquippedItem;
use App\Pob\Data\Gem;
use App\Pob\Data\GemGroup;
use App\Pob\Data\Loadout;
use App\Pob\Decoding\BuildDecoder;
use App\Pob\GameData\UniqueModCatalog;
use App\Pob\Uniques\PobItemVariants;
use App\Pob\Uniques\TaggedLine;
use App\Support\Planner\ModMarks;
use App\Tree\ClassCatalog;
use App\Tree\TreeAllocation;
use InvalidArgumentException;
use SimpleXMLElement;

/**
 * Decodes a Path of Building 2 export code into a canonical {@see BuildSnapshot}.
 *
 * Export format: URL-safe base64 -> zlib (deflate) -> XML rooted at <PathOfBuilding2>.
 */
final class PobImport implements BuildDecoder
{
    /** Largest accepted PoB code (base64). ~7x the largest real endgame build (~14 KB). */
    public const int MAX_CODE_BYTES = 102400;

    /** Largest accepted decoded XML, bounding zlib-bomb expansion (real builds are tens of KB). */
    public const int MAX_DECODED_BYTES = 4194304;

    /** Most lines read of one item: a unique with a variant per gem (Prism of Belief) has over a thousand. */
    private const int MAX_ITEM_LINES = 10000;

    /** Most modifiers read of one item: several times the most a real one has, so junk text stays cheap to match. */
    private const int MAX_ITEM_MODS = 250;

    /** Most affixes and most runes an item names: a real one has up to seven and six. */
    private const int MAX_ITEM_PARTS = 20;

    /** Most items read as equipped: a character has some twenty, jewels in them included. */
    private const int MAX_EQUIPPED = 100;

    /** The quality PoB counts a catalyst at whose own it does not know. */
    private const int CATALYST_QUALITY = 20;

    public function __construct(
        private ?IconResolver $icons = null,
        private ?ClassCatalog $classes = null,
    ) {}

    private function icons(): IconResolver
    {
        return $this->icons ??= new IconResolver;
    }

    private function classes(): ClassCatalog
    {
        return $this->classes ??= new ClassCatalog;
    }

    public function import(string $code): BuildSnapshot
    {
        return $this->fromXml($this->decode($code));
    }

    /**
     * Decode an export code to its raw XML string.
     */
    public function decode(string $code): string
    {
        $code = trim($code);

        if (strlen($code) > self::MAX_CODE_BYTES) {
            throw new InvalidArgumentException('PoB code is too large.');
        }

        $binary = base64_decode(strtr($code, '-_', '+/'), strict: false);

        if ($binary === '') {
            throw new InvalidArgumentException('PoB code is not valid base64.');
        }

        // Cap the decoded size so a zlib bomb (a tiny code that inflates to gigabytes) is
        // rejected here rather than exhausting memory - an OOM is an uncatchable fatal, so
        // the validator's catch() could not otherwise contain it.
        $xml = @gzuncompress($binary, self::MAX_DECODED_BYTES);

        if ($xml === false) {
            throw new InvalidArgumentException('PoB code could not be zlib-decompressed.');
        }

        return $xml;
    }

    public function fromXml(string $xml): BuildSnapshot
    {
        // LIBXML_NONET blocks any network access during the parse; external-entity loading
        // is off by default in modern libxml, so an untrusted export cannot pull in remote
        // or local resources via XXE.
        $root = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);

        if (! $root instanceof SimpleXMLElement || $root->getName() !== 'PathOfBuilding2') {
            throw new InvalidArgumentException('Decoded XML is not a PathOfBuilding2 document.');
        }

        $build = $root->Build;

        $spec = $this->activeSpec($root);

        if ($spec === null) {
            throw new InvalidArgumentException('This Path of Building export has no passive-tree spec.');
        }

        $class = $this->characterClass((string) ($build['className'] ?? ''));
        $itemSet = $this->activeItemSet($root);
        $skillSet = $this->activeSkillSet($root);

        $active = $this->snapshot(
            $root,
            $spec,
            $itemSet,
            $skillSet,
            level: (int) ($build['level'] ?? 0),
            class: $class,
            ascendancy: $this->ascendancy($class, (string) ($build['ascendClassName'] ?? '')),
        );

        return $this->withLoadouts($active, new PobLoadouts($root, $spec, $itemSet, $skillSet), $root);
    }

    /**
     * The build with every loadout of the export, whose ascendancies it knows by GGG's id
     * alone: the export names the active tree's.
     */
    private function withLoadouts(BuildSnapshot $active, PobLoadouts $paired, SimpleXMLElement $root): BuildSnapshot
    {
        $loadouts = array_map(fn (array $loadout): Loadout => new Loadout($loadout['name'], $loadout['active'], $this->snapshot(
            $root,
            $loadout['spec'],
            $loadout['itemSet'],
            $loadout['skillSet'],
            level: $loadout['active'] ? $active->level : 0,
            class: $active->class,
            ascendancy: $loadout['active']
                ? $active->ascendancy
                : $this->classes()->ascendancyName($active->class, PobLoadouts::ascendancy($loadout['spec'])),
        )), $paired->loadouts());

        return $active->withLoadouts($loadouts, $paired->leftOut(), $paired->spareSets());
    }

    /**
     * The build one tree, item set and skill set make. A level of 0 is one the export does not say.
     */
    private function snapshot(
        SimpleXMLElement $root,
        SimpleXMLElement $spec,
        ?SimpleXMLElement $itemSet,
        ?SimpleXMLElement $skillSet,
        int $level,
        string $class,
        ?string $ascendancy,
    ): BuildSnapshot {
        $jewelItems = $this->parseSocketedJewels($root, $spec);

        return new BuildSnapshot(
            level: $level,
            class: $class,
            ascendancy: $ascendancy,
            classId: (int) ($spec['classId'] ?? 0),
            treeVersion: (string) ($spec['treeVersion'] ?? ''),
            passiveNodes: $this->parseNodes((string) ($spec['nodes'] ?? '')),
            skillGroups: $this->parseSkillGroups($skillSet),
            items: $this->parseItems($root, $itemSet),
            attributes: $this->parsePlayerAttributes($root->Build),
            attributeNodes: $this->parseAttributeOverrides($spec),
            jewels: array_map(self::jewelText(...), $jewelItems),
            jewelItems: array_map(static fn (array $jewel): EquippedItem => $jewel['item'], $jewelItems),
            weaponSets: $this->parseWeaponSets($spec),
            variantChoices: $this->parseVariantOverrides($spec),
            sets: PobLoadouts::sets($itemSet, $skillSet),
            otherAttributeNodes: $this->parseOtherAttributeOverrides($spec),
            bodyRunes: $this->parseBodyRunes($itemSet),
        );
    }

    /**
     * Resolve PoB's className attribute to the class's catalog name.
     *
     * @throws InvalidArgumentException when the name is not a playable class.
     */
    private function characterClass(string $name): string
    {
        return $this->classes()->find(trim($name))['name']
            ?? throw new InvalidArgumentException("Unknown character class \"{$name}\".");
    }

    /**
     * Resolve PoB's ascendClassName attribute within the class, treating an empty value
     * or the sentinel "None" as "not yet ascended".
     *
     * @throws InvalidArgumentException when a non-empty name is not one of the class's ascendancies.
     */
    private function ascendancy(string $class, string $name): ?string
    {
        $name = trim($name);

        if ($name === '' || $name === 'None') {
            return null;
        }

        return $this->classes()->ascendancy($class, $name)['name']
            ?? throw new InvalidArgumentException("Unknown ascendancy \"{$name}\".");
    }

    /**
     * Weapon-set assignment per passive node, from the spec's <WeaponSet1 nodes>,
     * <WeaponSet2 nodes> and <WeaponSet3 nodes> children (PoB tags set-specific
     * passives there). The
     * node ids also appear in the main `nodes` list; this only records which set
     * each belongs to, so the planner can colour and budget them apart.
     *
     * @return array<int, int>
     */
    private function parseWeaponSets(SimpleXMLElement $spec): array
    {
        $weaponSets = [];

        foreach (TreeAllocation::WEAPON_SETS as $set) {
            foreach ($this->parseNodes((string) ($spec->{"WeaponSet{$set}"}['nodes'] ?? '')) as $nodeId) {
                $weaponSets[$nodeId] = $set;
            }
        }

        return $weaponSets;
    }

    /**
     * The picked effect per variant passive node, from
     * <Spec><Overrides><VariantOverride nodeId effectId> (PoB writes one for every
     * allocated variant node, the default pick included).
     *
     * @return array<int, int>
     */
    private function parseVariantOverrides(SimpleXMLElement $spec): array
    {
        $choices = [];

        foreach ($spec->Overrides->VariantOverride ?? [] as $override) {
            $nodeId = (int) ($override['nodeId'] ?? 0);
            $effectId = (int) ($override['effectId'] ?? 0);

            if ($nodeId > 0 && $effectId > 0) {
                $choices[$nodeId] = $effectId;
            }
        }

        return $choices;
    }

    /**
     * The character's total Strength/Dexterity/Intelligence, read from PoB's
     * calculated <Build><PlayerStat stat="Str|Dex|Int"> values (tree + gear +
     * base already folded in). Absent stats fall back to zero.
     *
     * @return array{str: int, dex: int, int: int}
     */
    private function parsePlayerAttributes(?SimpleXMLElement $build): array
    {
        $attributes = ['str' => 0, 'dex' => 0, 'int' => 0];

        if (! $build instanceof SimpleXMLElement) {
            return $attributes;
        }

        $byStat = [
            'Str' => 'str',
            'Dex' => 'dex',
            'Int' => 'int',
        ];

        foreach ($build->PlayerStat as $stat) {
            $key = $byStat[(string) ($stat['stat'] ?? '')] ?? null;

            if ($key !== null) {
                $attributes[$key] = (int) round((float) ($stat['value'] ?? 0));
            }
        }

        return $attributes;
    }

    private function activeSpec(SimpleXMLElement $root): ?SimpleXMLElement
    {
        $active = (int) ($root->Tree['activeSpec'] ?? 1);
        $specs = $root->Tree->Spec;
        $index = max(0, $active - 1);

        return $specs[$index] ?? $specs[0] ?? null;
    }

    /**
     * @return list<int>
     */
    private function parseNodes(string $nodes): array
    {
        if (trim($nodes) === '') {
            return [];
        }

        return array_values(array_map(
            static fn (string $id): int => (int) trim($id),
            array_filter(explode(',', $nodes), static fn (string $id): bool => trim($id) !== ''),
        ));
    }

    /**
     * Which generic +attribute nodes were assigned to Strength/Dexterity/Intelligence,
     * from <Spec><Overrides><AttributeOverride strNodes dexNodes intNodes>.
     *
     * @return array{str: list<int>, dex: list<int>, int: list<int>}
     */
    private function parseAttributeOverrides(SimpleXMLElement $spec): array
    {
        $override = $spec->Overrides->AttributeOverride ?? null;

        return [
            'str' => $this->parseNodes((string) ($override['strNodes'] ?? '')),
            'dex' => $this->parseNodes((string) ($override['dexNodes'] ?? '')),
            'int' => $this->parseNodes((string) ($override['intNodes'] ?? '')),
        ];
    }

    /**
     * The generic +attribute nodes set to something else, which Traveller's Wisdom allows,
     * from <AttributeOverride><other id dn>.
     *
     * @return array<int, string>
     */
    private function parseOtherAttributeOverrides(SimpleXMLElement $spec): array
    {
        $choices = [];

        foreach ($spec->Overrides->AttributeOverride->other ?? [] as $other) {
            $choices[(int) $other['id']] = (string) $other['dn'];
        }

        return $choices;
    }

    /**
     * The runes PoB keeps in the item set itself, in no item: <RuneSlot slotName runeName>.
     *
     * @return list<string>
     */
    private function parseBodyRunes(?SimpleXMLElement $itemSet): array
    {
        $runes = [];

        foreach ($itemSet->RuneSlot ?? [] as $slot) {
            $rune = (string) $slot['runeName'];

            if ($rune !== '' && $rune !== 'None' && count($runes) < self::MAX_ITEM_PARTS) {
                $runes[] = $rune;
            }
        }

        return $runes;
    }

    /**
     * Jewels socketed into the passive tree, keyed by the socket's tree node id,
     * from <Spec><Sockets><Socket nodeId itemId> referencing the build's items. `radius` is
     * the size of the circle the jewel draws on the tree, null without one.
     *
     * @return array<int, array{item: EquippedItem, radius: ?string}>
     */
    private function parseSocketedJewels(SimpleXMLElement $root, SimpleXMLElement $spec): array
    {
        $sockets = $spec->Sockets->Socket ?? null;

        if ($sockets === null) {
            return [];
        }

        $itemsById = [];

        foreach ($root->Items->Item ?? [] as $item) {
            $itemsById[(int) ($item['id'] ?? 0)] = (string) $item;
        }

        $jewels = [];

        foreach ($sockets as $socket) {
            $nodeId = (int) ($socket['nodeId'] ?? 0);
            $itemId = (int) ($socket['itemId'] ?? 0);

            if ($nodeId === 0 || $itemId === 0 || ! isset($itemsById[$itemId])) {
                continue;
            }

            $jewels[$nodeId] = [
                'item' => $this->parseItemText('Jewel', $itemsById[$itemId]),
                'radius' => preg_match('/^\s*Radius:\s*(\S.*?)\s*$/m', $itemsById[$itemId], $radius) === 1 ? $radius[1] : null,
            ];
        }

        return $jewels;
    }

    /**
     * A socketed jewel as the tree shows it. What was put on it over its own mods comes
     * first, as on any item: PoB has Megalomaniac's notables there.
     *
     * @param  array{item: EquippedItem, radius: ?string}  $jewel
     * @return array{name: string, rarity: string, baseType: string, mods: list<string>, icon: ?string, radius?: string}
     */
    private static function jewelText(array $jewel): array
    {
        ['item' => $item, 'radius' => $radius] = $jewel;

        return [
            'name' => $item->name,
            'rarity' => $item->rarity,
            'baseType' => $item->baseType,
            'mods' => [...$item->enchants, ...$item->mods],
            'icon' => $item->icon,
            ...($radius === null ? [] : ['radius' => $radius]),
        ];
    }

    private function activeSkillSet(SimpleXMLElement $root): ?SimpleXMLElement
    {
        $active = (int) ($root->Skills['activeSkillSet'] ?? 1);

        foreach ($root->Skills->SkillSet ?? [] as $candidate) {
            if ((int) ($candidate['id'] ?? 0) === $active) {
                return $candidate;
            }
        }

        return $root->Skills->SkillSet[0] ?? null;
    }

    /**
     * @return list<GemGroup>
     */
    private function parseSkillGroups(?SimpleXMLElement $set): array
    {
        if (! $set instanceof SimpleXMLElement) {
            return [];
        }

        $groups = [];

        foreach ($set->Skill as $skill) {
            $gems = [];

            foreach ($skill->Gem as $gem) {
                $gemId = (string) ($gem['gemId'] ?? '');
                $skillId = (string) ($gem['skillId'] ?? '');
                $name = (string) ($gem['nameSpec'] ?? '');

                // Skip entries with no gem item: empty socket slots, and innate
                // granted skills (e.g. Thorns) that carry a skillId but no gem
                // to show - they have no name and no icon.
                if ($name === '' && $gemId === '') {
                    continue;
                }

                $normalizedGemId = $gemId !== '' ? $this->lastSegment($gemId) : null;

                $gems[] = new Gem(
                    name: $name,
                    skillId: $skillId !== '' ? $skillId : null,
                    gemId: $normalizedGemId,
                    level: self::gemNumber($gem['level']),
                    quality: self::gemNumber($gem['quality']),
                    isSupport: $this->isSupportGem($gemId, $skillId),
                    icon: $this->icons()->gemIcon($normalizedGemId),
                    color: $this->icons()->gemColor($normalizedGemId),
                    category: $this->icons()->gemCategory($normalizedGemId),
                    description: $this->icons()->gemDescription($normalizedGemId),
                    tags: $this->icons()->gemTags($normalizedGemId),
                    corrupted: (string) $gem['corrupted'] === 'true',
                    levelFromCorruption: self::gemNumber($gem['corruptLevel']) ?? 0,
                );
            }

            // A group with only empty sockets carries no gems - drop it.
            if ($gems === []) {
                continue;
            }

            $groups[] = new GemGroup(
                label: (string) ($skill['label'] ?? ''),
                gems: $gems,
            );
        }

        return $groups;
    }

    /** A gem's number, null where the export has none (PoB writes a missing one as "nil"). */
    private static function gemNumber(?SimpleXMLElement $attribute): ?int
    {
        return is_numeric((string) $attribute) ? (int) (string) $attribute : null;
    }

    /**
     * PoB paths are inconsistent (.../Gem/... vs .../Gems/...); the final
     * segment is the stable identifier we match on.
     */
    private function lastSegment(string $id): string
    {
        $segments = explode('/', $id);

        return end($segments) ?: $id;
    }

    private function isSupportGem(string $gemId, string $skillId): bool
    {
        return str_contains($gemId, 'SupportGem') || str_starts_with($skillId, 'Support');
    }

    /**
     * @return list<EquippedItem>
     */
    private function parseItems(SimpleXMLElement $root, ?SimpleXMLElement $itemSet): array
    {
        if (! $itemSet instanceof SimpleXMLElement) {
            return [];
        }

        $itemsById = [];

        foreach ($root->Items->Item ?? [] as $item) {
            $itemsById[(int) ($item['id'] ?? 0)] = (string) $item;
        }

        $equipped = [];

        foreach ($itemSet->Slot as $slot) {
            if (count($equipped) >= self::MAX_EQUIPPED) {
                break;
            }

            $itemId = (int) ($slot['itemId'] ?? 0);

            if ($itemId === 0 || ! isset($itemsById[$itemId])) {
                continue;
            }

            $equipped[] = $this->parseItemText((string) ($slot['name'] ?? ''), $itemsById[$itemId]);
        }

        return $equipped;
    }

    private function activeItemSet(SimpleXMLElement $root): ?SimpleXMLElement
    {
        $active = (int) ($root->Items['activeItemSet'] ?? 1);

        foreach ($root->Items->ItemSet ?? [] as $candidate) {
            if ((int) ($candidate['id'] ?? 0) === $active) {
                return $candidate;
            }
        }

        return $root->Items->ItemSet[0] ?? null;
    }

    /**
     * Parse PoB's raw item text block.
     *
     * Layout: "Rarity: X", then the name. NORMAL items are their own base type;
     * RARE/UNIQUE carry the base type on the next line; MAGIC items have no base
     * line at all (it is embedded in the affixed name). Then key/value metadata,
     * an "Implicits: N" marker, then the mod lines (the first N being implicit).
     */
    private function parseItemText(string $slot, string $text): EquippedItem
    {
        $lines = array_values(array_filter(
            array_map(trim(...), preg_split('/\r\n|\r|\n/', $text) ?: []),
            static fn (string $line): bool => $line !== '',
        ));
        $lines = array_slice($lines, 0, self::MAX_ITEM_LINES);

        $rarity = strtoupper($this->stripPrefix($lines[0] ?? '', 'Rarity:'));
        // PoB's word for a foil unique.
        $foil = $rarity === 'RELIC';
        $rarity = $foil ? 'UNIQUE' : $rarity;
        $catalyst = $this->textMeta($lines, 'Catalyst:');
        $name = $lines[1] ?? '';
        $baseType = new ItemBaseNames($this->icons())->baseType($rarity, $name, $lines[2] ?? '');
        $baseId = $this->textMeta($lines, 'Base Type Id:');
        $requirements = $this->icons()->itemRequirements($baseType);

        $implicitsCount = 0;
        $modStart = null;

        foreach ($lines as $i => $line) {
            if (str_starts_with($line, 'Implicits:')) {
                $implicitsCount = (int) trim($this->stripPrefix($line, 'Implicits:'));
                $modStart = $i + 1;
                break;
            }
        }

        // A socketed rune/soul core injects its own granted-stat lines into the item's
        // rendered text (tagged {rune}, alone or alongside {enchant}) - those are the
        // rune's stats (already captured separately by parseRunes()), not the item's own,
        // and real PoB never shows them as part of the item's mod list either. Dropped
        // before the implicit/explicit split, so the split still lines up with PoB's
        // "Implicits: N" count for the lines that remain.
        //
        // An item with PoB variants (most often a unique) exports every variant's lines,
        // each tagged {variant:N} / {version:N} / {group:N}, plus its own picks ("Selected
        // Variant: N", ...). PoB applies only the lines active for those picks
        // (Classes/Item.lua CheckModLineVariant), so the others are dropped here the same
        // way, and the implicit count shrinks by those in its range.
        $variants = PobItemVariants::fromItemLines($lines);
        $variantSelection = $variants?->normalise();
        $modLines = $modStart === null ? [] : array_slice($lines, $modStart);
        $droppedInImplicitRange = 0;
        $rawModLines = [];
        $lineTags = [];
        $vaalLines = [];
        $enchants = [];
        $marks = [];
        $rolled = new RangedModLine($this->icons()->statLineFormats());

        foreach ($modLines as $i => $line) {
            if (count($rawModLines) + count($enchants) >= self::MAX_ITEM_MODS) {
                break;
            }

            $inactiveVariant = $variants !== null
                && ! $variants->isActive(TaggedLine::parse($line), $variantSelection);

            // A line its author switched off stays in the text, but is no part of the item.
            if ($this->hasTag($line, 'rune') || $this->hasTag($line, 'disabled') || $inactiveVariant) {
                if ($i < $implicitsCount) {
                    $droppedInImplicitRange++;
                }

                continue;
            }

            $text = $this->stripModTags($rolled->resolve($line));
            // PoB leaves out the plus the game writes.
            $text = (string) preg_replace('/^(?=\d+% to Maximum Quality$)/', '+', $text);

            if ($i < $implicitsCount && str_contains($line, '{enchant}')) {
                $enchants[] = $text;
                $droppedInImplicitRange++;

                continue;
            }

            $rawModLines[] = $text;

            $of = $this->tagsOf($line);

            if ($of !== null) {
                $lineTags[$text] = $of;
            }

            if ($this->hasTag($line, 'mutated') || in_array(UniqueModCatalog::VAAL_TAG, $of['tags'] ?? [], true)) {
                $vaalLines[$text] = $this->stripModTags($line);
            }

            if ($i >= $implicitsCount) {
                $marks[$text][] = array_values(array_filter(ModMarks::KINDS, fn (string $kind): bool => $this->hasTag($line, $kind)));
            }
        }

        $implicitsCount -= $droppedInImplicitRange;

        // These are item flags PoB appends after the mods, not modifier lines; they
        // are trailing, so implicit counting is safe. See PathOfBuilding-PoE2's
        // Item.lua ParseItemText for the canonical set.
        $flagLines = ['Corrupted', 'Twice Corrupted', 'Mirrored', 'Sanctified', 'Desecrated Prefix', 'Desecrated Suffix'];
        $corrupted = in_array('Corrupted', $rawModLines, true) || in_array('Twice Corrupted', $rawModLines, true);
        $mods = array_values(array_filter(
            $rawModLines,
            static fn (string $line): bool => ! in_array($line, $flagLines, true),
        ));

        // PoB raises the lines of an item it knows the rolls of itself.
        $showsRaised = ! in_array('Crafted: true', $lines, true) && ! array_any($modLines, static fn (string $line): bool => str_contains($line, '{range:'));

        return new EquippedItem(
            slot: $slot,
            rarity: $rarity,
            name: $name,
            baseType: $baseType,
            itemLevel: $this->intMeta($lines, 'Item Level:'),
            implicitsCount: $implicitsCount,
            mods: $mods,
            icon: $this->resolveItemIcon($rarity, $name, $baseType),
            twoHanded: $this->icons()->isTwoHanded($baseType),
            itemClass: $this->icons()->itemClass($baseType),
            levelRequirement: $this->intMeta($lines, 'LevelReq:'),
            runes: $this->parseRunes($lines),
            requiredStrength: ($requirements['str'] ?? 0) > 0 ? $requirements['str'] : null,
            requiredDexterity: ($requirements['dex'] ?? 0) > 0 ? $requirements['dex'] : null,
            requiredIntelligence: ($requirements['int'] ?? 0) > 0 ? $requirements['int'] : null,
            // The item's computed defensive properties (base + quality + affixes), as PoB
            // renders them - the same numbers the game tooltip shows. Block carries a "%".
            quality: $catalyst === null ? $this->intMeta($lines, 'Quality:') : $this->intMeta($lines, 'CatalystQuality:') ?? self::CATALYST_QUALITY,
            armour: $this->intMeta($lines, 'Armour:'),
            evasion: $this->intMeta($lines, 'Evasion:'),
            energyShield: $this->intMeta($lines, 'Energy Shield:'),
            block: $this->intMeta($lines, 'Block:'),
            corrupted: $corrupted,
            variantSelection: $variantSelection,
            sanctified: in_array('Sanctified', $rawModLines, true),
            affixes: $this->parseAffixes($lines),
            enchants: $enchants,
            mirrored: in_array('Mirrored', $rawModLines, true),
            foil: $foil,
            qualityKind: $catalyst,
            marks: $marks,
            baseId: $baseId === null ? null : $this->lastSegment($baseId),
            baseRequirements: $this->baseRequirements($lines),
            magnitudesApplied: $showsRaised,
            lineTags: $lineTags,
            vaalLines: $vaalLines,
        );
    }

    /**
     * What the item's base requires, from a line as the game writes it: "Requires: Level 65, 61 Dex".
     *
     * @param  list<string>  $lines
     * @return array{str: int, dex: int, int: int}|null
     */
    private function baseRequirements(array $lines): ?array
    {
        $line = $this->textMeta($lines, 'Requires:');

        if ($line === null) {
            return null;
        }

        $of = static fn (string $attribute): int => preg_match("/(\d+) {$attribute}\b/", $line, $match) === 1 ? (int) $match[1] : 0;

        return ['str' => $of('Str'), 'dex' => $of('Dex'), 'int' => $of('Int')];
    }

    /**
     * Resolve an item's icon. A unique carries its own distinctive art (keyed by
     * the unique name in the GGPK item mapping since item-extractor 0.5.0), so
     * prefer it and fall back to the base type's generic icon when the unique art
     * is not vendored.
     */
    private function resolveItemIcon(string $rarity, string $name, string $baseType): ?string
    {
        $icon = $rarity === 'UNIQUE' ? $this->icons()->itemIcon($name) : null;

        return $icon ?? $this->icons()->itemIcon($baseType);
    }

    /**
     * Strip PoB mod-source tags ({rune}, {enchant}, {crafted}, {desecrated}, …)
     * from the front of a mod line, leaving the human-readable text.
     */
    private function stripModTags(string $mod): string
    {
        return trim((string) preg_replace('/^(?:\{[^}]*\}\s*)+/', '', $mod));
    }

    /**
     * Whether a mod line's leading tag group carries a flag: {rune} marks a stat a socketed
     * rune/soul core grants rather than a mod belonging to the item itself.
     */
    private function hasTag(string $mod, string $tag): bool
    {
        if (! preg_match('/^((?:\{[^}]*\}\s*)+)/', $mod, $match)) {
            return false;
        }

        return str_contains($match[1], "{{$tag}}");
    }

    /**
     * The tags of the modifier a line is of and whether that is a prefix or a suffix, null
     * where the line has neither.
     *
     * @return array{tags: list<string>, type: 'prefix'|'suffix'|null}|null
     */
    private function tagsOf(string $line): ?array
    {
        $tags = preg_match('/\{tags:([^}]*)\}/', $line, $match) === 1 ? array_values(array_filter(explode(',', $match[1]))) : [];
        $type = array_find(['prefix', 'suffix'], fn (string $type): bool => $this->hasTag($line, $type));

        return $tags === [] && $type === null ? null : ['tags' => $tags, 'type' => $type];
    }

    /**
     * The affixes a crafted item names, e.g. `Prefix: {range:0.5,0.636}AddedLightningDamage8`.
     *
     * @param  list<string>  $lines
     * @return list<array{id: string, positions: list<float>}>
     */
    private function parseAffixes(array $lines): array
    {
        $affixes = [];

        foreach ($lines as $line) {
            if (count($affixes) >= self::MAX_ITEM_PARTS) {
                break;
            }

            if (preg_match('/^(?:Prefix|Suffix): ((?:\{[^}]*\})*)(\w+)$/', $line, $match) !== 1 || $match[2] === 'None' || str_contains($match[1], '{disabled}')) {
                continue;
            }

            $affixes[] = [
                'id' => $match[2],
                'positions' => preg_match('/\{range:([^}]+)\}/', $match[1], $range) === 1
                    ? array_map(floatval(...), explode(',', $range[1]))
                    : [],
            ];
        }

        return $affixes;
    }

    /**
     * Collect socketed runes (name, icon, and granted stats) from "Rune:" lines.
     *
     * @param  list<string>  $lines
     * @return list<array{name: string, icon: ?string, levelRequirement: ?int, effects: list<string>}>
     */
    private function parseRunes(array $lines): array
    {
        $runes = [];

        foreach ($lines as $line) {
            if (! str_starts_with($line, 'Rune:')) {
                continue;
            }

            foreach (explode(',', $this->stripPrefix($line, 'Rune:')) as $name) {
                $name = trim($name);

                if ($name === '') {
                    continue;
                }

                if (count($runes) >= self::MAX_ITEM_PARTS) {
                    return $runes;
                }

                $data = $this->icons()->runeData($name);

                $runes[] = [
                    'name' => $name,
                    'icon' => $this->icons()->itemIcon($name),
                    'levelRequirement' => $data['levelRequirement'] ?? null,
                    'effects' => $data['effects'] ?? [],
                ];
            }
        }

        return $runes;
    }

    private function stripPrefix(string $line, string $prefix): string
    {
        return str_starts_with($line, $prefix) ? trim(substr($line, strlen($prefix))) : $line;
    }

    /**
     * @param  list<string>  $lines
     */
    private function intMeta(array $lines, string $prefix): ?int
    {
        $value = $this->textMeta($lines, $prefix);

        return $value === null ? null : (int) $value;
    }

    /**
     * @param  list<string>  $lines
     */
    private function textMeta(array $lines, string $prefix): ?string
    {
        foreach ($lines as $line) {
            if (str_starts_with($line, $prefix)) {
                return trim($this->stripPrefix($line, $prefix));
            }
        }

        return null;
    }
}
