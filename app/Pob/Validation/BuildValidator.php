<?php

declare(strict_types=1);

namespace App\Pob\Validation;

use App\Pob\Data\BuildSnapshot;
use App\Pob\Data\Loadout;
use App\Pob\Decoding\BuildDecoder;
use App\Pob\Reference\BuildReference;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * The validation layer above the source adapters: it decides whether a build can
 * be used for comparison. A build is valid when it decodes cleanly and every
 * passive node and skill/support gem it uses exists in the current league data.
 *
 * Decoding itself is part of validation - corrupt or unsupported data (a failed
 * decode) is just another way for a build to be invalid, never a 500.
 *
 * The build itself has to be valid; another loadout of its export that is not (an old
 * league's tree kept beside the current one) is left out.
 */
final readonly class BuildValidator
{
    public function __construct(
        private BuildDecoder $decoder,
        private BuildReference $reference,
    ) {}

    public function validate(string $code): BuildValidity
    {
        try {
            $snapshot = $this->decoder->import($code);
        } catch (Throwable $e) {
            // The importer refuses a bad code this way; anything else is a fault of its own.
            if ($e instanceof InvalidArgumentException) {
                Log::info('A Path of Building code was refused.', ['reason' => $e->getMessage()]);
            } else {
                report($e);
            }

            return BuildValidity::invalid([
                'This build could not be read - its data is corrupt or unsupported.',
            ]);
        }

        $snapshot = $snapshot->withQuestRewards($this->reference->questRewardNodeIds());

        $errors = $this->errors($snapshot);

        return $errors === []
            ? BuildValidity::valid($this->withValidLoadouts($snapshot))
            : BuildValidity::invalid($errors);
    }

    /**
     * The active loadout is never left out: where its own sets are not valid, the open ones
     * are, as the build itself is made of them. The ascendancy the loadouts share is settled
     * among the valid ones alone.
     */
    private function withValidLoadouts(BuildSnapshot $snapshot): BuildSnapshot
    {
        $ascendancy = $snapshot->ascendancy;
        $loadouts = [];
        $leftOut = $snapshot->leftOut;
        $spareSets = $snapshot->spareSets;

        foreach ($snapshot->loadouts as $loadout) {
            $build = $loadout->build->withQuestRewards($this->reference->questRewardNodeIds());
            $isValid = $this->errors($build) === [];

            if ($loadout->active && ! $isValid) {
                [$build, $isValid] = [$snapshot->withLoadouts([], [], []), true];
            }

            $reason = match (true) {
                ! $isValid => 'has passives or gems that are not in the current league',
                $ascendancy !== null && $build->ascendancy !== null && $build->ascendancy !== $ascendancy => 'another class or ascendancy',
                default => null,
            };

            if ($reason !== null) {
                $leftOut[] = "Loadout \"{$loadout->name}\": {$reason}";
                $spareSets = array_diff_key($spareSets, $build->sets);

                continue;
            }

            $ascendancy ??= $build->ascendancy;
            $loadouts[] = new Loadout($loadout->name, $loadout->active, $build);
        }

        return $snapshot->withLoadouts($loadouts, $leftOut, $spareSets);
    }

    /**
     * @return list<string>
     */
    private function errors(BuildSnapshot $snapshot): array
    {
        return [
            ...$this->passiveNodeErrors($snapshot),
            ...$this->gemErrors($snapshot),
        ];
    }

    /**
     * @return list<string>
     */
    private function passiveNodeErrors(BuildSnapshot $snapshot): array
    {
        $known = $this->reference->passiveNodeIds();

        $missing = array_values(array_filter(
            $snapshot->passiveNodes,
            static fn (int $id): bool => ! isset($known[$id]),
        ));

        if ($missing === []) {
            return [];
        }

        return [sprintf(
            'This build allocates %d passive node(s) that do not exist in the current passive tree.',
            count($missing),
        )];
    }

    /**
     * Only gems that carry a stable gem id are checked; entries without one
     * (granted skills, certain marks) cannot be matched and are not evidence of
     * incompatibility.
     *
     * @return list<string>
     */
    private function gemErrors(BuildSnapshot $snapshot): array
    {
        $known = $this->reference->gemIds();
        $unknown = [];

        foreach ($snapshot->skillGroups as $group) {
            foreach ($group->gems as $gem) {
                if ($gem->gemId !== null && ! isset($known[$gem->gemId])) {
                    $unknown[$gem->gemId] = $gem->name !== '' ? $gem->name : $gem->gemId;
                }
            }
        }

        if ($unknown === []) {
            return [];
        }

        return ['This build uses gems not in the current league: '.implode(', ', array_values($unknown)).'.'];
    }
}
