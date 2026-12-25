<?php

declare(strict_types=1);

namespace App\Support\Markdown;

use App\Pob\IconResolver;
use App\Support\Planner\PlanReferences;

/**
 * Names the gems, runes, bases and uniques a plan refers to, in its equipment and inside
 * the author's Markdown.
 */
final readonly class ReferenceText
{
    public function __construct(private IconResolver $icons) {}

    /**
     * The author's Markdown with each inline reference token as the name it shows.
     */
    public function prose(string $text): string
    {
        return trim((string) preg_replace_callback(
            PlanReferences::TOKEN_PATTERN,
            fn (array $token): string => $this->icons->resolveReference($token[1], $token[2])['name'] ?? $token[3],
            $text,
        ));
    }

    /**
     * Whether a gem is a skill of its own, so one in a meta gem's socket is no support of it.
     *
     * @param  array{type: string, id: string}  $gem
     */
    public function isSkill(array $gem): bool
    {
        return in_array($this->icons->resolveReference($gem['type'], $gem['id'])['category'] ?? null, ['Skill Gem', 'Meta Skill Gem'], true);
    }

    /**
     * @param  array{type: string, id: string}  $reference
     */
    public function name(array $reference): string
    {
        return $this->icons->resolveReference($reference['type'], $reference['id'])['name'] ?? $reference['id'];
    }
}
