<?php

declare(strict_types=1);

namespace App\Support\Planner\PobExport;

use App\Pob\PobConfig;
use App\Support\Planner\BodyRunes;
use App\Support\Planner\CharacterAttributes;
use App\Support\Planner\GemMinion;
use App\Tree\TreeAllocation;
use XMLWriter;

/**
 * Path of Building's build file, as its `buildMode:SaveDB` (Modules/Build.lua) writes it, with
 * only what cannot be worked out on loading: PoB calculates the stats itself and takes its
 * defaults for the settings not here.
 *
 * Every loadout has a tree, an item set and a skill set of its own under one title, which is
 * how `SyncLoadouts` pairs them; so has it a config set, but where all have the same: that
 * single one belongs to them all.
 *
 * A group's source is what grants its first gem's skill, null for one the player socketed.
 *
 * @phpstan-import-type Attributes from CharacterAttributes
 * @phpstan-import-type Minion from GemMinion
 * @phpstan-import-type Config from PobConfig
 *
 * @phpstan-type PobGem array{name: string, itemId: string, level: int, quality: int, corrupted: bool, levelFromCorruption: int, minion: Minion, parts: array<string, int>, calcsParts: array<string, int>}
 * @phpstan-type PobGroup array{gems: list<PobGem>, weaponSets: list<int>, source: ?string, slot: ?string, isMain: bool, mainSkill: int, calcsMainSkill: int}
 * @phpstan-type PobLoadout array{title: ?string, allocation: TreeAllocation, jewels: array<int, int>, slots: array<string, int>, groups: list<PobGroup>, off: list<string>, config: Config|null, bodyRunes: array<int, string>, attributeOptions: array<int, string>, weaponSet: int}
 */
final class PobBuildXml
{
    private const string TARGET_VERSION = '0_1';

    /** @var array<string, int> item text => its id */
    private array $items = [];

    /** @var list<PobLoadout> */
    private array $loadouts = [];

    /**
     * @param  int  $classNumber  GGG's own, by which PoB knows a tree's class
     * @param  array{name: string, internalId: string}|null  $ascendancy
     * @param  string  $treeVersion  as PoB names it ("1_0")
     * @param  ?int  $level  the character's; null has PoB estimate it from the points spent
     * @param  list<string>  $spectres  the monsters its skills may raise
     * @param  list<string>  $beastCompanions  and tame
     * @param  Attributes|null  $attributes  the character's; PoB saves them and counts its own on loading
     */
    public function __construct(
        private readonly string $className,
        private readonly int $classNumber,
        private readonly ?array $ascendancy,
        private readonly string $treeVersion,
        private readonly ?int $level,
        private readonly string $notes,
        private readonly array $spectres = [],
        private readonly array $beastCompanions = [],
        private readonly ?array $attributes = null,
    ) {}

    /** The id of an item by its text; the same item in more sets is one, as in PoB. */
    public function item(string $text): int
    {
        return $this->items[$text] ??= count($this->items) + 1;
    }

    /**
     * @param  ?string  $title  null for a build of one loadout
     * @param  array<int, int>  $jewels  tree socket => item id
     * @param  array<string, int>  $slots  PoB's slot => item id
     * @param  list<string>  $off  the slots of flasks and charms that are off
     * @param  Config|null  $config
     * @param  array<int, string>  $bodyRunes  by socket (see {@see BodyRunes})
     * @param  array<int, string>  $attributeOptions  what an attribute passive grants in place of one
     * @param  list<PobGroup>  $groups
     * @param  int  $weaponSet  the one in hand
     */
    public function loadout(?string $title, TreeAllocation $allocation, array $jewels, array $slots, array $groups, array $off = [], ?array $config = null, array $bodyRunes = [], array $attributeOptions = [], int $weaponSet = 1): void
    {
        $this->loadouts[] = ['title' => $title, 'allocation' => $allocation, 'jewels' => $jewels, 'slots' => $slots, 'groups' => $groups, 'off' => $off, 'config' => $config, 'bodyRunes' => $bodyRunes, 'attributeOptions' => $attributeOptions, 'weaponSet' => $weaponSet];
    }

    /**
     * @param  int  $active  the index of the loadout PoB opens on
     */
    public function toXml(int $active): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('PathOfBuilding2');

