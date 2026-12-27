<?php

declare(strict_types=1);

namespace App\Pob\GameData;

/**
 * Notable/keystone passives and their sprite-atlas icons, built from the GGPK-derived
 * passive tree the renderer draws from.
 *
 * @phpstan-type NotableEntry array{skill: ?int, passive: ?int, stats: list<string>, nameMarkup: ?string, statsMarkup: ?list<string>, flavourText: ?string, recipe: list<string>, ascendancy: bool, ascendancyId: ?string, keystone: bool, icon: ?string}
 */
final class NotableCatalog
{
    /**
     * @var array<string, NotableEntry>|null Notable/keystone display name => its entry.
     */
    private ?array $notableIndex = null;

    /**
     * @var array{frames: array<string, array{x: int, y: int, w: int, h: int}>, sheetW: int, sheetH: int}|null
     *                                                                                                         The skill-icon sprite atlas frame map + sheet pixel size.
     */
    private ?array $skillSprites = null;

    public function __construct(private readonly GameDataStore $store) {}

    /**
     * Notable passives keyed by display name, built from the GGPK-derived passive
     * tree ({@see public/tree/current/data.json}) the renderer draws from. Only the
     * notable nodes are kept, mapped to their granted stat lines; ascendancy notables
     * are flagged so the reference can label them apart from base-tree notables. The
     * ones a class or an ascendancy shows in place of another ("Raw Destruction" for
     * the Witch's "Raw Power") are in it too, at the place of the node they replace.
     *
     * @return array<string, NotableEntry>
     */
    public function all(): array
    {
        return $this->notableIndex ??= $this->store->remembered('notables', function (): array {
            $index = [];
            $data = $this->store->loadJson('public/tree/current/data.json');
            $nodes = $data['nodes'] ?? [];

            foreach ($nodes as $node) {
                if (is_array($node) && self::isLandmark($node) && ($node['name'] ?? '') !== '') {
                    $index[(string) $node['name']] = self::entry($node, $node);
                }
            }

            // A replacement never takes the name of a notable that has its own node.
            foreach (self::replacements($data['classes'] ?? []) as [$baseId, $targetId, $ascendancyId]) {
                $base = $nodes[$baseId] ?? null;
                $target = $nodes[$targetId] ?? null;

                if (! is_array($base) || ! is_array($target) || ! self::isLandmark($base) || ($target['name'] ?? '') === '') {
                    continue;
                }

                $index[(string) $target['name']] ??= self::entry(
                    $target,
                    $ascendancyId === null ? $base : ['ascendancyId' => $ascendancyId] + $base,
                );
            }

            return $index;
        });
    }

    /**
     * Notables and keystones are both cite-worthy "big" nodes; plain passives are not.
     *
     * @param  array<string, mixed>  $node
     */
    private static function isLandmark(array $node): bool
    {
        return ! empty($node['isNotable']) || ! empty($node['isKeystone']);
    }

    /**
     * Every node a class or an ascendancy shows in place of another.
     *
     * @param  array<int, array<string, mixed>>  $classes
     * @return iterable<array{int, int, ?string}> The replaced node, its replacement and the ascendancy that does it.
     */
    private static function replacements(array $classes): iterable
    {
        foreach ($classes as $class) {
            foreach ($class['overridePairs'] ?? [] as $base => $target) {
                yield [(int) $base, (int) $target, null];
            }

            foreach ($class['ascendancies'] ?? [] as $ascendancy) {
                foreach ($ascendancy['overridePairs'] ?? [] as $base => $target) {
                    yield [(int) $base, (int) $target, (string) $ascendancy['id']];
                }
            }
        }
    }

