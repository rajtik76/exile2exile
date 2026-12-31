<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * What a player puts on an item over its own mods: the enchantments of a corruption and the
 * passives an amulet is instilled with, by GGPK mod id, and the kinds of quality a Catalyst
 * gives (item-extractor's `qualityTypes`). Empty for data from before the extract had them.
 *
 * @phpstan-type QualityType array{name: string, catalyst: string, itemClasses: list<string>, tags: list<string>, implicits: bool, explicits: bool}
 */
final class EnchantCatalog
{
    /** The mods of an amulet's instilled passives, the passive's skill id their value, in the order they are taken. */
    public const array INSTILLED = ['GrantedPassive', 'GrantedPassive2', 'GrantedPassive3', 'GrantedPassive4'];

    private const string INSTILLED_PASSIVES = 'public/tree/current/instilled-passives.json';

    private const string QUALITY_TYPES = 'public/tree/current/quality-types.json';

    /** @var array<string, array<string, mixed>>|null */
    private ?array $corruptions = null;

    /** @var array<string, QualityType>|null */
    private ?array $qualityTypes = null;

    /** @var array<int, string>|null */
    private ?array $passives = null;

    public function __construct(
        private readonly GameDataStore $store,
        private readonly UniqueModCatalog $mods,
        private readonly ItemCatalog $items,
    ) {}

    /**
     * The mods a corruption puts on an item, by id.
     *
     * @return array<string, array<string, mixed>>
     */
    public function corruptions(): array
    {
        return $this->corruptions ??= $this->store->remembered('corruptions', fn (): array => array_intersect_key(
            $this->store->load('ggpk/unique_mods.json'),
            array_flip(array_filter($this->store->load('ggpk/corruptions.json'), is_string(...))),
        ));
    }

    /**
     * The record of an enchantment, null for a mod that is none.
     *
     * @return array<string, mixed>|null
     */
    public function record(string $id): ?array
    {
        return in_array($id, self::INSTILLED, true)
            ? ($this->mods->mods([$id])[$id] ?? null)
            : ($this->corruptions()[$id] ?? null);
    }

    /** The name of the passive with the skill id an instilled one names, null for none that can be. */
    public function passive(int $skill): ?string
    {
        return $this->passives()[$skill] ?? null;
    }

    /**
     * The skill id of the passive of a name, null for none that can be instilled, or for a
     * name two of them have ("Devastation"): it does not say which one it is.
     */
    public function passiveSkill(string $name): ?int
    {
        $skills = array_keys($this->passives(), $name, true);

        return count($skills) === 1 ? $skills[0] : null;
    }

    /**
     * @return array<string, QualityType>
     */
    public function qualityTypes(): array
    {
        /** @var array<string, QualityType> $types */
        $types = $this->qualityTypes ?? $this->store->loadJson(self::QUALITY_TYPES);

        return $this->qualityTypes = $types;
    }

    /**
     * The kind of quality an item of the class has, by its Catalyst as Path of Building
     * names it ("Neural", a jewel's too) or by its line in the game ("Quality (Mana Modifiers)").
     */
    public function qualityType(string $name, ?string $itemClass): ?string
    {
        return array_find_key(
            $this->qualityTypes(),
            fn (array $type): bool => in_array($itemClass, $type['itemClasses'], true)
                && in_array($name, [$type['name'], $this->catalystName($type)], true),
        );
    }

    /**
     * The Catalyst of a kind of quality as Path of Building names it: "Neural".
     *
     * @param  QualityType  $type
     */
    public function catalystName(array $type): string
    {
        return (string) preg_replace('/^Refined | Catalyst$/', '', $this->items->name($type['catalyst']) ?? $type['catalyst']);
    }

    /**
     * The passives that can be instilled, notables and a jewel socket (Zarokh's Gift), as
     * tree-core's `instillableNodes` gives them to the extract.
     *
     * @return array<int, string>
     */
    private function passives(): array
    {
        return $this->passives ??= array_column($this->store->loadJson(self::INSTILLED_PASSIVES), 'name', 'skill');
    }
}
