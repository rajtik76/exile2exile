<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Economy\Poe2ScoutClient;
use App\Economy\Poe2ScoutUnavailable;
use App\Models\EconomyPrice;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Log;

/**
 * Refresh the local poe2scout price snapshot ({@see EconomyPrice}) on the API's 6-hour
 * cadence (schedule in routes/console.php). The loot-filter generator reads this
 * snapshot, never poe2scout live, so a slow or down API degrades to slightly-stale
 * prices, not a broken filter: a category, league or run poe2scout does not answer keeps
 * the prices it has and is logged, not reported. Once a league syncs, prices of every
 * league poe2scout no longer flags current are dropped, so a finished league never
 * outlives its successor, and the heartbeat monitor is pinged.
 */
#[Signature('poe2:sync-economy {--league=* : Canonical league name(s) to sync; defaults to config or the current league}')]
#[Description('Refresh the cached poe2scout economy prices (currency + uniques) for the current league')]
class SyncEconomyPrices extends Command
{
    /** Rows buffered before an upsert flush, keeping each write bounded. */
    private const int BATCH_SIZE = 500;

    public function handle(Poe2ScoutClient $client, Http $http): int
    {
        try {
            $leagues = $this->resolveLeagues($client);
        } catch (Poe2ScoutUnavailable $e) {
            $this->skip('Kept every price, no league to sync', $e);

            return self::SUCCESS;
        }

        if ($leagues === []) {
            $this->error('No league to sync (none passed, none configured, and the API lists no current league).');

            return self::FAILURE;
        }

        $failed = 0;
        $synced = 0;

        foreach ($leagues as $league) {
            try {
                if ($this->syncLeague($client, $league) > 0) {
                    $synced++;
                }
            } catch (Poe2ScoutUnavailable $e) {
                $this->skip("Kept the prices of \"{$league}\"", $e);
            } catch (\Throwable $e) {
                // Isolate a per-league failure so the remaining leagues still sync - the
                // cached snapshot is meant to degrade to stale prices, not break the run.
                $failed++;
                $this->error("  Failed to sync \"{$league}\": {$e->getMessage()}");
                report($e);
            }
        }

        if ($synced > 0) {
            $this->pruneFinishedLeagues($client, $leagues);
            $this->pingHeartbeat($http);
        }

        // Only a run that synced nothing because of our own errors fails; an outage alone
        // shows as the heartbeat monitor going quiet instead.
        return $failed > 0 && $synced === 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Ping the push monitor that the prices are fresh. A monitor that does not answer
     * is logged: it does not undo the sync.
     */
    private function pingHeartbeat(Http $http): void
    {
        $url = config('poe.economy.heartbeat_url');

        if (! is_string($url) || $url === '') {
            return;
        }

        try {
            $http->timeout(10)->get($url);
        } catch (\Throwable $e) {
            Log::warning('Economy sync heartbeat ping failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Log what an outage of poe2scout left as it was.
     */
    private function skip(string $message, Poe2ScoutUnavailable $e): void
    {
        $this->warn("  {$message}: {$e->getMessage()}");
        Log::warning("Economy sync: {$message}", ['error' => $e->getMessage()]);
    }

    /**
     * The leagues to sync: an explicit `--league`, else the configured list, else the
     * current softcore league resolved from the API.
     *
     * @return list<string>
     */
    private function resolveLeagues(Poe2ScoutClient $client): array
    {
        /** @var list<string> $option */
        $option = $this->option('league');

        if ($option !== []) {
            return $option;
        }

        /** @var list<string> $configured */
        $configured = config()->array('poe.economy.leagues');

        if ($configured !== []) {
            return $configured;
        }

        $current = $client->currentLeague();

        return $current === null ? [] : [$current];
    }

    /**
     * Pull every priced item in one league - currency-family stackables and uniques,
     * across all their categories - and upsert them into the local snapshot in bounded
     * batches. Returns the number of prices cached.
     */
    private function syncLeague(Poe2ScoutClient $client, string $league): int
    {
        $this->info("Syncing economy prices for \"{$league}\"…");

        $categories = $client->categories($league);
        $buffer = [];
        $total = 0;

        foreach ($this->rows($client, $league, $categories) as $row) {
            $buffer[] = $row;

            if (count($buffer) >= self::BATCH_SIZE) {
                $this->flush($buffer);
                $total += count($buffer);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            $this->flush($buffer);
            $total += count($buffer);
        }

        $this->info("  {$total} prices cached for \"{$league}\".");

        return $total;
    }

    /**
     * Drop the prices of every league that is neither current on poe2scout, configured,
     * nor synced by this run. Without a usable league list from the API nothing is dropped.
     *
     * @param  list<string>  $synced
     */
    private function pruneFinishedLeagues(Poe2ScoutClient $client, array $synced): void
    {
        try {
            $current = array_keys($client->currentLeagues());
        } catch (Poe2ScoutUnavailable $e) {
            $this->skip('Kept the prices of finished leagues', $e);

            return;
        } catch (\Throwable $e) {
            report($e);

            return;
        }

        if ($current === []) {
            return;
        }

        /** @var list<string> $configured */
        $configured = config()->array('poe.economy.leagues');

        $deleted = EconomyPrice::query()
            ->whereNotIn('league', array_values(array_unique([...$current, ...$configured, ...$synced])))
            ->delete();

        if ($deleted > 0) {
            $this->info("Removed {$deleted} prices of finished leagues.");
        }
    }

    /**
     * Stream every priced item in a league as an {@see EconomyPrice} row: currency-family
     * stackables first, then uniques, across all their categories. Items with no usable
     * price are skipped, so is a category poe2scout does not answer: it keeps its prices.
     *
     * @param  array{unique: list<string>, currency: list<string>}  $categories
     * @return \Generator<int, array{league: string, kind: string, category: string, api_id: ?string, name: string, base_type: ?string, price: float, quantity: ?int, max_stack_size: ?int}>
     */
    private function rows(Poe2ScoutClient $client, string $league, array $categories): \Generator
    {
        foreach ($categories['currency'] as $category) {
            yield from $this->categoryRows($league, 'currency', $category, $client->currencies($league, $category));
        }

        foreach ($categories['unique'] as $category) {
            yield from $this->categoryRows($league, 'unique', $category, $client->uniques($league, $category));
        }
    }

    /**
     * @param  \Generator<int, array<string, mixed>>  $items
     * @return \Generator<int, array{league: string, kind: string, category: string, api_id: ?string, name: string, base_type: ?string, price: float, quantity: ?int, max_stack_size: ?int}>
     */
    private function categoryRows(string $league, string $kind, string $category, \Generator $items): \Generator
    {
        try {
            foreach ($items as $item) {
                $row = $this->row($league, $kind, $category, $item);

                if ($row !== null) {
                    yield $row;
                }
            }
        } catch (Poe2ScoutUnavailable $e) {
            $this->skip("Kept the \"{$category}\" prices of \"{$league}\"", $e);
        }
    }

    /**
     * Upsert one batch of rows, refreshing the mutable fields of any row already stored
     * for this (league, kind, category, name).
     *
     * @param  list<array{league: string, kind: string, category: string, api_id: ?string, name: string, base_type: ?string, price: float, quantity: ?int, max_stack_size: ?int}>  $rows
     */
    private function flush(array $rows): void
    {
        EconomyPrice::query()->upsert(
            $rows,
            ['league', 'kind', 'category', 'name'],
            ['api_id', 'base_type', 'price', 'quantity', 'max_stack_size'],
        );
    }

    /**
     * Map one raw poe2scout item to an {@see EconomyPrice} row, or null when it carries
     * no usable price. A currency keys on its own name; a unique on the base it drops on
     * (the filter can only match a unique by its base type, not its unique name).
     *
     * @param  array<string, mixed>  $item
     * @return array{league: string, kind: string, category: string, api_id: ?string, name: string, base_type: ?string, price: float, quantity: ?int, max_stack_size: ?int}|null
     */
    private function row(string $league, string $kind, string $category, array $item): ?array
    {
        $price = $item['CurrentPrice'] ?? null;
        $name = $item['Name'] ?? $item['Text'] ?? null;

        if (! is_numeric($price) || ! is_string($name) || $name === '') {
            return null;
        }

        $metadata = is_array($item['ItemMetadata'] ?? null) ? $item['ItemMetadata'] : [];
        $baseType = $item['Type'] ?? $metadata['base_type'] ?? $name;
        $apiId = $item['ApiId'] ?? $item['UniqueItemId'] ?? null;
        $quantity = $item['CurrentQuantity'] ?? null;
        $maxStack = $metadata['max_stack_size'] ?? null;

        return [
            'league' => $league,
            'kind' => $kind,
            'category' => $category,
            'api_id' => $apiId === null ? null : (string) $apiId,
            'name' => $name,
            'base_type' => is_string($baseType) && $baseType !== '' ? $baseType : $name,
            'price' => (float) $price,
            'quantity' => is_numeric($quantity) ? (int) $quantity : null,
            'max_stack_size' => is_numeric($maxStack) && (int) $maxStack > 1 ? (int) $maxStack : null,
        ];
    }
}
