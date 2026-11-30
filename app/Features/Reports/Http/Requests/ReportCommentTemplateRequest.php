<?php

namespace App\Features\Reports\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportCommentTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_admin;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(['success', 'warning', 'error', 'info'])],
            'parameter_names' => ['nullable', 'array', 'max:50'],
            'parameter_names.*' => ['string', 'max:255', 'not_regex:/^\s*$/'],
            'body' => ['required', 'string', 'max:2000', 'not_regex:/^\s*$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'O status informado é inválido.',
            'parameter_names.array' => 'Os parâmetros devem ser informados em lista.',
            'parameter_names.*.not_regex' => 'O nome do parâmetro não pode ficar em branco.',
            'body.required' => 'Informe o texto do comentário.',
            'body.not_regex' => 'O texto do comentário não pode ficar em branco.',
            'body.max' => 'O comentário deve ter no máximo 2000 caracteres.',
        ];
    }
}
