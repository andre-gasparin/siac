<?php

namespace App\Features\LegacyImports\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RecalculateLegacyImportRequest extends FormRequest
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
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'parameter_ids' => ['present', 'array'],
            'parameter_ids.*' => ['integer', 'min:1'],
            'timestamps' => ['present', 'array'],
            'timestamps.*' => ['string'],
        ];
    }
}
