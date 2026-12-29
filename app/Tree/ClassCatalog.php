<?php

declare(strict_types=1);

namespace App\Tree;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The playable classes and their ascendancies, read from the `classes.json`
 * tree-extractor writes next to the tree. The one server-side source for class
 * and ascendancy names: nothing else lists them. `id` is the class's place in the tree,
 * `integerId` GGG's own number, which older extracts lack.
 *
 * @phpstan-type CatalogAscendancy array{id: string, name: string, internalId: string, replaces?: string, portrait: string}
 * @phpstan-type CatalogClass array{id: int, integerId?: int, name: string, portrait: string, ascendancies: list<CatalogAscendancy>}
 */
final class ClassCatalog
{
    public const string PATH = 'public/tree/current/classes.json';

    /** @var list<CatalogClass>|null */
    private ?array $classes = null;

    public function __construct(
        private readonly ?Filesystem $disk = null,
        private readonly string $path = self::PATH,
    ) {}

    /**
     * @return list<CatalogClass>
     */
    public function classes(): array
    {
        return $this->classes ??= $this->read();
    }

    /**
     * A class by name, matched case-insensitively (a stored build may carry any casing).
     *
     * @return CatalogClass|null
     */
    public function find(?string $className): ?array
    {
        if ($className === null) {
            return null;
        }

        foreach ($this->classes() as $class) {
            if (strcasecmp($class['name'], $className) === 0) {
                return $class;
            }
        }

        return null;
    }

    /**
     * An ascendancy of the class by any key a build may store: its id (the display
     * name, as PoB and the class gallery write it) or GGG's internal id (`Mercenary2`).
     *
     * @return CatalogAscendancy|null
     */
    public function ascendancy(?string $className, ?string $key): ?array
    {
        if ($key === null) {
            return null;
        }

        foreach ($this->find($className)['ascendancies'] ?? [] as $ascendancy) {
            if ($ascendancy['id'] === $key || $ascendancy['internalId'] === $key) {
                return $ascendancy;
            }
        }

        return null;
    }

    /**
     * The display name of a build's stored ascendancy within its class, or null when
     * either is unset or the class has no such ascendancy - never a raw id.
     */
    public function ascendancyName(?string $className, ?string $key): ?string
    {
        return $this->ascendancy($className, $key)['name'] ?? null;
    }

    /**
     * @return list<CatalogClass>
     */
    private function read(): array
    {
        $disk = $this->disk ?? Storage::disk('game-data');
        $classes = $disk->exists($this->path) ? json_decode((string) $disk->get($this->path), true) : null;

        if (! is_array($classes) || $classes === []) {
            throw new RuntimeException("Class catalog {$this->path} is missing or empty - publish the tree extract.");
        }

        /** @var list<CatalogClass> $classes */
        return $classes;
    }
}
