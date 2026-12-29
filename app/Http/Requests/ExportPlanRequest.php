<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Planner\PobExport\PobExporter;

/**
 * Validates a plan as it stands in the editor for an export to Path of Building. It need not
 * be ready to save: a title and a description are optional.
 */
class ExportPlanRequest extends PlanRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'title' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:20000'],
            // The phase on screen, see {@see PobExporter::plan}.
            'phase' => ['nullable', 'string', 'max:60'],
        ];
    }
}
