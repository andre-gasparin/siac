<?php

namespace App\Features\LegacyImports\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveLegacyMappingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_admin;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'legacy_system_unit_id' => ['required', 'integer', 'min:1'],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'mappings' => ['required', 'array'],
            'mappings.*.legacy_parameter_id' => ['required', 'string', 'max:64'],
            'mappings.*.parameter_id' => ['nullable', 'integer', 'exists:parameters,id'],
            'mappings.*.is_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
