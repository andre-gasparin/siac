<?php

namespace App\Features\Calculations\Http\Requests;

use App\Features\Calculations\Services\ParameterCalculationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CalculationPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_admin;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(ParameterCalculationService::TYPES))],
            'primary' => ['required', 'numeric', 'between:-1.0e100,1.0e100'],
            'secondary' => ['required', 'numeric', 'between:-1.0e100,1.0e100'],
            'primary_multiplier' => ['nullable', 'numeric', 'between:-1.0e100,1.0e100'],
            'secondary_multiplier' => ['nullable', 'numeric', 'between:-1.0e100,1.0e100'],
            'result_multiplier' => ['nullable', 'numeric', 'between:-1.0e100,1.0e100'],
        ];
    }
}
