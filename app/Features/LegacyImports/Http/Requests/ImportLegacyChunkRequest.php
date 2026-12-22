<?php

namespace App\Features\LegacyImports\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class ImportLegacyChunkRequest extends FormRequest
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
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'date_field' => ['required', 'string', 'in:date,created_at'],
            'conflict_strategy' => ['required', 'string', 'in:skip,overwrite'],
            'page' => ['required', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:10', 'max:100'],
            'skip_null_values' => ['sometimes', 'boolean'],
            'legacy_parameter_id' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('date_from') || $validator->errors()->has('date_to')) {
                    return;
                }

                $from = Carbon::createFromFormat('Y-m-d', (string) $this->input('date_from'));
                $to = Carbon::createFromFormat('Y-m-d', (string) $this->input('date_to'));

                if ($from !== null && $to !== null && $from->diffInDays($to) > 31) {
                    $validator->errors()->add(
                        'date_to',
                        'O período máximo por importação é de 1 mês (31 dias).',
                    );
                }
            },
        ];
    }
}
