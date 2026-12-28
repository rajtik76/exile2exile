<?php

namespace App\Http\Requests;

use App\Support\PageDrawFailed;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An error of drawing a page, as the browser reports it (errorReport.ts mirrors the limits).
 */
class StoreClientErrorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'part' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:1000'],
            'stack' => ['nullable', 'string', 'max:8000'],
            'componentStack' => ['nullable', 'string', 'max:8000'],
            'component' => ['nullable', 'string', 'max:100'],
            // Without a query: it can carry what the visitor typed.
            'path' => ['required', 'string', 'max:255', 'regex:/\A\/[^?#\s]*\z/'],
            'patch' => ['nullable', 'string', 'max:40', 'regex:/\A[0-9.]+\z/'],
        ];
    }

    public function failure(): PageDrawFailed
    {
        return new PageDrawFailed(
            part: $this->string('part')->toString(),
            error: $this->string('message')->toString(),
            path: $this->string('path')->toString(),
            component: $this->text('component'),
            patch: $this->text('patch'),
            stack: $this->text('stack'),
            componentStack: $this->text('componentStack'),
        );
    }

    private function text(string $field): ?string
    {
        return $this->filled($field) ? $this->string($field)->toString() : null;
    }
}
