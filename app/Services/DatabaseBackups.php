<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeInterface;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;

/**
 * The copies of the database a deploy makes right before it migrates, for a migration that
 * finishes and damages the data. They are named <time>-<commit>-<container>.dump and lie
 * next to the game-data releases, on the volume that outlives a deploy and that no URL reaches.
 */
class DatabaseBackups
{
    private const string EXTENSION = '.dump';

    private const string BEFORE_RESTORE = '-before-restore';

    private const string TIME_FORMAT = 'Ymd-His';

    /** How long a file a killed backup or restore left behind may stay. */
    private const int STALE_HOURS = 24;

    public function __construct(
        private readonly PostgresDatabase $database,
        private readonly Migrator $migrator,
        private readonly MaintenanceMode $maintenance,
    ) {}

    public function root(): string
    {
        return rtrim(config()->string('poe.data.releases_root'), '/').'/database';
    }

    /**
     * @return list<string> newest first
     */
    public function names(): array
    {
        if (is_dir($this->root()) && ! is_readable($this->root())) {
            throw new RuntimeException("The database backups in {$this->root()} cannot be read.");
        }

        $names = array_values(array_filter(
            array_map(
                fn (string $file): string => basename($file, self::EXTENSION),
                glob($this->root().'/*'.self::EXTENSION) ?: [],
            ),
            fn (string $name): bool => preg_match('/^\d{8}-\d{6}-/', $name) === 1,
        ));
        rsort($names);

        return $names;
    }

    /**
     * @return string the name of the new backup
     */
    public function create(): string
    {
        return $this->write($this->origin());
    }

    /**
     * Back up only when `migrate` is about to change the database.
     *
     * @return string|null the name of the backup to go back to, null when no migration waits
     */
    public function createBeforeMigrations(): ?string
    {
        return $this->migrationsWait() ? $this->backupOfThisContainer() ?? $this->create() : null;
    }

    /**
     * Bring the database back to a backup. What it holds now is backed up first, and
     * nobody can save anything in between: it would be in neither of the two.
     *
     * @return string the name of the backup of the replaced state
     */
    public function restore(string $name): string
    {
        if (! in_array($name, $this->names(), true)) {
            throw new InvalidArgumentException("There is no database backup named {$name}.");
        }

        $wasDown = $this->maintenance->active();

        if (! $wasDown) {
            $this->maintenance->activate(['status' => 503]);
        }

        try {
            $replaced = $this->write($this->origin().self::BEFORE_RESTORE);
            $this->database->restore($this->path($name));
        } finally {
            if (! $wasDown) {
                $this->maintenance->deactivate();
            }
        }

        return $replaced;
    }

    /**
     * Drop the backups over the count or the age that `poe.database_backups` allows. The
     * next run is a day away, so one that would turn too old by then goes now.
     *
     * @return list<string> the names dropped
     *
     * @throws RuntimeException when one of them cannot be deleted
     */
    public function prune(): array
    {
        $names = $this->names();
        $kept = array_slice($names, 0, max(1, config()->integer('poe.database_backups.keep')));
        $cutoff = now()->subDays(config()->integer('poe.database_backups.keep_days') - 1);

        $dropped = array_values(array_filter(
            $names,
            fn (string $name): bool => ! in_array($name, $kept, true) || $this->isOlderThan($name, $cutoff),
        ));

        $files = [...array_map($this->path(...), $dropped), ...$this->leftovers()];
        File::delete($files);
        $remaining = array_filter($files, file_exists(...));

        if ($remaining !== []) {
            throw new RuntimeException('Database backups past their limit cannot be deleted: '.implode(', ', $remaining));
        }

        return $dropped;
    }

    /**
     * @return list<string> the paths of unfinished files nothing works on any more
     */
    private function leftovers(): array
    {
        $cutoff = now()->subHours(self::STALE_HOURS)->getTimestamp();

        return array_values(array_filter(
            glob($this->root().'/*'.self::EXTENSION.'.*') ?: [],
            fn (string $file): bool => (filemtime($file) ?: 0) < $cutoff,
        ));
    }

    private function migrationsWait(): bool
    {
        if (! $this->migrator->repositoryExists()) {
            return false;
        }

        $files = $this->migrator->getMigrationFiles([database_path('migrations'), ...$this->migrator->paths()]);

        return array_diff(array_keys($files), $this->migrator->getRepository()->getRan()) !== [];
    }

    /**
     * A container whose migration fails is started over and over, and its first backup
     * stands: a later one may already hold what a migration did, and the attempts would
     * push the older backups out. Any newer backup means the database has moved on since.
     */
    private function backupOfThisContainer(): ?string
    {
        $newest = $this->names()[0] ?? '';

        return str_ends_with($newest, "-{$this->origin()}") ? $newest : null;
    }

    /** The dump gets its name once it is complete, so a failed one never counts as a backup. */
    private function write(string $label): string
    {
        File::ensureDirectoryExists($this->root(), 0700);

        $name = now()->utc()->format(self::TIME_FORMAT)."-{$label}";
        $unfinished = $this->path($name).'.partial';

        try {
            $this->database->dump($unfinished);
            File::move($unfinished, $this->path($name));
        } finally {
            File::delete($unfinished);
        }

        return $name;
    }

    private function isOlderThan(string $name, DateTimeInterface $cutoff): bool
    {
        $time = Date::createFromFormat(self::TIME_FORMAT, substr($name, 0, 15), 'UTC');

        return $time < $cutoff;
    }

    /** Docker names a container's host by the container's id: a restart keeps it, a deploy does not. */
    private function origin(): string
    {
        return substr(config()->string('app.commit'), 0, 12).'-'.gethostname();
    }

    private function path(string $name): string
    {
        return $this->root()."/{$name}".self::EXTENSION;
    }
}
