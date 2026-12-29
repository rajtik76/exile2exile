<?php

declare(strict_types=1);

namespace App\Pob\Data;

use App\Pob\Uniques\VariantSelection;

/**
 * An equipped item, normalized from PoB's raw item text block.
 */
final readonly class EquippedItem
{
    /**
     * @param  list<string>  $mods  Implicit mods first, then explicit, in source order.
     * @param  ?string  $icon  Web path to the item icon, or null when art is unavailable.
     * @param  bool  $twoHanded  Whether this is a two-handed weapon (occupies the off-hand).
     * @param  list<array{name: string, icon: ?string, levelRequirement: ?int, effects: list<string>}>  $runes  Runes socketed into the item.
     * @param  ?VariantSelection  $variantSelection  The item's own PoB variant pick (normalised), null when it has no variants.
     * @param  list<array{id: string, positions: list<float>}>  $affixes  Its affixes by mod id, each with where in their ranges its rolls are; none where the text names none.
     * @param  list<string>  $enchants  Lines added to the item over its own mods: an anointment, a corruption's implicit.
     * @param  bool  $foil  Whether it is a unique in its foil version.
     * @param  ?string  $qualityKind  The Catalyst that gave its quality ("Neural"), or how the game's text names it ("Quality (Mana Modifiers)").
     * @param  array<string, list<list<string>>>  $marks  The marks its text gives its explicit lines ("fractured", "crafted", "desecrated"), by the line, one list for each time it has it.
     * @param  ?int  $socketCount  How many rune sockets it has where its runes are not named (the game's text), null where they are.
     * @param  ?string  $baseId  Which of the bases of its name it is, the end of GGG's id of it; null where the text does not say.
     * @param  array{str: int, dex: int, int: int}|null  $baseRequirements  The attributes the text says its base requires.
     * @param  bool  $magnitudesApplied  Whether its lines show their rolls raised by its modifiers of modifiers ("increased Explicit Resistance Modifier magnitudes").
     * @param  list<string>  $taggedLines  Its lines without its Catalyst's quality in them: Path of Building adds that by the tags it gives them.
     */
    public function __construct(
        public string $slot,
        public string $rarity,
        public string $name,
        public string $baseType,
        public ?int $itemLevel,
        public int $implicitsCount,
        public array $mods,
        public ?string $icon = null,
        public bool $twoHanded = false,
        public ?string $itemClass = null,
        public ?int $levelRequirement = null,
        public array $runes = [],
        public ?int $requiredStrength = null,
        public ?int $requiredDexterity = null,
        public ?int $requiredIntelligence = null,
        public ?int $quality = null,
        public ?int $armour = null,
        public ?int $evasion = null,
        public ?int $energyShield = null,
        public ?int $block = null,
        public bool $corrupted = false,
        public ?VariantSelection $variantSelection = null,
        public bool $sanctified = false,
        public ?int $socketCount = null,
        public array $affixes = [],
        public array $enchants = [],
        public bool $mirrored = false,
        public bool $foil = false,
        public ?string $qualityKind = null,
        public array $marks = [],
        public ?string $baseId = null,
        public ?array $baseRequirements = null,
        public bool $magnitudesApplied = false,
        public array $taggedLines = [],
    ) {}

    /**
     * @return list<string>
     */
    public function implicitMods(): array
    {
        return array_slice($this->mods, 0, $this->boundedImplicits());
    }

    /**
     * @return list<string>
     */
    public function explicitMods(): array
    {
        return array_slice($this->mods, $this->boundedImplicits());
    }

    /**
     * The implicit count clamped to the real mod-line count, so a malformed
     * "Implicits: N" (negative or over-range) can't misclassify every mod line.
     */
    private function boundedImplicits(): int
    {
        return max(0, min($this->implicitsCount, count($this->mods)));
    }

    /**
     * @return array{
     *     slot: string,
     *     rarity: string,
     *     name: string,
     *     baseType: string,
     *     itemLevel: ?int,
     *     icon: ?string,
     *     twoHanded: bool,
     *     itemClass: ?string,
     *     levelRequirement: ?int,
     *     requiredStrength: ?int,
     *     requiredDexterity: ?int,
     *     requiredIntelligence: ?int,
     *     quality: ?int,
     *     armour: ?int,
     *     evasion: ?int,
     *     energyShield: ?int,
     *     block: ?int,
     *     corrupted: bool,
     *     runes: list<array{name: string, icon: ?string, levelRequirement: ?int, effects: list<string>}>,
     *     implicitMods: list<string>,
     *     explicitMods: list<string>,
     * }
     */
    public function toArray(): array
    {
        return [
            'slot' => $this->slot,
            'rarity' => $this->rarity,
            'name' => $this->name,
            'baseType' => $this->baseType,
            'itemLevel' => $this->itemLevel,
            'icon' => $this->icon,
            'twoHanded' => $this->twoHanded,
            'itemClass' => $this->itemClass,
            'levelRequirement' => $this->levelRequirement,
            'requiredStrength' => $this->requiredStrength,
            'requiredDexterity' => $this->requiredDexterity,
            'requiredIntelligence' => $this->requiredIntelligence,
            'quality' => $this->quality,
            'armour' => $this->armour,
            'evasion' => $this->evasion,
            'energyShield' => $this->energyShield,
            'block' => $this->block,
            'corrupted' => $this->corrupted,
            'runes' => $this->runes,
            'implicitMods' => $this->implicitMods(),
            'explicitMods' => $this->explicitMods(),
        ];
    }
}
