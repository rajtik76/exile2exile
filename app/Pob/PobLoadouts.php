<?php

declare(strict_types=1);

namespace App\Pob;

use SimpleXMLElement;

/**
 * Pairs the passive trees, item sets and skill sets of an export into loadouts, by the
 * rules of Path of Building (`GetLoadouts` in its BuildExportPoE2.lua): sets of one title
 * belong together, as do sets sharing an identifier in braces ("Mapping {2}", "Gear {1,2}"),
 * and a set that is the only one of its kind belongs to every tree.
 *
 * What differs, so that no tree is lost: config sets do not count (a loadout none belongs to
 * has the active one), the active tree always makes a loadout, without a pair with the active item and
 * skill set, trees of one title are a loadout each (there the first stands for all), and
 * the title of an old league's tree does not carry its version.
 *
 * Loadouts of another class or ascendancy than the active tree's are left out: a plan has
 * one of each.
 *
 * @phpstan-type PairedSets array{name: string, active: bool, spec: SimpleXMLElement, itemSet: ?SimpleXMLElement, skillSet: ?SimpleXMLElement, configSet: ?SimpleXMLElement}
 */
final class PobLoadouts
{
    /** Most loadouts read of one export, so that junk stays cheap to import. */
    public const int MAX_LOADOUTS = 16;

    /** Most trees and most sets of a kind looked at: several times what a real build has. */
    private const int MAX_SETS = 100;

    private const string DEFAULT_TITLE = 'Default';

    /** @var list<PairedSets> */
    private array $loadouts = [];

    /** @var list<string> */
    private array $leftOut = [];

    /** @var array<string, string> */
    private array $spareSets;

    /** @var list<SimpleXMLElement> */
    private readonly array $itemSets;

    /** @var list<SimpleXMLElement> */
    private readonly array $skillSets;

    /** @var list<SimpleXMLElement> */
    private readonly array $configSets;

    public function __construct(
        private readonly SimpleXMLElement $root,
        private readonly SimpleXMLElement $activeSpec,
        private readonly ?SimpleXMLElement $activeItemSet,
        private readonly ?SimpleXMLElement $activeSkillSet,
        private readonly ?SimpleXMLElement $activeConfigSet = null,
    ) {
        $this->itemSets = self::elements($root->Items->ItemSet ?? null);
        $this->skillSets = self::elements($root->Skills->SkillSet ?? null);
        $this->configSets = self::elements($root->Config->ConfigSet ?? null);

        $this->spareSets = array_merge(
            ...array_map(static fn (SimpleXMLElement $set): array => self::sets($set, null), $this->itemSets),
            ...array_map(static fn (SimpleXMLElement $set): array => self::sets(null, $set), $this->skillSets),
            ...array_map(static fn (SimpleXMLElement $set): array => self::sets(null, null, $set), $this->configSets),
        );

        $this->pair();
        $this->matchClass();
        $this->limit();
    }

    /**
     * The sets by what they are called in a report, keyed so that two of one title stay apart.
     *
     * @return array<string, string>
     */
    public static function sets(?SimpleXMLElement $itemSet, ?SimpleXMLElement $skillSet, ?SimpleXMLElement $configSet = null): array
    {
        $sets = [];

        if ($itemSet !== null) {
            $sets['item-'.$itemSet['id']] = sprintf('Item set "%s"', self::name(self::title($itemSet)));
        }

        if ($skillSet !== null) {
            $sets['skill-'.$skillSet['id']] = sprintf('Skill set "%s"', self::name(self::title($skillSet)));
        }

        if ($configSet !== null && isset($configSet['id'])) {
            $sets['config-'.$configSet['id']] = sprintf('Config set "%s"', self::name(self::title($configSet)));
        }

        return $sets;
    }

