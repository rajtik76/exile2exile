<?php

declare(strict_types=1);

namespace App\Support\Planner;

use App\Http\Requests\PlanRequest;
use App\Pob\GameData\UniqueCatalog;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;

/**
 * The stored shape of one equipped item on the plan's paper-doll: its rarity,
 * base/unique reference, author-typed name, defensive properties, modifier
 * references, rune sockets and gearing priority. Owns the per-slot limits and the
 * canonicaliser/validator for that shape; the affix rules that need the GGPK mod
 * catalogue (per-rarity prefix/suffix counts, families, value ranges, base
 * compatibility) live in {@see ModCatalogue::modErrors}.
 */
final class PlanItemSchema
{
    /** Most skills an item says the level of, and the highest level of one. */
    public const int MAX_GRANTED_LEVELS = 8;

    public const int MAX_GRANTED_LEVEL = 40;

    /** Most lines of its definition a unique is without, and the longest of them. */
    public const int MAX_ABSENT_LINES = 40;

    public const int MAX_ABSENT_LINE = 500;

    /**
     * Rarities an equipment item may have (a unique carries a unique ref, the rest a
     * base-type ref plus author-typed mod lines).
     *
     * @var list<string>
     */
    public const array ITEM_RARITIES = ['normal', 'magic', 'rare', 'unique'];

    /** Most author-typed modifier lines an item may carry. */
    private const int MAX_ITEM_STATS = 20;

    /**
     * The lowest mod count that forces rare: magic's hard cap is 1 prefix + 1 suffix (2
     * total, see {@see ModCatalogue::MODS_PER_TYPE}), so nothing above that can be magic.
     */
    private const int MIN_MODS_FOR_RARE = 3;

    /** The rarities an author picks for a base item, lowest first. */
    private const array AFFIX_RARITIES = ['normal', 'magic', 'rare'];

    /** Most rune sockets an item may carry: a unique's own (Atziri's Splendour has six). */
    public const int MAX_ITEM_SOCKETS = 6;

    /** Most jewel sockets any item has: Tabula Rasa's six. */
    private const int MAX_JEWEL_SOCKETS = 6;

    /** Most affixes a jewel carries: a rare's two prefixes and two suffixes, with room to spare. */
    private const int MAX_JEWEL_STATS = 8;

    /**
     * Slots whose items take no rune socket (jewellery, belts, flasks, charms, jewels): what an
     * item whose base is not known is held to.
     *
     * @var list<string>
     */
    private const array SOCKETLESS_SLOTS = ['amulet', 'ring1', 'ring2', 'ring3', 'belt', 'flask1', 'flask2', 'charm1', 'charm2', 'charm3', 'charm4', 'charm5', 'charm6', 'arm1', 'arm2', 'leg1', 'leg2', 'coin1', 'coin2', 'jewel'];

    /**
     * Slots whose items have no rare tier (flasks, charms): what an item whose base is
     * not known is held to.
     *
     * @var list<string>
     */
    private const array NO_RARE_SLOTS = ['flask1', 'flask2', 'charm1', 'charm2', 'charm3', 'charm4', 'charm5', 'charm6'];

    /** Longest author-typed item name (e.g. a rare's rolled name, "Rift Pelt"). */
    public const int MAX_ITEM_NAME_LENGTH = 60;

    /**
     * The item's own defensive/quality properties, as the game tooltip shows them (the
     * computed totals, not affixes): quality, the three defence types, and block chance
     * (shields only). Authored per item, non-negative integers, 0 = the line is hidden.
     *
     * @var list<string>
     */
    public const array ITEM_PROP_KEYS = ['quality', 'armour', 'evasion', 'energyShield', 'block'];

    /** The three defence types; triple-hybrid bases carry all of them at once. */
    public const array ITEM_DEFENCE_KEYS = ['armour', 'evasion', 'energyShield'];

    /**
     * Validation ceiling for item quality. Ordinary gear caps at 20%, but "+X% to
     * Maximum Quality" modifiers and implicits stack well past it (a corrupted Refined
     * Breach Ring shows +73%), so the ceiling is generous rather than a game rule.
     */
    public const int MAX_ITEM_QUALITY = 100;

    /**
     * Item-level bounds. The game's item level tracks the monster level of the zone an
     * item dropped in and gates which affix tiers can roll; 100 is the level cap.
     */
    public const int MAX_ITEM_LEVEL = 100;