        $xml->startElement('Build');
        self::attributes($xml, [
            'ascendClassName' => $this->ascendancy['name'] ?? 'None',
            'characterLevelAutoMode' => $this->level === null ? 'true' : 'false',
            'className' => $this->className,
            'level' => $this->level,
            'mainSocketGroup' => (int) array_search(true, array_column($this->loadouts[$active]['groups'], 'isMain'), true) + 1,
            'targetVersion' => self::TARGET_VERSION,
            'viewMode' => 'TREE',
        ]);

        foreach ($this->attributes ?? [] as $attribute => $value) {
            self::element($xml, 'PlayerStat', ['stat' => CharacterAttributes::POB_STATS[$attribute], 'value' => $value]);
        }

        foreach (['Spectre' => $this->spectres, 'BeastCompanion' => $this->beastCompanions] as $kind => $monsters) {
            foreach ($monsters as $id) {
                self::element($xml, $kind, ['id' => $id]);
            }
        }

        $xml->endElement();

        $this->writeConfig($xml, $active);

        $this->writeItems($xml, $active);
        $xml->writeElement('Notes', self::printable($this->notes));
        $this->writeSkills($xml, $active);
        $this->writeTrees($xml, $active);

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    private function writeConfig(XMLWriter $xml, int $active): void
    {
        $configs = array_column($this->loadouts, 'config');
        $isShared = count(array_unique(array_map(serialize(...), $configs))) < 2;

        $xml->startElement('Config');
        $xml->writeAttribute('activeConfigSet', (string) ($isShared ? 1 : $active + 1));

        foreach ($isShared ? array_slice($this->loadouts, 0, 1) : $this->loadouts as $index => $loadout) {
            $config = $loadout['config'];
            $xml->startElement('ConfigSet');
            self::attributes($xml, ['id' => $index + 1, 'title' => $isShared ? 'Default' : $loadout['title']]);

            foreach (['Input' => $config['inputs'] ?? [], 'Placeholder' => $config['placeholders'] ?? []] as $element => $values) {
                foreach ($values as $name => $value) {
                    $type = match (true) {
                        is_bool($value) => 'boolean',
                        is_string($value) => 'string',
                        default => 'number',
                    };
                    self::element($xml, $element, ['name' => $name, $type => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value]);
                }
            }

            foreach ($config['modifiers'] ?? [] as $block) {
                $xml->startElement('CustomModifierBlock');
                self::attributes($xml, ['title' => $block['title'], 'enabled' => $block['enabled'] ? 'true' : 'false']);
                $xml->text(self::printable($block['text']));
                $xml->endElement();
            }

            $xml->endElement();
        }

        $xml->endElement();
    }

    private function writeItems(XMLWriter $xml, int $active): void
    {
        $xml->startElement('Items');
        $xml->writeAttribute('activeItemSet', (string) ($active + 1));

        foreach ($this->items as $text => $id) {
            $xml->startElement('Item');
            $xml->writeAttribute('id', (string) $id);
            $xml->text(self::printable((string) $text));
            $xml->endElement();
        }

        foreach ($this->loadouts as $index => $loadout) {
            $xml->startElement('ItemSet');
            self::attributes($xml, ['id' => $index + 1, 'title' => $loadout['title'], 'weaponSet' => $loadout['weaponSet']]);

            foreach ($loadout['slots'] as $slot => $id) {
                // On, as in the exports of real characters (poe.ninja).
                self::element($xml, 'Slot', ['name' => $slot, 'itemId' => $id, 'active' => preg_match('/^(Flask|Charm) \d$/', $slot) === 1 && ! in_array($slot, $loadout['off'], true) ? 'true' : null]);
            }

            foreach ($loadout['bodyRunes'] as $socket => $rune) {
                self::element($xml, 'RuneSlot', ['slotName' => BodyRunes::POB_SLOTS[$socket], 'runeName' => $rune]);
            }

            $xml->endElement();
        }

        $xml->endElement();
    }