    /**
     * The entry of a notable whose text and art come from `$shown`, its kind and its
     * place on the tree from `$placed` (the same node, unless `$shown` replaces it).
     *
     * @param  array<string, mixed>  $shown
     * @param  array<string, mixed>  $placed
     * @return NotableEntry
     */
    private static function entry(array $shown, array $placed): array
    {
        $icon = ($shown['icon'] ?? '') ?: ($placed['icon'] ?? null);

        return [
            'skill' => isset($placed['skill']) ? (int) $placed['skill'] : null,
            // Its own id, by which a mod names it: a replacement's is not that of its place.
            'passive' => isset($shown['skill']) ? (int) $shown['skill'] : null,
            'stats' => self::strings($shown['stats'] ?? null) ?? [],
            // The game's keyword links, kept apart from the plain text the
            // server matches on, for the tooltip the planner draws.
            'nameMarkup' => is_string($shown['nameMarkup'] ?? null) ? $shown['nameMarkup'] : null,
            'statsMarkup' => self::strings($shown['statsMarkup'] ?? null),
            'flavourText' => is_string($shown['flavourText'] ?? null) && $shown['flavourText'] !== '' ? $shown['flavourText'] : null,
            'recipe' => self::strings($shown['recipe'] ?? null) ?? [],
            'ascendancy' => isset($placed['ascendancyId']),
            'ascendancyId' => is_string($placed['ascendancyId'] ?? null) ? $placed['ascendancyId'] : null,
            'keystone' => ! empty($placed['isKeystone']),
            'icon' => is_string($icon) && $icon !== '' ? $icon : null,
        ];
    }

    /**
     * @return list<string>|null
     */
    private static function strings(mixed $value): ?array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : null;
    }

    /**
     * The sprite-atlas rect for a notable's icon: its frame within the shared skill
     * atlas plus the sheet size, so a chip can crop it with CSS. Null when the icon is
     * unknown or absent from the atlas.
     *
     * @return array{url: string, x: int, y: int, w: int, h: int, sheetW: int, sheetH: int}|null
     */
    public function sprite(?string $icon, bool $keystone = false): ?array
    {
        if ($icon === null) {
            return null;
        }

        $atlas = $this->skillSprites();
        // Notables render from the "notableActive" atlas state, keystones from
        // "keystoneActive"; fall back to the other state if the expected one lacks the
        // icon, both keyed by the node's Art path.
        $frame = $keystone
            ? ($atlas['frames']['keystoneActive:'.$icon] ?? $atlas['frames']['notableActive:'.$icon] ?? null)
            : ($atlas['frames']['notableActive:'.$icon] ?? $atlas['frames']['keystoneActive:'.$icon] ?? null);

        if ($frame === null || $atlas['sheetW'] === 0) {
            return null;
        }

        return [
            'url' => '/tree/current/assets/skills.webp',
            'x' => $frame['x'],
            'y' => $frame['y'],
            'w' => $frame['w'],
            'h' => $frame['h'],
            'sheetW' => $atlas['sheetW'],
            'sheetH' => $atlas['sheetH'],
        ];
    }

    /**
     * The passive-tree skill-icon sprite atlas: each frame's pixel rect keyed by its
     * `<state>:<Art path>` id, plus the sheet's own pixel size (parsed from the WebP
     * header). Notable art has no single-file PNG - it is cropped from this atlas the
     * renderer already ships, so a notable reference can point a chip at its rect.
     *
     * @return array{frames: array<string, array{x: int, y: int, w: int, h: int}>, sheetW: int, sheetH: int}
     */
    private function skillSprites(): array
    {
        return $this->skillSprites ??= $this->store->remembered('skillSprites', function (): array {
            $frames = [];
            $sprites = $this->store->loadJson('public/tree/current/assets/skills.json');

            foreach ($sprites['frames'] ?? [] as $key => $entry) {
                $frame = is_array($entry) ? ($entry['frame'] ?? null) : null;

                if (is_string($key) && is_array($frame)) {
                    $frames[$key] = [
                        'x' => (int) ($frame['x'] ?? 0),
                        'y' => (int) ($frame['y'] ?? 0),
                        'w' => (int) ($frame['w'] ?? 0),
                        'h' => (int) ($frame['h'] ?? 0),
                    ];
                }
            }

            // The sheet's pixel size is carried in the frame map by publish.mjs, so no
            // binary atlas is read server-side (the JSON-only extraction ships no webp).
            $sheet = is_array($sprites['sheet'] ?? null) ? $sprites['sheet'] : [];

            return [
                'frames' => $frames,
                'sheetW' => (int) ($sheet['w'] ?? 0),
                'sheetH' => (int) ($sheet['h'] ?? 0),
            ];
        });
    }
}
