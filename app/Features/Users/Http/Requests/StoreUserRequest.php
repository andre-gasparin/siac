<?php

namespace App\Features\Users\Http\Requests;

use App\Features\Teams\Enums\TeamRole;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_admin;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class, 'email'),
            ],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
            'is_admin' => ['sometimes', 'boolean'],
            'memberships' => ['sometimes', 'array'],
            'memberships.*.team_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('teams', 'id')->whereNull('deleted_at'),
            ],
            'memberships.*.role' => [
                'required',
                'string',
                Rule::enum(TeamRole::class),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do usuário.',
            'email.required' => 'Informe o e-mail do usuário.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Este e-mail já está em uso por outro usuário.',
            'password.required' => 'Informe uma senha para o usuário.',
            'password.confirmed' => 'A confirmação de senha não confere.',
            'memberships.*.team_id.distinct' => 'A mesma unidade não pode ser selecionada mais de uma vez.',
            'memberships.*.team_id.exists' => 'A unidade selecionada não foi encontrada.',
            'memberships.*.role.enum' => 'O papel selecionado é inválido.',
        ];
    }
}
