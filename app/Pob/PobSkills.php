<?php

declare(strict_types=1);

namespace App\Pob;

use App\Pob\Data\Gem;
use App\Pob\Data\GemGroup;
use App\Tree\TreeAllocation;
use SimpleXMLElement;

/**
 * Reads the skills of a Path of Building export: the gem groups of its <SkillSet>.
 */
final readonly class PobSkills
{
    public function __construct(private IconResolver $icons) {}

    /** The skill set the build is on, else its first. */
    public static function activeSet(SimpleXMLElement $root): ?SimpleXMLElement
    {
        $active = (int) ($root->Skills['activeSkillSet'] ?? 1);

        foreach ($root->Skills->SkillSet ?? [] as $candidate) {
            if ((int) ($candidate['id'] ?? 0) === $active) {
                return $candidate;
            }
        }

        return $root->Skills->SkillSet[0] ?? null;
    }

    /** Which group the build shows the numbers of, from 1; null for a skill set it is not on. */
    public static function mainGroup(SimpleXMLElement $root, ?SimpleXMLElement $set): ?int
    {
        return $set == self::activeSet($root) ? self::gemNumber($root->Build['mainSocketGroup'] ?? null) : null;
    }

    /**
     * @param  ?int  $mainGroup  see {@see mainGroup}
     * @return list<GemGroup>
     */
    public function groups(?SimpleXMLElement $set, ?int $mainGroup = null): array
    {
        if (! $set instanceof SimpleXMLElement) {
            return [];
        }

        $groups = [];
        $number = 0;

        foreach ($set->Skill as $skill) {
            $number++;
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

                // A skill an item's modifier triggers is there by its name alone.
                $normalizedGemId = $gemId !== '' ? MetadataPath::lastSegment($gemId) : $this->icons->skillGemKey($name);

                $gems[] = new Gem(
                    name: $name,
                    skillId: $skillId !== '' ? $skillId : null,
                    gemId: $normalizedGemId,
                    level: self::gemNumber($gem['level']),
                    quality: self::gemNumber($gem['quality']),
                    isSupport: self::isSupport($gemId, $skillId),
                    icon: $this->icons->gemIcon($normalizedGemId),
                    color: $this->icons->gemColor($normalizedGemId),
                    category: $this->icons->gemCategory($normalizedGemId),
                    description: $this->icons->gemDescription($normalizedGemId),
                    tags: $this->icons->gemTags($normalizedGemId),
                    corrupted: (string) $gem['corrupted'] === 'true',
                    levelFromCorruption: self::gemNumber($gem['corruptLevel']) ?? 0,
                    minion: self::minion($gem),
                    hasMinionItemSet: self::gemNumber($gem['skillMinionItemSet']) !== null,
                    parts: self::parts($gem->StatSetIndex),
                    calcsParts: self::parts($gem->StatSetCalcsIndex),
                );
            }

            // A group with only empty sockets carries no gems - drop it.
            if ($gems === []) {
                continue;
            }

            $groups[] = new GemGroup(
                label: (string) ($skill['label'] ?? ''),
                gems: $gems,
                weaponSets: self::weaponSets($skill),
                source: self::text($skill['source']),
                slot: self::text($skill['slot']),
                mainSkill: self::gemNumber($skill['mainActiveSkill']) ?? 1,
                calcsMainSkill: self::gemNumber($skill['mainActiveSkillCalcs']) ?? 1,
                isMain: $number === $mainGroup,
            );
        }

        return $groups;
    }

    /**
     * The monsters a build lists as its spectres or tamed beasts: PoB lets a skill summon
     * only those.
     *
     * @param  'Spectre'|'BeastCompanion'  $kind
     * @return list<string>
     */
    public static function monsters(SimpleXMLElement $root, string $kind): array
    {
        $ids = [];

        foreach ($root->Build->{$kind} ?? [] as $monster) {
            $ids[] = (string) $monster['id'];
        }

        return array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));
    }

    /**
     * The weapon sets a skill is used with, as PoB reads them (SkillsTab.lua, LoadSkill): a
     * set not said is one it is used with, but the third of an export from before it goes by
     * the other two. A skill of no set is one of all.
     *
     * @return list<int>
     */
    private static function weaponSets(SimpleXMLElement $skill): array
    {
        $said = static fn (int $set): bool => (string) ($skill["set{$set}"] ?? 'true') === 'true';
        $used = [1 => $said(1), 2 => $said(2)];
        $used[3] = isset($skill['set3']) ? $said(3) : $used[1] && $used[2];

        return array_keys(array_filter($used)) ?: TreeAllocation::WEAPON_SETS;
    }

    /**
     * @return array{id?: string, skill?: int, calcsId?: string, calcsSkill?: int}
     */
    private static function minion(SimpleXMLElement $gem): array
    {
        return array_filter([
            'id' => self::text($gem['skillMinion']),
            'skill' => self::gemNumber($gem['skillMinionSkill']),
            'calcsId' => self::text($gem['skillMinionCalcs']),
            'calcsSkill' => self::gemNumber($gem['skillMinionSkillCalcs']),
        ], static fn (string|int|null $value): bool => $value !== null);
    }

    /**
     * The part picked of each skill of a gem that has several (Bonestorm's "Explosion").
     *
     * @return array<string, int>
     */
    private static function parts(?SimpleXMLElement $picks): array
    {
        $parts = [];

        foreach ($picks ?? [] as $pick) {
            $skill = self::text($pick['grantedEffect']);
            $part = self::gemNumber($pick['index']);

            if ($skill !== null && $part !== null) {
                $parts[$skill] = $part;
            }
        }

        return $parts;
    }

    /** An attribute's text, null where the export has none (or "nil"). */
    private static function text(?SimpleXMLElement $attribute): ?string
    {
        $text = (string) $attribute;

        return $text === '' || $text === 'nil' ? null : $text;
    }

    /** A gem's number, null where the export has none (PoB writes a missing one as "nil"). */
    private static function gemNumber(?SimpleXMLElement $attribute): ?int
    {
        return is_numeric((string) $attribute) ? (int) (string) $attribute : null;
    }

    private static function isSupport(string $gemId, string $skillId): bool
    {
        return str_contains($gemId, 'SupportGem') || str_starts_with($skillId, 'Support');
    }
}
