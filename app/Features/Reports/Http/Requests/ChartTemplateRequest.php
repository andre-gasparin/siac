<?php

namespace App\Features\Reports\Http\Requests;

use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ChartTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        if ($user->is_admin) {
            return true;
        }

        $team = $this->route('current_team');

        if (! $team instanceof Team) {
            return false;
        }

        return $team->members()
            ->where('users.id', $user->id)
            ->wherePivotIn('role', ['admin', 'owner'])
            ->exists();
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'is_favorite' => ['sometimes', 'boolean'],
            'expected_version' => ['nullable', 'integer', 'min:1'],
            'options' => ['nullable', 'array'],
            'options.height' => ['nullable', 'integer', 'between:100,1000'],
            'options.title' => ['nullable', 'string', 'max:255'],
            'options.manual_title' => ['nullable', 'boolean'],
            'options.legend' => ['nullable', 'boolean'],
            'options.x_density' => ['nullable', 'string', 'in:auto,low,medium,high'],
            'options.y_density' => ['nullable', 'string', 'in:auto,low,medium,high'],
            'options.show_x_time' => ['nullable', 'boolean'],
            'options.fit_bars_to_axis' => ['nullable', 'boolean'],
            'axes' => ['nullable', 'array'],
            'axes.left' => ['nullable', 'array'],
            'axes.left.min' => ['nullable', 'numeric'],
            'axes.left.max' => ['nullable', 'numeric'],
            'axes.right' => ['nullable', 'array'],
            'axes.right.min' => ['nullable', 'numeric'],
            'axes.right.max' => ['nullable', 'numeric'],
            'axes.right2' => ['nullable', 'array'],
            'axes.right2.min' => ['nullable', 'numeric'],
            'axes.right2.max' => ['nullable', 'numeric'],
            'series' => ['required', 'array', 'min:1', 'max:6'],
            'series.*.parameter_id' => ['required', 'integer', 'exists:parameters,id'],
            'series.*.label' => ['nullable', 'string', 'max:255'],
            'series.*.chart_type' => ['required', 'string', 'in:line,bar,points,area'],
            'series.*.color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'series.*.stroke_width' => ['nullable', 'integer', 'between:1,10'],
            'series.*.axis_position' => ['nullable', 'string', 'in:left,right,right2'],
            'series.*.min_val' => ['nullable', 'numeric'],
            'series.*.max_val' => ['nullable', 'numeric'],
            'series.*.show_limits' => ['nullable', 'boolean'],
            'series.*.show_points' => ['nullable', 'boolean'],
            'series.*.show_values' => ['nullable', 'boolean'],
            'series.*.smooth' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (['left', 'right', 'right2'] as $axis) {
                $min = $this->input("axes.{$axis}.min");
                $max = $this->input("axes.{$axis}.max");

                if ($min !== null && $min !== '' && $max !== null && $max !== '' && (float) $min >= (float) $max) {
                    $validator->errors()->add(
                        "axes.{$axis}.max",
                        'O valor máximo do eixo deve ser maior que o valor mínimo.',
                    );
                }
            }
        });
    }
}
