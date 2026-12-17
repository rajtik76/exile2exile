<?php

declare(strict_types=1);

namespace App\Filter\Neversink;

use App\Filter\Custom\FilterCategory;
use RuntimeException;

/**
 * Checks a staged NeverSink release before it goes live: every style and strictness the app
 * offers is there and stamped as such, every marker the generator styles through still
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
    public function problems(string $directory, string $tag, ?string $liveDirectory): array
    {
        $problems = [];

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

                foreach ($this->fileProblems($body, $tag, $style, $strictness, $live) as $problem) {
                    $problems[] = "{$name}: {$problem}";
                }
            }
        }

        return $problems;
    }

    /** @return list<string> */
    private function fileProblems(string $body, string $tag, NeversinkStyle $style, NeversinkStrictness $strictness, ?string $live): array
    {
        $problems = [];

        $stamps = [
            'VERSION' => $tag,
            'TYPE' => strtoupper($strictness->value),
            'STYLE' => strtoupper($style->value),
        ];

        foreach ($stamps as $field => $expected) {
            if (preg_match('/^# '.$field.':\s+'.preg_quote($expected, '/').'\s*$/m', $body) !== 1) {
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

    private function blockCount(string $body): int
    {
        $count = preg_match_all('/^(Show|Hide)\b/m', $body);

        if ($count === false) {
            throw new RuntimeException('Could not count the blocks of a NeverSink filter: '.preg_last_error_msg());
        }

        return $count;
    }
}
