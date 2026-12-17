<?php

declare(strict_types=1);

namespace App\Filter\Neversink;

use App\Filter\Custom\FilterCategory;
use RuntimeException;

/**
 * Checks a staged NeverSink release before it goes live: every style and strictness the app
 * offers is there and stamped as such, all files carry the same VERSION (NeverSink's own, which
 * need not match the GitHub tag: 0.10.4a shipped as 0.10.4), every marker the generator styles through still
 * resolves, the Custom categories are still found, and no file lost a large share of the
 * live one's blocks.
 */
final class NeversinkReleaseValidator
{
    /**
     * @param  string  $directory  the staged release (<style>/<strictness>.filter)
     * @param  string|null  $liveDirectory  the release it would replace, for the block-count check
     * @return list<string> the problems found; empty when the release is fit to go live
     */
    public function problems(string $directory, ?string $liveDirectory): array
    {
        $problems = [];
        $versions = [];

        foreach (NeversinkStyle::cases() as $style) {
            foreach (NeversinkStrictness::cases() as $strictness) {
                $name = "{$style->value}/{$strictness->value}.filter";
                $path = "{$directory}/{$name}";

                if (! is_file($path)) {
                    $problems[] = "{$name}: missing";

                    continue;
                }

                $body = (string) file_get_contents($path);
                $live = $liveDirectory !== null && is_file("{$liveDirectory}/{$name}")
                    ? (string) file_get_contents("{$liveDirectory}/{$name}")
                    : null;

                $versions[$this->stamp($body, 'VERSION') ?? 'none'][] = $name;

                foreach ($this->fileProblems($body, $style, $strictness, $live) as $problem) {
                    $problems[] = "{$name}: {$problem}";
                }
            }
        }

        if (count($versions) > 1) {
            $problems[] = 'files carry different versions: '.implode(', ', array_map(
                static fn (string $version, array $names): string => sprintf('%s (%d)', $version, count($names)),
                array_keys($versions),
                $versions,
            ));
        }

        return $problems;
    }

    /** @return list<string> */
    private function fileProblems(string $body, NeversinkStyle $style, NeversinkStrictness $strictness, ?string $live): array
    {
        $problems = [];

        $stamps = [
            'TYPE' => strtoupper($strictness->value),
            'STYLE' => strtoupper($style->value),
        ];

        foreach ($stamps as $field => $expected) {
            if ($this->stamp($body, $field) !== $expected) {
                $problems[] = "header {$field} is not {$expected}";
            }
        }

        $extractor = new NeversinkStyleExtractor($body);

        foreach (NeversinkStyleTheme::LADDERS as $ladderName => $ladder) {
            foreach ($ladder as $index => $markers) {
                if ($extractor->firstStyle($markers) === []) {
                    $problems[] = sprintf('%s tier %d has no styled block (%s)', $ladderName, $index + 1, implode(', ', $markers));
                }
            }
        }

        if (FilterCategory::availableIn($body) === []) {
            $problems[] = 'no Custom filter category found';
        }

        if ($live !== null) {
            $blocks = $this->blockCount($body);
            $liveBlocks = $this->blockCount($live);
            $floor = (int) ceil($liveBlocks * (1 - config()->float('poe.neversink.max_block_drop_ratio')));

            if ($blocks < $floor) {
                $problems[] = "only {$blocks} blocks, down from {$liveBlocks}";
            }
        }

        return $problems;
    }

    /** A `# FIELD:  value` line of the filter's header, or null when it has none. */
    public function stamp(string $body, string $field): ?string
    {
        return preg_match('/^# '.preg_quote($field, '/').':\s+(\S+)\s*$/m', $body, $match) === 1 ? $match[1] : null;
    }

    private function blockCount(string $body): int
    {
        $count = preg_match_all('/^(Show|Hide)\b/m', $body);

        if ($count === false) {
            throw new RuntimeException('Could not count the blocks of a NeverSink filter: '.preg_last_error_msg());
        }

        return $count;
    }
}
