<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ExportPlanRequest;
use App\Http\Requests\ShareTreeRequest;
use App\Models\BuildPlan;
use App\Models\SharedTree;
use App\Support\Planner\PlanSchema;
use App\Support\Planner\PobExport\PobExport;
use App\Support\Planner\PobExport\PobExporter;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Exports builds and passive trees as Path of Building codes: what an editor holds, saved or
 * not, and what readers open by its slug. One of an older game era has none; it is converted
 * to the live data first.
 */
class PobExportController extends Controller
{
    public function __construct(private readonly PobExporter $exporter) {}

    public function planDraft(ExportPlanRequest $request): JsonResponse
    {
        return $this->respond(fn (): PobExport => $this->exporter->plan($request->title(), $request->planData(), $request->string('phase')->toString()));
    }

    public function plan(BuildPlan $plan, Request $request): JsonResponse
    {
        abort_unless($plan->isFromCurrentEra(), 404);

        return $this->respond(fn (): PobExport => $this->exporter->plan(
            $plan->title,
            PlanSchema::normalize($plan->data, $plan->schema_version),
            $request->string('phase')->toString(),
        ));
    }

    public function treeDraft(ShareTreeRequest $request): JsonResponse
    {
        return $this->respond(fn (): PobExport => $this->exporter->tree($request->build()));
    }

    public function tree(SharedTree $sharedTree): JsonResponse
    {
        abort_unless($sharedTree->isFromCurrentEra(), 404);

        return $this->respond(fn (): PobExport => $this->exporter->tree($sharedTree->build));
    }

    /**
     * @param  Closure(): PobExport  $export
     *
     * @throws ValidationException when there is nothing to export yet
     */
    private function respond(Closure $export): JsonResponse
    {
        try {
            $exported = $export();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['build' => $e->getMessage()]);
        }

        return response()->json(['code' => $exported->code, 'leftOut' => $exported->leftOut]);
    }
}
