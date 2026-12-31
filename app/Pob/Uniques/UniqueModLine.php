<?php

declare(strict_types=1);

namespace App\Pob\Uniques;

/**
 * A synced PoB unique mod line, e.g. `"+(80-120) to maximum Life"`, split into a stable
 * identity (`key`) and its ranged rolls. The key is the template with every `(min-max)`
 * token blanked to `#` - it survives a rolled value changing. A line with no ranges
 * (flavour text like "Unwavering Stance") has itself as its own key and no rolls -
 * nothing to input, just display text.
 */
final readonly class UniqueModLine
{
    private const string NUMBER = '-?\d+(?:\.\d+)?';

    private const string UNSIGNED = '\d+(?:\.\d+)?';

    private const string RANGE = '/\(('.self::NUMBER.')-('.self::NUMBER.')\)/';

    /** A range with the sign PoB renders it by, and the word a negative roll swaps for its antonym in the game. */
    private const string TOKEN = '/([+-]?)\(('.self::NUMBER.')-('.self::NUMBER.')\)(?:% (increased|reduced|more|less|faster|slower)\b)?/';

    /** @var array<string, string> */
    public const array ANTONYMS = [
        'increased' => 'reduced',
        'reduced' => 'increased',
        'more' => 'less',
        'less' => 'more',
        'faster' => 'slower',
        'slower' => 'faster',
    ];

    /** The words PoB has no antonym of: it writes a negative roll as "-20% faster". */
    private const array SIGNED = ['faster', 'slower'];

    /**
     * @param  list<array{min: float, max: float}>  $rolls
     * @param  list<array{negated: bool, word: ?string}>  $tokens
     */
    private function __construct(
        public string $template,
        public string $key,
        public array $rolls,
        private string $pattern,
        private array $tokens,
    ) {}

    /**
     * PoB writes a roll's bounds in its own order ("-(20-10) to Strength"), so `min`/`max`
     * are sorted here - they bound the number inside the parentheses, whatever its sign.
     */
    public static function parse(string $template): self
    {
        $rolls = [];
        $tokens = [];
        $pattern = '';
        $offset = 0;

        preg_match_all(self::TOKEN, $template, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        foreach ($matches as $match) {
            [$text, $start] = $match[0];
            $sign = $match[1][0];
            $bounds = [(float) $match[2][0], (float) $match[3][0]];
            $word = $match[4][0] ?? null;

            // The numbers the roll can show: mirrored for a range behind a minus sign.
            $lowest = $sign === '-' ? 0.0 - max($bounds) : min($bounds);
            $highest = $sign === '-' ? 0.0 - min($bounds) : max($bounds);

            $pattern .= preg_quote(substr($template, $offset, $start - $offset), '/')
                .'('.self::shownNumber($sign === '+', $lowest, $highest).')';

            if ($word !== null) {
                // Only a roll that can go negative is ever worded as its antonym.
                $pattern .= '% ('.$word.($lowest < 0 ? '|'.self::ANTONYMS[$word] : '').')';
            }

            $offset = $start + strlen($text);
            $rolls[] = ['min' => min($bounds), 'max' => max($bounds)];
            $tokens[] = ['negated' => $sign === '-', 'word' => $word];
        }

        // PoB's own unique data templates a countable noun in the singular ("Has (1-3)
        // Charm Slot") but the game's rendered export pluralises it for rolls above 1
        // ("Has 3 Charm Slots") - tolerate a trailing "s" either way rather than missing
        // the match entirely.
        $tail = preg_quote(substr($template, $offset), '/');
        $tail = str_ends_with($tail, 's') ? $tail.'?' : $tail.'s?';

        $key = preg_replace(self::RANGE, '#', $template) ?? $template;

        return new self($template, $key, $rolls, '/^'.$pattern.$tail.'$/', $tokens);
    }

    /**
     * The pattern of a roll as PoB shows it, given the numbers it can take: a "+" only
     * ahead of a positive roll of a "+" range, a "-" only where the roll can go negative.
     */
    private static function shownNumber(bool $plus, float $lowest, float $highest): string
    {
        $positive = ($plus ? '\+' : '').self::UNSIGNED;

        return match (true) {
            $lowest > 0 => $positive,
            $highest < 0 => '-'.self::UNSIGNED,
            $lowest === 0.0 => $positive.'|'.self::UNSIGNED,
            $highest === 0.0 => '-?'.self::UNSIGNED,
            default => $positive.'|-?'.self::UNSIGNED,
        };
    }

    /**
     * The rolled numbers of a matching concrete line, in order, each as the number inside
     * its template's parentheses, or null when the line isn't this template's.
     *
     * Reverses PoB's own rendering (`itemLib.applyRange` in src/Modules/ItemTools.lua): a
     * "-" ahead of the range negates the roll, a "+" is dropped for a roll of zero or
     * less, and a negative percentage swaps "reduced"/"increased" ("more"/"less") for its
     * antonym - "(-10-10)% reduced" rolled at -6 is exported as "6% increased".
     *
     * @return list<float>|null
     */
    public function matchConcrete(string $line): ?array
    {
        if ($this->rolls === []) {
            return $line === $this->template ? [] : null;
        }

        if (preg_match($this->pattern, $line, $captures) !== 1) {
            return null;
        }

        $values = [];
        $cursor = 1;

        foreach ($this->tokens as $token) {
            $shown = (float) $captures[$cursor++];

            if ($token['word'] !== null) {
                $flipped = $captures[$cursor++] !== $token['word'];

                // PoB never shows a negative percentage ahead of any other such word: it
                // drops the minus and swaps the word instead.
                if ($shown < 0 && ! in_array($token['word'], self::SIGNED, true)) {
                    return null;
                }

                $shown = $flipped ? 0.0 - $shown : $shown;
            }

            $values[] = $token['negated'] ? 0.0 - $shown : $shown;
        }

        return $values;
    }

    /**
     * Whether the values of a line (see {@see matchConcrete}) are within the ranges.
     *
     * @param  list<float>  $values
     */
    public function isWithin(array $values): bool
    {
        return array_all($values, fn (float $value, int $index): bool => $value >= $this->rolls[$index]['min'] && $value <= $this->rolls[$index]['max']);
    }
}
