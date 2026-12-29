<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Pob\Reference\BuildReference;
use App\Rules\LiveGameEra;
use App\Tree\TreeAllocation;
use App\Tree\TreeJewelRules;
use App\Tree\TreeJewels;
use App\Tree\TreeSnapshot;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the passive-tree allocation a guest wants to share. Field shape lives
 * in {@see rules()}; the integrity check - every allocated node must exist in the
 * current tree - runs in {@see after()} so a forged or stale payload can't carve a
 * link to nodes that aren't real. The exposed {@see build()} is the sanitised
 * allocation the controller persists verbatim.
 *
 * No auth: sharing is a guest action, like the rest of the build tooling.
 */
class ShareTreeRequest extends FormRequest
{
    /**
     * Upper bound on allocated nodes, shared with the stored shape so a request
     * can never carry more than the allocation itself would keep.
     */
    private const int MAX_NODES = TreeAllocation::MAX_NODES;

    public function authorize(): bool
    {
        return true;
    }

    /** Fit the jewels' values into their mods' live ranges, see {@see TreeJewelRules::fitted}. */
    protected function prepareForValidation(): void
    {
        $jewels = $this->input('jewels');

        if (is_array($jewels)) {
            $this->merge(['jewels' => app(TreeJewelRules::class)->fitted($jewels)]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'className' => ['required', 'string', 'max:50'],
            'ascendId' => ['nullable', 'string', 'max:50'],
            // Empty only for a tree with nothing but quest rewards.
            'allocated' => ['present', 'required_without:questRewards', 'array', 'max:'.self::MAX_NODES],
            'allocated.*' => ['integer'],
            'treeVersion' => ['nullable', 'string', 'max:20'],
            // The patch the editor loaded its data with, checked against the live era
            // and never stored. Optional only so a tab opened before the field existed
            // can still save; when sent it must belong to the live era.
            'gamePatch' => ['nullable', 'string', 'max:32', new LiveGameEra],
            // Node id -> chosen attribute, for generic +attribute nodes.
            'attributeChoices' => ['nullable', 'array', 'max:'.self::MAX_NODES],
            'attributeChoices.*' => ['in:str,dex,int'],
            // Node id -> weapon set for set-specific allocations.
            'weaponSets' => ['nullable', 'array', 'max:'.self::MAX_NODES],
            'weaponSets.*' => ['integer', 'in:'.implode(',', TreeAllocation::WEAPON_SETS)],
            // Variant node id -> picked effect skill id.
            'variantChoices' => ['nullable', 'array', 'max:'.self::MAX_NODES],
            'variantChoices.*' => ['integer', 'min:1'],
            // The passives quests granted, each the option picked where it offers some.
            'questRewards' => ['nullable', 'array', 'max:'.TreeSnapshot::MAX_QUEST_REWARDS],
            'questRewards.*' => ['integer'],
            // Socketed tree jewels, keyed by socket node id.
            ...TreeJewelRules::shape('jewels'),
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(BuildReference $reference): array
    {
        return [
            function (Validator $validation) use ($reference): void {
                if ($validation->errors()->isNotEmpty()) {
                    return;
                }

                $nodes = $reference->passiveNodeIds();

                foreach ($this->integerArray('allocated') as $nodeId) {
                    if (! isset($nodes[$nodeId])) {
                        $validation->errors()->add('allocated', 'The build allocates a passive node that does not exist in the current tree.');

                        return;
                    }
                }

                if (array_diff_key(array_flip($this->integerArray('questRewards')), $reference->questRewardNodeIds()) !== []) {
                    $validation->errors()->add('questRewards', 'The build has a quest reward that does not exist in the current tree.');

                    return;
                }

                foreach (app(TreeJewelRules::class)->errors($this->input('jewels'), $this->integerArray('allocated')) as $socket => $messages) {
                    foreach ($messages as $message) {
                        $validation->errors()->add("jewels.{$socket}", $message);
                    }
                }
            },
        ];
    }

    /**
     * The sanitised snapshot to persist: only the keys the viewer renders, with
     * the node ids cast to a clean integer list.
     */
    public function build(): TreeSnapshot
    {
        return new TreeSnapshot(
            className: (string) $this->input('className'),
            ascendId: $this->stringOrNull('ascendId'),
            allocation: new TreeAllocation(
                allocated: $this->integerArray('allocated'),
                attributeChoices: $this->attributeChoices(),
                weaponSets: $this->allocatedOnly('weaponSets'),
                jewels: TreeJewels::canonical($this->input('jewels')),
                treeVersion: $this->stringOrNull('treeVersion'),
                variantChoices: $this->allocatedOnly('variantChoices'),
            ),
            questRewards: TreeSnapshot::canonicalQuestRewards($this->input('questRewards')),
        );
    }

    /**
     * A node id -> integer map (weapon sets, variant picks) with the keys normalised
     * to integers. Only allocated nodes are kept, so a stray entry for an
     * unallocated node is dropped rather than stored.
     *
     * @return array<int, int>
     */
    private function allocatedOnly(string $key): array
    {
        $values = $this->input($key);

        if (! is_array($values)) {
            return [];
        }

        $allocated = array_flip($this->integerArray('allocated'));
        $normalised = [];

        foreach ($values as $nodeId => $value) {
            if (isset($allocated[(int) $nodeId])) {
                $normalised[(int) $nodeId] = (int) $value;
            }
        }

        return $normalised;
    }

    /**
     * @return list<int>
     */
    private function integerArray(string $key): array
    {
        $value = $this->input($key);

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_map(intval(...), $value));
    }

    /**
     * Node id -> attribute choice, with the keys normalised to integers.
     *
     * @return array<int, string>
     */
    private function attributeChoices(): array
    {
        $choices = $this->input('attributeChoices');

        if (! is_array($choices)) {
            return [];
        }

        $normalised = [];

        foreach ($choices as $nodeId => $attribute) {
            $normalised[(int) $nodeId] = (string) $attribute;
        }

        return $normalised;
    }

    private function stringOrNull(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