    /** GGG's id of the tree's ascendancy, or its number in an export too old to have it; null without one. */
    public static function ascendancy(SimpleXMLElement $spec): ?string
    {
        $id = (string) ($spec['ascendancyInternalId'] ?? $spec['ascendClassId'] ?? '');

        return in_array($id, ['', '0', 'nil'], true) ? null : $id;
    }

    /**
     * Those paired by title first, then those by identifier, each in the order of the trees.
     *
     * @return list<PairedSets>
     */
    public function loadouts(): array
    {
        return $this->loadouts;
    }

    /**
     * The trees without a loadout and the loadouts left out, each with the reason, for the
     * author to read.
     *
     * @return list<string>
     */
    public function leftOut(): array
    {
        return $this->leftOut;
    }

    /**
     * The export's sets, but for those of a loadout already named as left out.
     *
     * @return array<string, string> see {@see sets}
     */
    public function spareSets(): array
    {
        return $this->spareSets;
    }

    private function pair(): void
    {
        $byTitle = [];
        $byLink = [];

        foreach (self::elements($this->root->Tree->Spec ?? null) as $spec) {
            $isActive = $spec == $this->activeSpec;
            $title = self::title($spec);
            $links = self::links($title);
            $paired = [];

            foreach ($links === [] ? [null] : $links as $link) {
                $itemSet = self::partner($this->itemSets, $title, $link);
                $skillSet = self::partner($this->skillSets, $title, $link);

                if ($itemSet === false || $skillSet === false) {
                    continue;
                }

                $paired[] = [
                    'name' => self::name($title, $link),
                    'active' => false,
                    'spec' => $spec,
                    'itemSet' => $itemSet,
                    'skillSet' => $skillSet,
                    'configSet' => self::partner($this->configSets, $title, $link) ?: $this->activeConfigSet,
                ];
            }

            if ($isActive) {
                $paired = $this->withActive($paired, $spec, self::name($title));
            } elseif ($paired === []) {
                $this->leftOut[] = sprintf('Tree "%s": no item set and skill set belong to it', self::name($title));
            }

            if ($links === []) {
                array_push($byTitle, ...$paired);
            } else {
                array_push($byLink, ...$paired);
            }
        }

        $this->loadouts = [...$byTitle, ...$byLink];

        // Past MAX_SETS.
        if (array_filter(array_column($this->loadouts, 'active')) === []) {
            array_push($this->loadouts, ...$this->withActive([], $this->activeSpec, self::name(self::title($this->activeSpec))));
        }
    }

    /**
     * The active tree's loadouts with the open one marked: the one of the open sets, else
     * the first, else one made of the open sets.
     *
     * @param  list<PairedSets>  $paired
     * @return list<PairedSets>
     */
    private function withActive(array $paired, SimpleXMLElement $spec, string $name): array
    {
        if ($paired === []) {
            return [[
                'name' => $name,
                'active' => true,
                'spec' => $spec,
                'itemSet' => $this->activeItemSet,
                'skillSet' => $this->activeSkillSet,
                'configSet' => $this->activeConfigSet,
            ]];
        }

        $open = 0;

        foreach ($paired as $index => $loadout) {
            if ($loadout['itemSet'] == $this->activeItemSet && $loadout['skillSet'] == $this->activeSkillSet) {
                $open = $index;

                break;
            }
        }

        return array_map(
            static fn (array $loadout, int $index): array => [...$loadout, 'active' => $index === $open],
            $paired,
            array_keys($paired),
        );
    }

    /** Before {@see limit}, so that loadouts no plan can hold take no room. */
    private function matchClass(): void
    {
        $class = self::classId($this->activeSpec);
        $ascendancy = self::ascendancy($this->activeSpec);

        $this->keep(static function (array $loadout) use ($class, $ascendancy): ?string {
            $own = self::ascendancy($loadout['spec']);
            $matches = self::classId($loadout['spec']) === $class
                && ($own === null || $ascendancy === null || $own === $ascendancy);

            return $matches ? null : 'another class or ascendancy';
        });
    }

