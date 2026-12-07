<?php

namespace App\Features\Teams\Actions;

use App\Models\MonitoredSystem;
use App\Models\Parameter;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

class UpdateTeamSystems
{
    /**
     * @param  list<array<string, mixed>>  $systems
     */
    public function handle(Team $team, array $systems): void
    {
        DB::transaction(function () use ($systems, $team): void {
            foreach ($systems as $systemData) {
                $system = $this->upsertSystem($team, $systemData);

                foreach ($systemData['parameters'] ?? [] as $parameterData) {
                    $this->upsertParameter($team, $system, $parameterData);
                }
            }
        });
    }

    /**
     * @param  array<string, mixed>  $systemData
     */
    private function upsertSystem(Team $team, array $systemData): MonitoredSystem
    {
        $attributes = [
            'name' => $systemData['name'],
            'is_active' => $systemData['is_active'],
            'sort_order' => $systemData['sort_order'],
        ];

        $systemId = $systemData['id'] ?? null;

        if ($systemId === null) {
            return MonitoredSystem::query()->create([
                'team_id' => $team->id,
                ...$attributes,
            ]);
        }

        $system = MonitoredSystem::query()
            ->whereBelongsTo($team)
            ->whereKey($systemId)
            ->firstOrFail();

        $system->update($attributes);

        return $system;
    }

    /**
     * @param  array<string, mixed>  $parameterData
     */
    private function upsertParameter(Team $team, MonitoredSystem $system, array $parameterData): void
    {
        $parameterId = $parameterData['id'] ?? null;

        $parameter = $parameterId === null
            ? null
            : Parameter::query()
                ->whereBelongsTo($team)
                ->whereBelongsTo($system, 'monitoredSystem')
                ->whereKey($parameterId)
                ->firstOrFail();

        $attributes = [
            'name' => $parameterData['name'],
            'code' => $this->nullableValue($parameterData['code'] ?? null),
            'tag' => $this->nullableValue($parameterData['tag'] ?? null),
            'category' => $this->nullableValue($parameterData['category'] ?? null),
            'unit' => $this->nullableValue($parameterData['unit'] ?? null),
            'decimals' => $parameterData['decimals'],
            'sort_order' => $parameterData['sort_order'],
            'is_active' => $parameterData['is_active'],
            'ewma_lambda' => $parameterData['ewma_lambda'] ?? ($parameter !== null ? $parameter->ewma_lambda : 0.2),
            'ewma_level' => $parameterData['ewma_level'] ?? ($parameter !== null ? $parameter->ewma_level : 3),
            'alert_1_min' => $this->nullableValue($parameterData['alert_1_min'] ?? null),
            'alert_1_max' => $this->nullableValue($parameterData['alert_1_max'] ?? null),
            'alert_2_min' => $this->nullableValue($parameterData['alert_2_min'] ?? null),
            'alert_2_max' => $this->nullableValue($parameterData['alert_2_max'] ?? null),
            'alert_3_min' => $this->nullableValue($parameterData['alert_3_min'] ?? null),
            'alert_3_max' => $this->nullableValue($parameterData['alert_3_max'] ?? null),
            'alert_4_min' => $this->nullableValue($parameterData['alert_4_min'] ?? null),
            'alert_4_max' => $this->nullableValue($parameterData['alert_4_max'] ?? null),
        ];

        if ($parameter === null) {
            Parameter::query()->create([
                'team_id' => $team->id,
                'monitored_system_id' => $system->id,
                ...$attributes,
            ]);

            return;
        }

        $parameter->update($attributes);
    }

    private function nullableValue(mixed $value): mixed
    {
        return $value === '' || $value === null ? null : $value;
    }
}
