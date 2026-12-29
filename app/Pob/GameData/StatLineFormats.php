<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * How the game writes the numbers of a stat line: which of them are the stat's and how
 * finely each shows ("per_minute_to_per_second", ...), read off the game's own stat
 * descriptions. A line is found by its wording with every number blanked to `#`.
 *
 * @phpstan-type NumberFormat array{units: int, decimals: ?int, ifRequired: bool}
 */
final class StatLineFormats
{
    private const string DESCRIPTIONS = 'public/tree/current/stat-descriptions.json';

    public const string NUMBER = '-?\d+(?:\.\d+)?';

    /** How many of a stat's own units make one shown unit. */
    private const array UNITS = [
        'divide_by_two' => 2,
        'divide_by_three' => 3,
        'divide_by_four' => 4,
        'divide_by_five' => 5,
        'divide_by_six' => 6,
        'divide_by_ten' => 10,
        'divide_by_twelve' => 12,
        'divide_by_fifteen' => 15,
        'divide_by_twenty' => 20,
        'divide_by_twenty_then_double' => 10,
        'divide_by_one_hundred' => 100,
        'divide_by_one_hundred_and_negate' => 100,
        'divide_by_one_thousand' => 1000,
        'divide_by_ten_thousand' => 10000,
        'per_minute_to_per_second' => 60,
        'milliseconds_to_seconds' => 1000,
        'milliseconds_to_seconds_halved' => 1000,
        'deciseconds_to_seconds' => 10,
        'locations_to_metres' => 10,
    ];

    /** @var array<string, list<NumberFormat|null>>|null */
    private ?array $formats = null;

    /** @var array<string, list<list<string>>>|null */
    private ?array $stats = null;

    public function __construct(private readonly GameDataStore $store) {}

    /**
     * The format of each number of a line, null for one that is part of the wording; null
     * for a line the game does not have.
     *
     * @return list<NumberFormat|null>|null
     */
    public function of(string $line): ?array
    {
        $this->formats ??= $this->store->remembered('stat_line_formats', $this->build(...));

        return $this->formats[self::key($line)] ?? null;
    }

    /**
     * The stats a mod's text of more lines shows, in the order of its ranges, one list for
     * each description worded so.
     *
     * @return list<list<string>>
     */
    public function statsShown(string $text): array
    {
        return ($this->stats ??= $this->shownStats())[self::key((string) preg_replace('/\('.self::NUMBER.'-'.self::NUMBER.'\)/', '0', $text))] ?? [];
    }

    /**
     * The stats of every description that shows more than one, by its wording.
     *
     * @return array<string, list<list<string>>>
     */
    private function shownStats(): array
    {
        $shown = [];

        foreach ($this->store->loadJson(self::DESCRIPTIONS) as $file) {
            foreach ($file['blocks'] ?? [] as $block) {
                foreach ($block['lines'] as $line) {
                    if (preg_match('/"(.*)"/s', (string) $line, $match) !== 1 || preg_match_all('/\{(\d+)(?::[^}]*)?\}/', $match[1], $arguments) < 2) {
                        continue;
                    }

                    $text = str_replace('\n', "\n", (string) preg_replace(['/\[(?:[^\]|]*\|)?([^\]]*)\]/', '/\{\d+(?::[^}]*)?\}/'], ['$1', '0'], $match[1]));
                    $shown[self::key($text)][] = array_map(static fn (string $argument): string => (string) ($block['stats'][(int) $argument] ?? ''), $arguments[1]);
                }
            }
        }

        return $shown;
    }

    private static function key(string $line): string
    {
        return (string) preg_replace('/\+?'.self::NUMBER.'/', '#', $line);
    }

    /**
     * @return array<string, list<NumberFormat|null>>
     */
    private function build(): array
    {
        $formats = [];

        foreach ($this->store->loadJson(self::DESCRIPTIONS) as $file) {
            foreach ($file['blocks'] ?? [] as $block) {
                foreach ($block['lines'] as $line) {
                    // Of descriptions worded alike PoB keeps the last; a number only one of them
                    // rolls is still the stat's.
                    foreach ($this->describe((string) $line) as $key => $numbers) {
                        $formats[$key] = array_map(
                            static fn (?array $format, ?array $earlier): ?array => $format ?? $earlier,
                            $numbers,
                            $formats[$key] ?? array_fill(0, count($numbers), null),
                        );
                    }
                }
            }
        }

        return $formats;
    }

    /**
     * One description, e.g. `# "{0} Life Regeneration per second" per_minute_to_per_second 1`.
     *
     * @return array<string, list<NumberFormat|null>>
     */
    private function describe(string $description): array
    {
        if (preg_match('/"(.*)"\s*(.*)$/s', $description, $match) !== 1) {
            return [];
        }

        $handlers = [];
        preg_match_all('/([a-z]\w*) (\d+)/', $match[2], $tokens, PREG_SET_ORDER);

        foreach ($tokens as [, $handler, $argument]) {
            $handlers[(int) $argument - 1] ??= self::format($handler);
        }

        $text = (string) preg_replace('/\[(?:[^\]|]*\|)?([^\]]*)\]/', '$1', $match[1]);
        $described = [];
        $next = 0;

        foreach (explode('\n', $text) as $line) {
            $numbers = [];
            $key = preg_replace_callback(
                '/\+?(?:\{(\d*)(?::[^}]*)?\}|'.self::NUMBER.')/',
                static function (array $number) use (&$numbers, &$next, $handlers): string {
                    if (! isset($number[1])) {
                        $numbers[] = null;

                        return '#';
                    }

                    $argument = $number[1] === '' ? $next : (int) $number[1];
                    $next = $argument + 1;
                    $numbers[] = $handlers[$argument] ?? ['units' => 1, 'decimals' => null, 'ifRequired' => false];

                    return '#';
                },
                $line,
            );

            $described[(string) $key] = $numbers;
        }

        return $described;
    }

    /**
     * @return NumberFormat|null
     */
    private static function format(string $handler): ?array
    {
        if (preg_match('/^(.*?)(?:_(\d)dp(_if_required)?)?$/', $handler, $parts) !== 1) {
            return null;
        }

        // Two handlers fix their decimals without saying so.
        $decimals = match (true) {
            ($parts[2] ?? '') !== '' => (int) $parts[2],
            $handler === 'locations_to_metres' => 1,
            default => null,
        };

        return isset(self::UNITS[$parts[1]])
            ? ['units' => self::UNITS[$parts[1]], 'decimals' => $decimals, 'ifRequired' => isset($parts[3])]
            : null;
    }
}
