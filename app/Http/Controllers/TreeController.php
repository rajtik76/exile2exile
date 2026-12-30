<?php

namespace App\Http\Controllers;

use App\Models\SharedTree;
use App\Pob\IconResolver;
use App\Pob\ModCatalogue;
use App\Pob\Source\BuildSourceRegistry;
use App\Pob\Validation\BuildValidator;
use App\Services\TreeSnapshots;
use App\Support\GameEra;
use App\Support\Planner\PlanReferences;
use App\Support\Planner\PobPlanMapper;
use App\Tree\AttributePicks;
use App\Tree\TreeAllocation;
use App\Tree\TreeJewelRules;
use App\Tree\TreeJewels;
use App\Tree\TreeSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class TreeController extends Controller
{
    /**
     * The passive-tree planner. With `?from={slug}` it opens seeded with a shared
     * build's allocation, handed in as `initialBuild` so the editable planner can
     * adopt it as a snapshot - the tree only, no gems or items, since a shared
     * build carries no gear. An unknown slug is ignored and the planner opens empty.
     * A tree from an older game era comes with `conversion`, the snapshot its nodes
     * belong to, and the browser maps it onto the live tree before it can be saved
     * as a new tree. Without a snapshot it cannot be mapped and opens nothing.
     */
    public function index(Request $request, TreeSnapshots $trees, GameEra $eras, TreeJewelRules $jewelRules): Response
    {
        $from = $request->query('from');

        $seed = is_string($from) ? SharedTree::where('slug', $from)->first() : null;
        $conversion = null;

        if ($seed !== null && ! $seed->isFromCurrentEra()) {
            $era = $seed->gameEra();
            $treePatch = $era === null ? null : $trees->forPatch($seed->game_patch);

            $conversion = $treePatch === null ? null : [
                'slug' => $seed->slug,
                'gameEra' => $era,
                'eraName' => $eras->nameOf($era),
                'treePatch' => $treePatch,
                'treeVersion' => $trees->version($treePatch),
            ];
        }

        $initialBuild = $seed !== null && ($seed->isFromCurrentEra() || $conversion !== null) ? $seed->build : null;

        // A jewel the live data no longer allows stays as text, or the copy could not be saved.
        if ($initialBuild !== null && $conversion !== null) {
            $allocation = $initialBuild->allocation;
            $initialBuild = TreeSnapshot::fromArray([...$initialBuild->toArray(), 'jewels' => $jewelRules->savable($allocation->jewels, $allocation->allocated)]);
        }

        return Inertia::render('tree', [
            'mode' => 'create',
            'slug' => null,
            'editToken' => null,
            'initialBuild' => $initialBuild,
            'conversion' => $conversion,
        ]);
    }

    /**
     * Decode a PoB export code (or pobb.in link) into the minimal allocation the
     * passive-tree renderer needs: the class, ascendancy, the set of allocated
     * node ids and the passives quests granted. Gems and items are irrelevant here and dropped.
     *
     * The input is resolved (raw code / pobb.in) and validated (the build must
     * decode and its passive nodes must exist in the current tree) before any
     * allocation is returned.
     *
     * @throws ValidationException when the code cannot be resolved or is invalid
     */
    public function allocation(Request $request, BuildSourceRegistry $sources, BuildValidator $validator, PobPlanMapper $mapper, AttributePicks $attributePicks): JsonResponse
    {
        $input = trim((string) $request->input('code', ''));

        if ($input === '') {
            throw ValidationException::withMessages(['code' => 'Paste a Path of Building 2 export code or pobb.in link.']);
        }

        try {
            $code = $sources->resolveCode($input);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'code' => str_contains($e->getMessage(), 'pobb.in')
                    ? $e->getMessage()
                    : 'This is not a valid Path of Building 2 export code or pobb.in link.',
            ]);
        }

        $validity = $validator->validate($code);
        $build = $validity->snapshot;

        if (! $validity->valid || $build === null) {
            throw ValidationException::withMessages(['code' => implode(' ', $validity->errors)]);
        }

        // The build is identified by class *name*: PoB's numeric classId is
        // not stable across versions (an older Mercenary exports as classId
        // 3, which is Duelist in the live tree). The frontend resolves the
        // name to the live GGG class id against the loaded tree. The snapshot's
        // JSON form encodes the node-id-keyed maps as `{}` even when empty, the
        // form the renderer looks up by node id.
        return response()->json(new TreeSnapshot(
            className: $build->class,
            ascendId: $build->ascendancy,
            allocation: new TreeAllocation(
                allocated: $build->passiveNodes,
                attributeChoices: $this->attributeChoices($build->attributeNodes),
                weaponSets: $build->weaponSets,
                jewels: $mapper->treeJewels($build),
                treeVersion: $build->treeVersion,
                variantChoices: $build->variantChoices + $attributePicks->ofNames($build->otherAttributeNodes)['picks'],
            ),
            questRewards: $build->questRewards,
        ));
    }

    /**
     * The item a jewel known by its text alone describes (one stored before the jewel
     * editor, or in a draft from then), with what it names, for the editor to open on it.
     * No item for a jewel the game data does not know.
     */
    public function jewelItem(Request $request, PobPlanMapper $mapper, IconResolver $icons, ModCatalogue $catalogue): JsonResponse
    {
        $validated = $request->validate(['jewel' => ['required', 'array']]);
        $item = $mapper->treeJewelItem(TreeJewels::canonical([$validated['jewel']])[0] ?? []);
        $named = ['sections' => [['items' => ['slots' => $item === null ? [] : [$item]]]]];

        return response()->json([
            'item' => $item,
            'references' => (object) PlanReferences::resolveMap($named, $icons),
            'mods' => (object) PlanReferences::resolveModMap($named, $catalogue),
        ]);
    }

    /**
     * Flatten the snapshot's per-attribute node lists into a node-id -> choice
     * map the renderer can look up directly.
     *
     * @param  array{str: list<int>, dex: list<int>, int: list<int>}  $attributeNodes
     * @return array<int, string>
     */
    private function attributeChoices(array $attributeNodes): array
    {
        $choices = [];

        foreach ($attributeNodes as $attribute => $nodeIds) {
            foreach ($nodeIds as $nodeId) {
                $choices[$nodeId] = $attribute;
            }
        }

        return $choices;
    }
}