    private function writeSkills(XMLWriter $xml, int $active): void
    {
        $xml->startElement('Skills');
        $xml->writeAttribute('activeSkillSet', (string) ($active + 1));

        foreach ($this->loadouts as $index => $loadout) {
            $xml->startElement('SkillSet');
            self::attributes($xml, ['id' => $index + 1, 'title' => $loadout['title']]);

            foreach ($loadout['groups'] as $group) {
                $xml->startElement('Skill');
                self::attributes($xml, ['enabled' => 'true', 'label' => '', 'mainActiveSkill' => $group['mainSkill'], 'mainActiveSkillCalcs' => $group['calcsMainSkill'], 'source' => $group['source'], 'slot' => $group['slot']]);

                foreach (TreeAllocation::WEAPON_SETS as $set) {
                    $xml->writeAttribute("set{$set}", in_array($set, $group['weaponSets'], true) ? 'true' : 'false');
                }

                foreach ($group['gems'] as $gem) {
                    $xml->startElement('Gem');
                    self::attributes($xml, [
                        'nameSpec' => $gem['name'],
                        'gemId' => $gem['itemId'],
                        'level' => $gem['level'],
                        'quality' => $gem['quality'],
                        'corrupted' => $gem['corrupted'] ? 'true' : 'false',
                        'corruptLevel' => $gem['levelFromCorruption'],
                        'enabled' => 'true',
                        'enableGlobal1' => 'true',
                        'enableGlobal2' => 'true',
                        'count' => 1,
                        'skillMinion' => $gem['minion']['id'] ?? null,
                        'skillMinionCalcs' => $gem['minion']['calcsId'] ?? null,
                        'skillMinionSkill' => $gem['minion']['skill'] ?? null,
                        'skillMinionSkillCalcs' => $gem['minion']['calcsSkill'] ?? null,
                    ]);

                    foreach (['StatSetIndex' => $gem['parts'], 'StatSetCalcsIndex' => $gem['calcsParts']] as $name => $parts) {
                        foreach ($parts as $skill => $part) {
                            self::element($xml, $name, ['grantedEffect' => $skill, 'index' => $part]);
                        }
                    }

                    $xml->endElement();
                }

                $xml->endElement();
            }

            $xml->endElement();
        }

        $xml->endElement();
    }

    private function writeTrees(XMLWriter $xml, int $active): void
    {
        $xml->startElement('Tree');
        $xml->writeAttribute('activeSpec', (string) ($active + 1));

        foreach ($this->loadouts as $loadout) {
            $this->writeTree($xml, $loadout);
        }

        $xml->endElement();
    }

    /**
     * @param  PobLoadout  $loadout
     */
    private function writeTree(XMLWriter $xml, array $loadout): void
    {
        $allocation = $loadout['allocation'];

        $xml->startElement('Spec');
        self::attributes($xml, [
            'title' => $loadout['title'],
            'treeVersion' => $this->treeVersion,
            'classId' => $this->classNumber,
            'ascendClassId' => 0,
            'classInternalId' => $this->classNumber,
            'ascendancyInternalId' => $this->ascendancy['internalId'] ?? '',
            'nodes' => implode(',', $allocation->allocated),
            'masteryEffects' => '',
        ]);

        foreach (TreeAllocation::WEAPON_SETS as $set) {
            $nodes = array_keys($allocation->weaponSets, $set, true);

            if ($nodes !== []) {
                self::element($xml, "WeaponSet{$set}", ['nodes' => implode(',', $nodes)]);
            }
        }

        $xml->startElement('Sockets');

        foreach ($loadout['jewels'] as $node => $id) {
            self::element($xml, 'Socket', ['nodeId' => $node, 'itemId' => $id]);
        }

        $xml->endElement();
        $xml->startElement('Overrides');

        foreach ($allocation->variantChoices as $node => $effect) {
            self::element($xml, 'VariantOverride', ['nodeId' => $node, 'effectId' => $effect]);
        }

        $xml->startElement('AttributeOverride');
        self::attributes($xml, array_combine(
            array_map(static fn (string $attribute): string => "{$attribute}Nodes", TreeAllocation::ATTRIBUTES),
            array_map(static fn (string $attribute): string => implode(',', array_keys($allocation->attributeChoices, $attribute, true)), TreeAllocation::ATTRIBUTES),
        ));

        foreach ($loadout['attributeOptions'] as $node => $name) {
            self::element($xml, 'other', ['id' => $node, 'dn' => $name]);
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
    }

    /**
     * @param  array<string, string|int|null>  $attributes
     */
    private static function element(XMLWriter $xml, string $name, array $attributes): void
    {
        $xml->startElement($name);
        self::attributes($xml, $attributes);
        $xml->endElement();
    }

    /**
     * @param  array<string, string|int|null>  $attributes  one that is null is left out
     */
    private static function attributes(XMLWriter $xml, array $attributes): void
    {
        foreach ($attributes as $name => $value) {
            if ($value !== null) {
                $xml->writeAttribute($name, self::printable((string) $value));
            }
        }
    }

    /** Text without the control characters XML cannot hold, its line ends as PoB splits lines. */
    private static function printable(string $text): string
    {
        return (string) preg_replace('/[^\P{Cc}\n\t]/u', '', mb_scrub($text));
    }
}
