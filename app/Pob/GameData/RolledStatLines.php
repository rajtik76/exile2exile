<?php

declare(strict_types=1);

namespace App\Pob\GameData;

use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * Words mods at their rolls as the game does, by poe2-toolkit's own renderer: the
 * rules live there alone, so this asks its Node script and keeps the answer.
 */
final readonly class RolledStatLines
{
    private const string SCRIPT = 'tools/poe-data-extract/stat-lines/render.mjs';

    private const string DESCRIPTIONS = 'public/tree/current/stat-descriptions.json';

    private const string TOOLTIPS = 'public/tree/current/tooltips.json';

    private const int TIMEOUT_SECONDS = 10;

    /** The key is the plan's own rolls, so every edit leaves an entry behind: a week, not forever. */
    private const int CACHE_SECONDS = 7 * 86_400;

    public function __construct(private GameDataStore $store) {}

    /**
     * Each mod's lines under its key, a roll of one value as that value and any other as its
     * range, and one for the passives in a jewel's radius (`radiusPassives`) saying so. A mod
     * the data cannot word is left out, and so are all of them when the renderer fails: the
     * caller shows the mods' own lines then.
     *
     * @param  array<string, array{stats: list<string>, rolls: list<array{int|float, int|float}>, radiusPassives?: string}>  $mods
     * @return array<string, list<string>>
     */
    public function render(array $mods): array
    {
        if ($mods === [] || ! $this->store->has(self::DESCRIPTIONS)) {
            return [];
        }

        $input = (string) json_encode(array_values($mods));

        try {
            $lines = $this->store->remembered('stat_lines.'.hash('sha256', $input), fn (): array => $this->run($input, count($mods)), self::CACHE_SECONDS);
        } catch (Throwable $e) {
            report(new RuntimeException('Rolled mod values could not be worded.', previous: $e));

            return [];
        }

        return array_filter(array_combine(array_keys($mods), $lines), is_array(...));
    }

    /**
     * What {@see render} takes of a mod at the given rolls.
     *
     * @param  array<string, mixed>  $mod  mod-extractor's record
     * @param  list<array{int|float, int|float}>  $rolls
     * @return array{stats: list<string>, rolls: list<array{int|float, int|float}>, radiusPassives?: string}
     */
    public static function request(array $mod, array $rolls): array
    {
        return [
            'stats' => array_column($mod['rolls'], 'stat'),
            'rolls' => $rolls,
            ...(isset($mod['radiusPassives']) ? ['radiusPassives' => $mod['radiusPassives']] : []),
        ];
    }

    /**
     * @return list<list<string>|null>
     */
    private function run(string $input, int $count): array
    {
        $output = Process::path(base_path())
            ->timeout(self::TIMEOUT_SECONDS)
            ->input($input)
            ->run(['node', self::SCRIPT, $this->store->path(self::DESCRIPTIONS), $this->store->path(self::TOOLTIPS)])
            ->throw()
            ->output();

        $lines = json_decode($output, true);

        if (! is_array($lines) || count($lines) !== $count) {
            throw new RuntimeException('The stat line renderer gave a malformed answer.');
        }

        return array_values($lines);
    }
}