    private static function classId(SimpleXMLElement $spec): string
    {
        return (string) ($spec['classInternalId'] ?? $spec['classId'] ?? '');
    }

    /** Keep the first {@see MAX_LOADOUTS}, the active one among them. */
    private function limit(): void
    {
        $room = self::MAX_LOADOUTS - 1;

        $this->keep(static function (array $loadout) use (&$room): ?string {
            return $loadout['active'] || $room-- > 0 ? null : sprintf('over the limit of %d', self::MAX_LOADOUTS);
        });
    }

    /**
     * @param  callable(PairedSets): ?string  $reasonAgainst  why a loadout is left out, null to keep it
     */
    private function keep(callable $reasonAgainst): void
    {
        $kept = [];

        foreach ($this->loadouts as $loadout) {
            $reason = $reasonAgainst($loadout);

            if ($reason === null) {
                $kept[] = $loadout;

                continue;
            }

            $this->leftOut[] = "Loadout \"{$loadout['name']}\": {$reason}";
            $this->spareSets = array_diff_key($this->spareSets, self::sets($loadout['itemSet'], $loadout['skillSet'], $loadout['configSet']));
        }

        $this->loadouts = $kept;
    }

    /**
     * The set that belongs to a tree; null where the export has none of the kind at all,
     * false where it has some and none belongs.
     *
     * @param  list<SimpleXMLElement>  $sets
     */
    private static function partner(array $sets, string $title, ?string $link): SimpleXMLElement|false|null
    {
        if (count($sets) < 2) {
            return $sets[0] ?? null;
        }

        // As there: the first set of a title; the last one of an identifier, unless the first
        // of all is titled as the loadout.
        if ($link !== null && self::title($sets[0]) === self::listed($title, $link)) {
            return $sets[0];
        }

        foreach ($link === null ? $sets : array_reverse($sets) as $set) {
            $setTitle = self::title($set);
            $setLinks = self::links($setTitle);

            // A set with identifiers is known by them alone, whatever its title.
            if ($link === null ? $setLinks === [] && $setTitle === $title : in_array($link, $setLinks, true)) {
                return $set;
            }
        }

        return false;
    }

    private static function title(SimpleXMLElement $set): string
    {
        return isset($set['title']) ? (string) $set['title'] : self::DEFAULT_TITLE;
    }

    /**
     * @return list<string>
     */
    private static function links(string $title): array
    {
        if (preg_match('/\{([A-Za-z0-9,]+)\}/', $title, $match) !== 1) {
            return [];
        }

        $links = array_unique(array_filter(explode(',', $match[1]), static fn (string $link): bool => $link !== ''));

        return array_slice($links, 0, self::MAX_SETS);
    }

    /** A loadout's title in Path of Building's own list: the tree's, with the one identifier it is by. */
    private static function listed(string $title, ?string $link): string
    {
        if ($link === null) {
            return $title;
        }

        preg_match('/\{[A-Za-z0-9,]+\}/', $title, $identifiers);
        $name = trim(str_replace($identifiers[0] ?? '', '', $title));

        return ($name === '' ? self::DEFAULT_TITLE : $name)." {{$link}}";
    }

    /** The name for the author: without the braces it ends with and the colour codes (^7, ^xFF0000). */
    private static function name(string $title, ?string $link = null): string
    {
        $name = trim((string) preg_replace(
            ['/ \{.*?\}$/s', '/\^(?:x[0-9A-Fa-f]{6}|[0-9])/'],
            '',
            self::listed($title, $link ?? self::links($title)[0] ?? null),
        ));

        return $name === '' ? self::DEFAULT_TITLE : $name;
    }

    /**
     * @return list<SimpleXMLElement>
     */
    private static function elements(?SimpleXMLElement $elements): array
    {
        $list = [];

        foreach ($elements ?? [] as $element) {
            if (count($list) >= self::MAX_SETS) {
                break;
            }

            $list[] = $element;
        }

        return $list;
    }
}
