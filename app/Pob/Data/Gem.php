<?php

declare(strict_types=1);

namespace App\Pob\Data;

/**
 * A single skill or support gem within a socket group.
 */
final readonly class Gem
{
    /**
     * @param  ?int  $level  The gem's own level, what corruption changes apart; null when the export has none.
     * @param  ?int  $quality  In percent; null when the export has none.
     * @param  ?string  $icon  Web path to the gem icon, or null when art is unavailable.
     * @param  ?string  $color  Socket colour letter: b, g, r or w.
     * @param  ?string  $category  Human label for the gem kind (e.g. "Support Gem").
     * @param  ?string  $description  Readable gem description, or null when unavailable.
     * @param  list<string>  $tags  Gem tags (e.g. attack, melee, projectile).
     * @param  array{id?: string, skill?: int, calcsId?: string, calcsSkill?: int}  $minion  The minion picked of the skill's, and the one of PoB's Calcs tab; empty without one.
     * @param  array<string, int>  $parts  The part picked of each of its skills that has several, by GGG's id of the skill.
     * @param  array<string, int>  $calcsParts  And in PoB's Calcs tab.
     * @param  bool  $hasMinionItemSet  Whether the minion wears an item set of the export.
     */
    public function __construct(
        public string $name,
        public ?string $skillId,
        public ?string $gemId,
        public ?int $level,
        public ?int $quality,
        public bool $isSupport,
        public ?string $icon = null,
        public ?string $color = null,
        public ?string $category = null,
        public ?string $description = null,
        public array $tags = [],
        public bool $corrupted = false,
        public int $levelFromCorruption = 0,
        public array $minion = [],
        public bool $hasMinionItemSet = false,
        public array $parts = [],
        public array $calcsParts = [],
    ) {}

    /**
     * @return array{
     *     name: string,
     *     skillId: ?string,
     *     gemId: ?string,
     *     level: ?int,
     *     quality: ?int,
     *     isSupport: bool,
     *     icon: ?string,
     *     color: ?string,
     *     category: ?string,
     *     description: ?string,
     *     tags: list<string>,
     *     corrupted: bool,
     *     levelFromCorruption: int,
     *     minion: array{id?: string, skill?: int, calcsId?: string, calcsSkill?: int},
     *     parts: array<string, int>,
     *     calcsParts: array<string, int>,
     * }
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'skillId' => $this->skillId,
            'gemId' => $this->gemId,
            'level' => $this->level,
            'quality' => $this->quality,
            'isSupport' => $this->isSupport,
            'icon' => $this->icon,
            'color' => $this->color,
            'category' => $this->category,
            'description' => $this->description,
            'tags' => $this->tags,
            'corrupted' => $this->corrupted,
            'levelFromCorruption' => $this->levelFromCorruption,
            'minion' => $this->minion,
            'parts' => $this->parts,
            'calcsParts' => $this->calcsParts,
        ];
    }
}