    /**
     * Equipment slots the items paper-doll fills, each holding one item reference.
     *
     * @var list<string>
     */
    public const array EQUIPMENT_SLOTS = [
        'weapon1', 'weapon2', 'weapon1swap', 'weapon2swap', 'weapon1set3', 'weapon2set3',
        'helmet', 'amulet', 'body',
        'ring1', 'ring2', 'ring3', 'gloves', 'boots', 'belt',
        'flask1', 'flask2', 'charm1', 'charm2', 'charm3',
        // Path of Building has these too; the paper doll does not draw them yet.
        'charm4', 'charm5', 'charm6', 'arm1', 'arm2', 'leg1', 'leg2', 'coin1', 'coin2',
    ];

    /** The longest id of the game's data a plan stores (its longest is 103 characters). */
    public const int MAX_ID_LENGTH = 150;

    /**
     * Distinct gearing-priority numbers an author can assign - one per equipment slot,
     * so the whole gearing order is expressible without a collision.
     */
    public const int MAX_PRIORITY = 29;

    /**
     * The equipment slot map: known slot => an item (rarity, base/unique ref, attribute
     * requirements, author mod references and rune sockets). Empty items and unknown
     * slots are dropped.
     *
     * @param  array<int|string, mixed>  $slots
     * @return array<string, array{rarity: string, base: array{type: string, id: string}|null, wornAs?: string, runeforgedBase?: string, grantedSkill?: string, grantedLevels?: array<string, int>, absentLines?: list<string>, implicits: list<array{id: string, values: list<int|float>}>, name: string, corrupted: bool, twiceCorrupted?: true, untagged?: true, sanctified: bool, mirrored: bool, foil: bool, itemLevel: int|null, props: array{quality: int, armour: int, evasion: int, energyShield: int, block: int}, qualityType: ?string, enchants: list<array{id: string, values: list<int|float>}>, stats: list<array{modId: ?string, text: string, name: ?string, type: ?string, family: ?string, tier: ?int, rolls: ?list<array{stat: string, min: int|float, max: int|float}>, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true, tags?: list<string>}>, uniqueMods: list<array{id: string, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true}>, picks: array<string, string>, sockets: list<array{type: string, id: string}|null>, jewels: list<array{base: array{type: string, id: string}, rarity: string, name?: string, itemLevel?: int, corrupted?: true, twiceCorrupted?: true, untagged?: true, quality?: int, qualityType?: string, stats: list<array<string, mixed>>}|null>, priority: int|null}>
     */
    public static function canonicalSlots(array $slots): array
    {
        $result = [];
        // A priority number is unique across a phase's equipment; a duplicate (only
        // possible from a forged payload - the UI offers free numbers only) is dropped
        // to null on the later slot, keeping the invariant even for repaired blobs.
        $usedPriorities = [];

        foreach (self::EQUIPMENT_SLOTS as $slot) {
            $entry = $slots[$slot] ?? null;

            if (! is_array($entry)) {
                continue;
            }

            $item = self::canonicalItem($entry);

            if ($item === null) {
                continue;
            }

            $isDuplicate = $item['priority'] !== null && in_array($item['priority'], $usedPriorities, true);
            $usedPriorities[] = $item['priority'];
            $item = $isDuplicate ? self::canonicalItem([...$entry, 'priority' => null]) : $item;

            if ($item !== null) {
                $result[$slot] = $item;
            }
        }

        return $result;
    }

