<?php

namespace App\Features\LegacyImports\Actions;

use App\Models\LegacyParameterMapping;
use App\Models\Parameter;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveLegacyMappingsAction
{
    /**
     * Persist user-confirmed parameter mappings for a team and legacy unit.
     *
     * @param  list<array{legacy_parameter_id: string, parameter_id: int|null, is_enabled?: bool}>  $mappings
     * @return array{saved_count: int, mapped_count: int, enabled_count: int, ignored_count: int}
     */
    public function execute(Team $team, int $legacySystemUnitId, array $mappings, User $user): array
    {
        $targetIds = collect($mappings)
            ->pluck('parameter_id')
            ->filter(fn ($id): bool => $id !== null)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($targetIds->isNotEmpty()) {
            $validCount = Parameter::query()
                ->where('team_id', $team->id)
                ->whereIn('id', $targetIds->all())
                ->count();

            if ($validCount !== $targetIds->count()) {
                throw ValidationException::withMessages([
                    'mappings' => 'Um ou mais parâmetros selecionados não pertencem à empresa de destino escolhida.',
                ]);
            }
        }

        $now = now();
        $rows = [];
        $mappedCount = 0;
        $enabledCount = 0;
        $ignoredCount = 0;

        foreach ($mappings as $entry) {
            $legacyId = trim($entry['legacy_parameter_id']);
            if ($legacyId === '') {
                continue;
            }

            $parameterId = $entry['parameter_id'] !== null ? (int) $entry['parameter_id'] : null;
            $isEnabled = $parameterId !== null && (bool) ($entry['is_enabled'] ?? true);

            if ($parameterId !== null) {
                $mappedCount++;
                if ($isEnabled) {
                    $enabledCount++;
                }
            } else {
                $ignoredCount++;
            }

            $rows[$legacyId] = [
                'team_id' => $team->id,
                'legacy_system_unit_id' => $legacySystemUnitId,
                'legacy_parameter_id' => $legacyId,
                'parameter_id' => $parameterId,
                'is_enabled' => $isEnabled,
                'updated_by' => $user->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($rows): void {
            if ($rows === []) {
                return;
            }

            foreach (array_chunk(array_values($rows), 250) as $chunk) {
                LegacyParameterMapping::query()->upsert(
                    $chunk,
                    ['team_id', 'legacy_system_unit_id', 'legacy_parameter_id'],
                    ['parameter_id', 'is_enabled', 'updated_by', 'updated_at'],
                );
            }
        });

        return [
            'saved_count' => count($rows),
            'mapped_count' => $mappedCount,
            'enabled_count' => $enabledCount,
            'ignored_count' => $ignoredCount,
        ];
    }
}
