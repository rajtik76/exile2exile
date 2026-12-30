<?php

declare(strict_types=1);

namespace App\Pob;

use App\Pob\Data\Gem;
use App\Pob\Data\GemGroup;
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

    /**
     * @return list<GemGroup>
     */
    public function groups(?SimpleXMLElement $set): array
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

                $normalizedGemId = $gemId !== '' ? MetadataPath::lastSegment($gemId) : null;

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

    private static function isSupport(string $gemId, string $skillId): bool
    {
        return str_contains($gemId, 'SupportGem') || str_starts_with($skillId, 'Support');
    }
}
