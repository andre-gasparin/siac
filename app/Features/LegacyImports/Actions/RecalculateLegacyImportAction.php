<?php

namespace App\Features\LegacyImports\Actions;

use App\Features\Calculations\Services\ParameterCalculationService;
use App\Models\CalculationRule;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecalculateLegacyImportAction
{
    public function __construct(private readonly ParameterCalculationService $calculator) {}

    /**
     * Recalculate derived parameters affected by a legacy API import.
     *
     * @param  list<int>  $parameterIds
     * @param  list<string>  $timestamps
     * @return array{created: int, updated: int, removed: int}
     */
    public function execute(Team $team, array $parameterIds, array $timestamps, User $user): array
    {
        if ($parameterIds === [] || $timestamps === []) {
            return ['created' => 0, 'updated' => 0, 'removed' => 0];
        }

        $hasRules = CalculationRule::query()->where('team_id', $team->id)->exists();
        if (! $hasRules) {
            return ['created' => 0, 'updated' => 0, 'removed' => 0];
        }

        return DB::transaction(function () use ($team, $parameterIds, $timestamps, $user): array {
            $this->calculator->lock($team);

            return $this->calculator->execute(
                team: $team,
                changedParameterIds: array_values(array_unique($parameterIds)),
                timestamps: array_values(array_unique($timestamps)),
                user: $user,
            );
        }, 3);
    }
}