    /**
     * Shape-level validation messages for one authored equipment item, empty when it is
     * legal. These mirror the paper doll's own limits so a forged payload can't bypass
     * what the UI already prevents: a rarity its base takes, sockets within what its base
     * takes by every route (`socketCap`; a unique's as many as its base's cells, at most
     * four, as its own sockets are no data), and a unique carrying no author-typed
     * modifiers (its real stats come from the GGPK unique it references). `$limits` is the
     * base's ({@see IconResolver::itemLimits}); null where the base is not known, and then
     * the slot's ({@see slotLimits}).
     *
     * @param  array<string, mixed>  $item
     * @param  array{socketCap: int, rarities: list<string>|null, cells: int}|null  $limits
     * @return list<string>
     */
    public static function itemErrors(string $slot, array $item, ?array $limits): array
    {
        $errors = [];
        $stats = is_array($item['stats'] ?? null) ? array_values($item['stats']) : [];
        $sockets = is_array($item['sockets'] ?? null) ? $item['sockets'] : [];
        $props = is_array($item['props'] ?? null) ? $item['props'] : [];

        // The author's `rarity`, as {@see canonicalItem} stores it (see {@see rarityOf}).
        $rawBase = is_array($item['base'] ?? null) ? $item['base'] : null;
        $rarity = self::rarityOf($rawBase, $stats, $item['rarity'] ?? null);
        $isUnique = $rarity === 'unique';

        $name = $item['name'] ?? '';

        if (is_string($name) && mb_strlen($name) > self::MAX_ITEM_NAME_LENGTH) {
            $errors[] = 'Item name cannot exceed '.self::MAX_ITEM_NAME_LENGTH.' characters.';
        }

        $quality = $props['quality'] ?? 0;

        if (is_numeric($quality) && (int) $quality > self::MAX_ITEM_QUALITY) {
            $errors[] = 'Quality cannot exceed '.self::MAX_ITEM_QUALITY.'%.';
        }

        $limits ??= self::slotLimits($slot);

        if ($limits['rarities'] !== null && ! in_array($rarity, $limits['rarities'], true)) {
            $errors[] = "This item cannot be {$rarity}.";
        }

        $maxSockets = $isUnique && $limits['socketCap'] > 0
            ? min(max($limits['socketCap'], $limits['cells']), self::MAX_ITEM_SOCKETS)
            : $limits['socketCap'];

        if (count($sockets) > $maxSockets) {
            $errors[] = $maxSockets === 0
                ? 'This item cannot hold rune sockets.'
                : "This item holds at most {$maxSockets} rune sockets.";
        }

        // A unique's modifiers are fixed by the unique itself, so the author picks none
        // (a line an import could not explain stays on it as text) -
        // it may only carry the rolled *value* of each mod the unique already has
        // (uniqueMods), never an author-picked affix (stats). Its level requirement and
        // defensive properties are legitimate to record though (the planner holds no base
        // defence data - typing them is the only way to plan a unique's armour/ES).
        if ($isUnique && array_any($stats, static fn (mixed $stat): bool => ($stat['modId'] ?? null) !== null)) {
            $errors[] = 'A unique item carries its own modifiers and cannot add more.';
        }

        if (! $isUnique && is_array($item['uniqueMods'] ?? null) && $item['uniqueMods'] !== []) {
            $errors[] = 'Only a unique item can carry rolled unique-modifier values.';
        }

        return $errors;
    }

    /**
     * The limits of an item in `$slot` whose base is not known (none picked, a unique not
     * synced yet, data from before item-extractor 1.5): its slot's, loose. Mirrors the
     * client's `slotLimits`.
     *
     * @return array{socketCap: int, rarities: list<string>|null, cells: int}
     */
    private static function slotLimits(string $slot): array
    {
        return [
            'socketCap' => in_array($slot, self::SOCKETLESS_SLOTS, true) ? 0 : self::MAX_ITEM_SOCKETS,
            'rarities' => in_array($slot, self::NO_RARE_SLOTS, true) ? ['normal', 'magic', 'unique'] : null,
            'cells' => 0,
        ];
    }

