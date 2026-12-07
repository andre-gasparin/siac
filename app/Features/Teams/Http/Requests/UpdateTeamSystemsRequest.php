<?php

namespace App\Features\Teams\Http\Requests;

use App\Features\Teams\Enums\ParameterCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTeamSystemsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'systems' => ['required', 'array'],
            'systems.*.id' => ['nullable', 'integer'],
            'systems.*.name' => ['required', 'string', 'max:255'],
            'systems.*.is_active' => ['required', 'boolean'],
            'systems.*.sort_order' => ['required', 'integer'],
            'systems.*.parameters' => ['nullable', 'array'],
            'systems.*.parameters.*.id' => ['nullable', 'integer'],
            'systems.*.parameters.*.name' => ['required', 'string', 'max:255'],
            'systems.*.parameters.*.code' => ['nullable', 'string', 'max:255'],
            'systems.*.parameters.*.tag' => ['nullable', 'string', 'max:255'],
            'systems.*.parameters.*.category' => ['nullable', 'string', Rule::enum(ParameterCategory::class)],
            'systems.*.parameters.*.unit' => ['nullable', 'string', 'max:40'],
            'systems.*.parameters.*.decimals' => ['required', 'integer', 'min:0', 'max:10'],
            'systems.*.parameters.*.sort_order' => ['required', 'integer'],
            'systems.*.parameters.*.is_active' => ['required', 'boolean'],
            'systems.*.parameters.*.ewma_lambda' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:1'],
            'systems.*.parameters.*.ewma_level' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:100'],
            'systems.*.parameters.*.alert_1_min' => ['nullable', 'numeric'],
            'systems.*.parameters.*.alert_1_max' => ['nullable', 'numeric'],
            'systems.*.parameters.*.alert_2_min' => ['nullable', 'numeric'],
            'systems.*.parameters.*.alert_2_max' => ['nullable', 'numeric'],
            'systems.*.parameters.*.alert_3_min' => ['nullable', 'numeric'],
            'systems.*.parameters.*.alert_3_max' => ['nullable', 'numeric'],
            'systems.*.parameters.*.alert_4_min' => ['nullable', 'numeric'],
            'systems.*.parameters.*.alert_4_max' => ['nullable', 'numeric'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'systems' => 'sistemas',
            'systems.*.name' => 'nome do sistema',
            'systems.*.parameters.*.name' => 'nome do parâmetro',
            'systems.*.parameters.*.code' => 'código do parâmetro',
            'systems.*.parameters.*.tag' => 'tag do parâmetro',
            'systems.*.parameters.*.category' => 'categoria do parâmetro',
            'systems.*.parameters.*.unit' => 'unidade do parâmetro',
            'systems.*.parameters.*.decimals' => 'decimais do parâmetro',
            'systems.*.parameters.*.ewma_lambda' => 'EWMA - λ',
            'systems.*.parameters.*.ewma_level' => 'EWMA - Nível',
        ];
    }
}
