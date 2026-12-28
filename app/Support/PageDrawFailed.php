<?php

namespace App\Support;

use RuntimeException;

/**
 * An error a browser hit while drawing part of a page. Thrown by nothing: it carries the
 * browser's report to the error tracker, the page and its patch as the context.
 */
final class PageDrawFailed extends RuntimeException
{
    public function __construct(
        string $part,
        string $error,
        private readonly string $path,
        private readonly ?string $component = null,
        private readonly ?string $patch = null,
        private readonly ?string $stack = null,
        private readonly ?string $componentStack = null,
    ) {
        parent::__construct("Drawing failed ({$part}): {$error}");
    }

    /** Names the error: the same for the same failure of the same page. */
    public function fingerprint(): string
    {
        return hash('xxh128', "{$this->path}|{$this->getMessage()}");
    }

    /**
     * @return array{path: string, component: ?string, patch: ?string, stack: ?string, componentStack: ?string}
     */
    public function context(): array
    {
        return [
            'path' => $this->path,
            'component' => $this->component,
            'patch' => $this->patch,
            'stack' => $this->stack,
            'componentStack' => $this->componentStack,
        ];
    }
}