    /**
     * Coerce one equipment item; returns null when it carries nothing (no base ref,
     * no mod lines and no runes).
     *
     * @param  array<string, mixed>  $entry
     * @return array{rarity: string, base: array{type: string, id: string}|null, wornAs?: string, runeforgedBase?: string, grantedSkill?: string, grantedLevels?: array<string, int>, absentLines?: list<string>, implicits: list<array{id: string, values: list<int|float>}>, name: string, corrupted: bool, twiceCorrupted?: true, untagged?: true, sanctified: bool, mirrored: bool, foil: bool, itemLevel: int|null, props: array{quality: int, armour: int, evasion: int, energyShield: int, block: int}, qualityType: ?string, enchants: list<array{id: string, values: list<int|float>}>, stats: list<array{modId: ?string, text: string, name: ?string, type: ?string, family: ?string, tier: ?int, rolls: ?list<array{stat: string, min: int|float, max: int|float}>, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true, tags?: list<string>}>, uniqueMods: list<array{id: string, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true}>, picks: array<string, string>, sockets: list<array{type: string, id: string}|null>, jewels: list<array{base: array{type: string, id: string}, rarity: string, name?: string, itemLevel?: int, corrupted?: true, twiceCorrupted?: true, untagged?: true, quality?: int, qualityType?: string, stats: list<array<string, mixed>>}|null>, priority: int|null}|null
     */
    public static function canonicalItem(array $entry): ?array
    {
        $base = null;
        $rawBase = $entry['base'] ?? null;

        if (is_array($rawBase)) {
            $type = $rawBase['type'] ?? null;
            $id = $rawBase['id'] ?? null;

            if (in_array($type, ['base', 'unique'], true) && is_string($id) && $id !== '') {
                $base = ['type' => (string) $type, 'id' => $id];
            }
        }

        $stats = [];
        $rawStats = is_array($entry['stats'] ?? null) ? $entry['stats'] : [];

        foreach (array_slice(array_values($rawStats), 0, self::MAX_ITEM_STATS) as $stat) {
            $mod = self::canonicalMod($stat);

            if ($mod !== null) {
                $stats[] = $mod;
            }
        }

        $rarity = self::rarityOf($base, $stats, $entry['rarity'] ?? null);

        $uniqueMods = self::canonicalModValues($entry['uniqueMods'] ?? null);
        $enchants = self::canonicalModValues($entry['enchants'] ?? null);

        $sockets = self::canonicalSockets(is_array($entry['sockets'] ?? null) ? $entry['sockets'] : []);
        $props = self::canonicalProps(is_array($entry['props'] ?? null) ? $entry['props'] : []);

        if ($base === null && $stats === [] && $uniqueMods === [] && $enchants === [] && array_filter($sockets) === [] && array_sum($props) === 0) {
            return null;
        }

        $rawPriority = $entry['priority'] ?? null;
        $priority = is_numeric($rawPriority) && (int) $rawPriority >= 1 && (int) $rawPriority <= self::MAX_PRIORITY
            ? (int) $rawPriority
            : null;

        return [
            'rarity' => $rarity,
            'base' => $base,
            // The base a unique pair of gloves turned into on a Martial Artist (Fists of Stone).
            ...(($base['type'] ?? null) === 'unique' && is_string($entry['wornAs'] ?? null) && self::isIdOrName($entry['wornAs']) ? ['wornAs' => $entry['wornAs']] : []),
            // The base a unique is on where that is not its definition's: what runeforging made
            // of it (a Runemastered Viper Cap), or another of the same name.
            ...(($base['type'] ?? null) === 'unique' && is_string($entry['runeforgedBase'] ?? null) && self::isIdOrName($entry['runeforgedBase']) ? ['runeforgedBase' => $entry['runeforgedBase']] : []),
            // Its base's implicits by mod id at their raw values, as `uniqueMods`; one not
            // here has no roll known.
            'implicits' => ($base['type'] ?? null) === 'base' ? self::canonicalModValues($entry['implicits'] ?? null) : [],
            // The one of the skills its base grants that it has (an Absent Amulet's), by gem.
            ...(($base['type'] ?? null) === 'base' && is_string($entry['grantedSkill'] ?? null) && self::isId($entry['grantedSkill']) ? ['grantedSkill' => $entry['grantedSkill']] : []),
            // The levels of the skills it grants, by gem. Empty where its item level gives them;
            // absent in a plan from before they were kept.
            ...($base !== null && is_array($entry['grantedLevels'] ?? null) ? ['grantedLevels' => self::canonicalGrantedLevels($entry['grantedLevels'])] : []),
            // The lines of its definition a unique does not have (one from before a change of
            // it, a corrupted one), by {@see UniqueCatalog::lineKey}.
            ...(($base['type'] ?? null) === 'unique' && ($absent = self::canonicalAbsentLines($entry['absentLines'] ?? null)) !== [] ? ['absentLines' => $absent] : []),
            'name' => self::canonicalItemName($entry['name'] ?? null),
            'corrupted' => (bool) ($entry['corrupted'] ?? false),
            // A second time, which only a corrupted item can be.
            ...(($entry['corrupted'] ?? false) && ($entry['twiceCorrupted'] ?? false) ? ['twiceCorrupted' => true] : []),
            // Path of Building had none of its lines tagged (an item read off a real character),
            // by which it counts items for some jewels.
            ...(empty($entry['untagged']) ? [] : ['untagged' => true]),
            // The Omen of Sanctification works on a rare item only: a plan that has the flag
            // on another item (stored before the planner held it to that) loses it.
            'sanctified' => $rarity === 'rare' && ($entry['sanctified'] ?? false),
            'mirrored' => (bool) ($entry['mirrored'] ?? false),
            // Only a unique has a foil version.
            'foil' => $rarity === 'unique' && ($entry['foil'] ?? false),
            'itemLevel' => self::canonicalItemLevel($entry['itemLevel'] ?? null),
            'props' => $props,
            // The kind of its quality a Catalyst gave (a key of item-extractor's `qualityTypes`).
            'qualityType' => $props['quality'] > 0 && is_string($entry['qualityType'] ?? null) && preg_match('/^[A-Za-z0-9_]{1,80}$/', $entry['qualityType']) === 1 ? $entry['qualityType'] : null,
            // Its enchantments by GGPK mod id at their raw values: a corruption's, an instilled
            // notable (the notable's skill id its value).
            'enchants' => $enchants,
            'stats' => $stats,
            // A unique's mods by GGPK mod id at their raw values (poe2-toolkit's
            // `ItemMod`), its implicits' and explicits' alike.
            'uniqueMods' => $uniqueMods,
            // A unique's options picked (poe2-toolkit's `UniquePicks`, see UniquePicks),
            // which decide its definition's lines.
            'picks' => $rarity === 'unique' ? self::canonicalPicks($entry['picks'] ?? null) : [],
            'sockets' => $sockets,
            // The jewels in its jewel sockets (Tabula Rasa's six), each a jewel base with its
            // affixes, or null for an empty one.
            'jewels' => self::canonicalJewels(is_array($entry['jewels'] ?? null) ? $entry['jewels'] : []),
            'priority' => $priority,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $levels
     * @return array<string, int>
     */
    private static function canonicalGrantedLevels(array $levels): array
    {
        $kept = array_filter(
            $levels,
            static fn (mixed $level, int|string $gem): bool => is_numeric($level) && $level >= 1 && $level <= self::MAX_GRANTED_LEVEL && self::isId((string) $gem),
            ARRAY_FILTER_USE_BOTH,
        );

        return array_map(intval(...), array_slice($kept, 0, self::MAX_GRANTED_LEVELS));
    }

    /**
     * @return list<string>
     */
    private static function canonicalAbsentLines(mixed $lines): array
    {
        return is_array($lines)
            ? array_slice(array_values(array_unique(array_filter($lines, static fn (mixed $line): bool => is_string($line) && $line !== '' && mb_strlen($line) <= self::MAX_ABSENT_LINE))), 0, self::MAX_ABSENT_LINES)
            : [];
    }

    /** Whether it is written as an id of the game's data is ("Metadata/Items/Gems/SkillGemIceNova"). */
    private static function isId(string $id): bool
    {
        return preg_match('#^[A-Za-z][\w/]{0,'.(self::MAX_ID_LENGTH - 1).'}$#', $id) === 1;
    }

    /** Whether it is an id, or the name of a base a plan from before the ids has and no id is known of ("Fists of Stone"). */
    private static function isIdOrName(string $base): bool
    {
        return self::isId($base) || preg_match("/^[A-Za-z][A-Za-z' -]{0,79}$/", $base) === 1;
    }

    /**
     * The ids of the runes in an item's sockets, in order: what gives it a warping
     * rune's tags (see {@see IconResolver::augmentTags}).
     *
     * @param  array<array-key, mixed>  $item  the item's raw shape (untrusted)
     * @return list<string>
     */
    public static function runeIds(array $item): array
    {
        $sockets = is_array($item['sockets'] ?? null) ? $item['sockets'] : [];

        return array_values(array_filter(array_map(
            static fn (mixed $socket): ?string => is_array($socket) && ($socket['type'] ?? null) === 'rune' && is_string($socket['id'] ?? null) ? $socket['id'] : null,
            $sockets,
        )));
    }

    /**
     * An item's rarity: the one the author stored. Validation holds its mods to it
     * ({@see ModCatalogue::modErrors} by item-core's `affixLimits`: a magic Dusk Amulet
     * takes 2 prefixes, a normal item none), so a forged rarity its mods don't fit is
     * refused rather than stored. A rare may carry a single mod: a bone desecrates a rare
     * item of any count. A unique base is always unique; with no rarity stored (data from
     * before it was, or a unique one on a base that is not) the stats decide
     * ({@see neededRarity}).
     *
     * @param  array{type?: mixed}|null  $base
     * @param  list<array{type?: mixed}>  $stats
     */
    public static function rarityOf(?array $base, array $stats, mixed $stored = null): string
    {
        if (($base['type'] ?? null) === 'unique') {
            return 'unique';
        }

        return in_array($stored, self::AFFIX_RARITIES, true) ? $stored : self::neededRarity($base, $stats);
    }

    /**
     * The least rarity an item's base and stats need by the default prefix and suffix
     * counts, for an item with no rarity stored. Works on both raw
     * (author-submitted) and already-canonicalised base/stats - both carry the same
     * `base.type`/`stat.type` shape. Mirrors the frontend's `deriveRarity`
     * (`itemRarity.ts`).
     *
     * A unique base is always unique. Otherwise each stat carries its own frozen `type`
     * (see {@see canonicalMod}) when it matched a known GGPK affix; an unmatched
     * (author-typed) stat carries none. With every stat matched, the prefix/suffix split
     * is exact: none needs normal, up to one of each magic, anything past that rare.
     * Once at least one stat is unmatched the split can't be read exactly - the total
     * count alone still pins down 0 (normal) and {@see MIN_MODS_FOR_RARE}+ (rare, past
     * magic's 1 prefix + 1 suffix cap); 1-2 falls back to magic.
     *
     * There is no fixed ceiling on the other end - a rune ("+1 Suffix Modifier allowed")
     * or a corruption can push a real rare item's affix count past its base 3+3, so
     * nothing here rejects a high count.
     *
     * @param  array{type?: mixed}|null  $base
     * @param  list<array{type?: mixed}>  $stats
     */
    private static function neededRarity(?array $base, array $stats): string
    {
        if (($base['type'] ?? null) === 'unique') {
            return 'unique';
        }

        $prefixes = 0;
        $suffixes = 0;
        $unknown = 0;

        foreach ($stats as $stat) {
            match ($stat['type'] ?? null) {
                'prefix' => $prefixes++,
                'suffix' => $suffixes++,
                default => $unknown++,
            };
        }

        $total = $prefixes + $suffixes + $unknown;

        if ($total === 0) {
            return 'normal';
        }

        if ($unknown === 0) {
            return $prefixes <= 1 && $suffixes <= 1 ? 'magic' : 'rare';
        }

        return $total < self::MIN_MODS_FOR_RARE ? 'magic' : 'rare';
    }

    /**
     * Coerce an item's author-typed item level: an int clamped to
     * 1..{@see MAX_ITEM_LEVEL}, or null when absent/non-numeric (the line is hidden).
     */
    private static function canonicalItemLevel(mixed $level): ?int
    {
        if (! is_numeric($level)) {
            return null;
        }

        return min(self::MAX_ITEM_LEVEL, max(1, (int) $level));
    }

    /**
     * Coerce an item's author-typed name: trimmed, capped at
     * {@see MAX_ITEM_NAME_LENGTH}, empty string when absent or not a string (a blank
     * name falls back to the base/unique's own name wherever the item is displayed).
     */
    private static function canonicalItemName(mixed $name): string
    {
        if (! is_string($name)) {
            return '';
        }

        return mb_substr(trim($name), 0, self::MAX_ITEM_NAME_LENGTH);
    }

    /**
     * Coerce an item's defensive/quality properties: a non-negative int per key (0 = the
     * line is hidden), as the game tooltip shows them.
     *
     * @param  array<string, mixed>  $props
     * @return array{quality: int, armour: int, evasion: int, energyShield: int, block: int}
     */
    private static function canonicalProps(array $props): array
    {
        $result = [];

        foreach (self::ITEM_PROP_KEYS as $key) {
            $value = $props[$key] ?? 0;
            $result[$key] = is_numeric($value) ? max(0, (int) $value) : 0;
        }

        // Quality caps at 20 by ordinary means; clamp so a stored item is always legal.
        $result['quality'] = min($result['quality'], self::MAX_ITEM_QUALITY);

        return $result;
    }

    /**
     * Coerce an item's jewel sockets: each empty (null) or a jewel, a base with its affixes,
     * its rarity derived from them as an item's is. A jewel without a base is an empty socket.
     *
     * @param  array<array-key, mixed>  $jewels
     * @return list<array{base: array{type: string, id: string}, rarity: string, name?: string, itemLevel?: int, corrupted?: true, twiceCorrupted?: true, untagged?: true, quality?: int, qualityType?: string, stats: list<array<string, mixed>>}|null>
     */
    private static function canonicalJewels(array $jewels): array
    {
        $canonical = [];

        foreach (array_slice(array_values($jewels), 0, self::MAX_JEWEL_SOCKETS) as $jewel) {
            $id = is_array($jewel) && ($jewel['base']['type'] ?? null) === 'base' && is_string($jewel['base']['id'] ?? null) ? $jewel['base']['id'] : '';

            if ($id === '') {
                $canonical[] = null;

                continue;
            }

            $base = ['type' => 'base', 'id' => $id];
            $stats = [];

            foreach (array_slice(array_values(is_array($jewel['stats'] ?? null) ? $jewel['stats'] : []), 0, self::MAX_JEWEL_STATS) as $stat) {
                $mod = self::canonicalMod($stat);

                if ($mod !== null) {
                    $stats[] = $mod;
                }
            }

            $canonical[] = [
                'base' => $base,
                'rarity' => self::rarityOf($base, $stats, $jewel['rarity'] ?? null),
                ...array_filter(['name' => self::canonicalItemName($jewel['name'] ?? null), 'itemLevel' => self::canonicalItemLevel($jewel['itemLevel'] ?? null)]),
                ...(($jewel['corrupted'] ?? false) === true ? ['corrupted' => true] : []),
                ...(($jewel['corrupted'] ?? false) === true && ($jewel['twiceCorrupted'] ?? false) === true ? ['twiceCorrupted' => true] : []),
                ...(empty($jewel['untagged']) ? [] : ['untagged' => true]),
                ...self::canonicalJewelQuality($jewel),
                'stats' => $stats,
            ];
        }

        while ($canonical !== [] && end($canonical) === null) {
            array_pop($canonical);
        }

        return $canonical;
    }

    /**
     * The quality a Catalyst gave a jewel, and of which kind: a jewel has no other.
     *
     * @param  array<array-key, mixed>  $jewel
     * @return array{quality?: int, qualityType?: string}
     */
    private static function canonicalJewelQuality(array $jewel): array
    {
        $quality = is_numeric($jewel['quality'] ?? null) ? min((int) $jewel['quality'], self::MAX_ITEM_QUALITY) : 0;
        $type = $jewel['qualityType'] ?? null;

        return $quality > 0 && is_string($type) && preg_match('/^[A-Za-z0-9_]{1,80}$/', $type) === 1
            ? ['quality' => $quality, 'qualityType' => $type]
            : [];
    }

    /**
     * A jewel in an item in the shape of an item.
     *
     * @param  array<string, mixed>  $jewel
     * @return array<string, mixed>
     */
    public static function jewelAsItem(array $jewel): array
    {
        /** @var array<string, mixed> $item a jewel has a base */
        $item = self::canonicalItem([...$jewel, 'props' => ['quality' => $jewel['quality'] ?? 0]]);

        return $item;
    }

    /**
     * Whether a stored jewel has more prefixes or suffixes than an uncorrupted rare one
     * takes: 2 of each, and one more of the kind a "+1 Prefix Modifier allowed" names. Read
     * off the stored affixes alone, as an upgrade of an old row knows no catalogue.
     *
     * @param  array<string, mixed>  $jewel
     */
    public static function isJewelOverPlainLimits(array $jewel): bool
    {
        $stats = array_filter(is_array($jewel['stats'] ?? null) ? $jewel['stats'] : [], is_array(...));
        $texts = array_column($stats, 'text');

        return array_any(
            ['prefix' => '+1 Prefix Modifier allowed', 'suffix' => '+1 Suffix Modifier allowed'],
            static fn (string $raise, string $type): bool => count(array_keys(array_column($stats, 'type'), $type, true)) > 2 + (in_array($raise, $texts, true) ? 1 : 0),
        );
    }

    /**
     * Coerce an item's rune sockets: an ordered list of slots, each either a rune
     * reference or null (an empty socket).
     *
     * @param  array<int|string, mixed>  $sockets
     * @return list<array{type: string, id: string}|null>
     */
    private static function canonicalSockets(array $sockets): array
    {
        $result = [];

        foreach (array_slice(array_values($sockets), 0, self::MAX_ITEM_SOCKETS) as $socket) {
            if (is_array($socket) && ($socket['type'] ?? null) === 'rune' && is_string($socket['id'] ?? null) && $socket['id'] !== '') {
                $result[] = ['type' => 'rune', 'id' => $socket['id']];
            } else {
                $result[] = null;
            }
        }

        return $result;
    }

    /**
     * Coerce one modifier into its frozen shape - a matched GGPK affix's data copied out
     * at write time (see {@see ModCatalogue::modSnapshot}), or a plain-text line when
     * nothing matched. Unlike a live reference, none of this is ever resolved against the
     * catalogue again, so a future GGPK patch renaming or dropping the affix can never
     * invalidate an already-stored plan. `text` is the only field that must always be
     * present - it is the sole source of truth for display when `modId` is null; every
     * other field is metadata used only while `modId` still resolves (family/tier
     * validation, `HasExplicitMod` names, …). Returns null when there is no text at all.
     *
     * @return array{modId: ?string, text: string, name: ?string, type: ?string, family: ?string, tier: ?int, rolls: ?list<array{stat: string, min: int|float, max: int|float}>, values: list<int|float>, wordedAs?: string, fractured?: true, crafted?: true, desecrated?: true}|null
     */
    private static function canonicalMod(mixed $stat): ?array
    {
        if (! is_array($stat)) {
            return null;
        }

        $text = is_string($stat['text'] ?? null) ? trim((string) $stat['text']) : '';
        $modId = is_string($stat['modId'] ?? null) ? trim((string) $stat['modId']) : '';

        // Backward compatibility: a stat saved before the frozen snapshot shape existed
        // carries only `{modId, values}` - no `text` at all. Re-freeze it here from the
        // live catalogue rather than dropping the mod outright - every view or save of
        // an older plan (predating `MigrateBuildPlanStatSnapshots`) re-runs this until
        // the backfill command persists its snapshot, but that's a cheap in-memory
        // catalogue lookup, not a reason to strip the mod in the meantime.
        if ($text === '' && $modId !== '') {
            $stat = app(ModCatalogue::class)->modSnapshot($modId, self::canonicalValues($stat['values'] ?? null), '');
            $text = trim($stat['text']);
            $modId = is_string($stat['modId'] ?? null) ? trim((string) $stat['modId']) : '';
        }

        if ($text === '') {
            return null;
        }

        $name = is_string($stat['name'] ?? null) ? trim((string) $stat['name']) : '';
        $type = in_array($stat['type'] ?? null, ['prefix', 'suffix'], true) ? (string) $stat['type'] : null;
        $family = is_string($stat['family'] ?? null) ? trim((string) $stat['family']) : '';
        $tier = is_numeric($stat['tier'] ?? null) ? (int) $stat['tier'] : null;

        return [
            'modId' => $modId !== '' ? mb_substr($modId, 0, 120) : null,
            'text' => mb_substr($text, 0, 200),
            'name' => $name !== '' ? mb_substr($name, 0, 120) : null,
            'type' => $type,
            'family' => $family !== '' ? mb_substr($family, 0, 120) : null,
            'tier' => $tier,
            'rolls' => self::canonicalRolls($stat['rolls'] ?? null),
            'values' => self::canonicalValues($stat['values'] ?? null),
            // The mod of the game a line kept as text is worded as.
            ...($modId === '' && is_string($stat['wordedAs'] ?? null) && $stat['wordedAs'] !== '' && strlen($stat['wordedAs']) <= self::MAX_ID_LENGTH ? ['wordedAs' => $stat['wordedAs']] : []),
            ...ModMarks::of($stat),
            ...LineTags::of(['modId' => $modId !== '' ? $modId : null] + $stat),
        ];
    }

    /**
     * Coerce one modifier's frozen roll ranges (one per value it carries), capped at the
     * most ranges any tier carries. Returns null when there are none - the field only has
     * meaning for a matched (non-plain-text) stat.
     *
     * @return list<array{stat: string, min: int|float, max: int|float}>|null
     */
    private static function canonicalRolls(mixed $rawRolls): ?array
    {
        if (! is_array($rawRolls)) {
            return null;
        }

        $rolls = [];

        foreach (array_slice(array_values($rawRolls), 0, 8) as $roll) {
            if (! is_array($roll) || ! is_string($roll['stat'] ?? null) || ! is_numeric($roll['min'] ?? null) || ! is_numeric($roll['max'] ?? null)) {
                continue;
            }

            $rolls[] = ['stat' => $roll['stat'], 'min' => $roll['min'] + 0, 'max' => $roll['max'] + 0];
        }

        return $rolls === [] ? null : $rolls;
    }

    /**
     * @return list<array{id: string, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true}>
     */
    private static function canonicalModValues(mixed $raw): array
    {
        return array_values(array_filter(array_map(
            self::canonicalUniqueMod(...),
            array_slice(array_values(is_array($raw) ? $raw : []), 0, self::MAX_ITEM_STATS),
        )));
    }

    /**
     * Coerce one unique-item mod: its GGPK mod id (a line of the unique's definition) and
     * one raw value per roll, as poe2-toolkit's `ItemMod` holds them. Whether the id and the
     * values fit the unique is the request's check ({@see PlanRequest}).
     * Null without an id.
     *
     * @return array{id: string, values: list<int|float>, fractured?: true, crafted?: true, desecrated?: true}|null
     */
    private static function canonicalUniqueMod(mixed $stat): ?array
    {
        if (! is_array($stat)) {
            return null;
        }

        $id = is_string($stat['id'] ?? null) ? trim((string) $stat['id']) : '';

        if ($id === '' || preg_match('/^[A-Za-z0-9_]{1,120}$/', $id) !== 1) {
            return null;
        }

        return ['id' => $id, 'values' => self::canonicalValues($stat['values'] ?? null), ...ModMarks::of($stat)];
    }

    /**
     * Coerce a unique's options picked: a choice's id to its option's id, both short
     * strings.
     *
     * @return array<string, string>
     */
    private static function canonicalPicks(mixed $raw): array
    {
        $picks = [];

        foreach (is_array($raw) ? $raw : [] as $choice => $option) {
            if (is_string($choice) && $choice !== '' && mb_strlen($choice) <= 40 && (is_string($option) || is_int($option)) && mb_strlen((string) $option) <= 80) {
                $picks[$choice] = (string) $option;
            }
        }

        ksort($picks);

        return $picks;
    }

    /**
     * Coerce a mod's rolled values: numbers kept (numeric strings cast), anything
     * else dropped, capped at the most ranges any tier carries.
     *
     * @return list<int|float>
     */
    private static function canonicalValues(mixed $rawValues): array
    {
        $values = [];

        foreach (array_slice(array_values(is_array($rawValues) ? $rawValues : []), 0, 8) as $value) {
            if (is_int($value) || is_float($value)) {
                $values[] = $value;
            } elseif (is_string($value) && is_numeric($value)) {
                $values[] = $value + 0;
            }
        }

        // A number too long for a float is infinite, which JSON cannot hold.
        return array_values(array_filter($values, static fn (int|float $value): bool => is_finite((float) $value)));
    }
}
