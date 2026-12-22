<?php

namespace App\Features\LegacyImports\Http\Controllers;

use App\Features\LegacyImports\Actions\ImportLegacyChunkAction;
use App\Features\LegacyImports\Actions\RecalculateLegacyImportAction;
use App\Features\LegacyImports\Actions\SaveLegacyMappingsAction;
use App\Features\LegacyImports\Exceptions\LegacySiacApiException;
use App\Features\LegacyImports\Http\Requests\ImportLegacyChunkRequest;
use App\Features\LegacyImports\Http\Requests\LoadLegacyMappingRequest;
use App\Features\LegacyImports\Http\Requests\RecalculateLegacyImportRequest;
use App\Features\LegacyImports\Http\Requests\SaveLegacyMappingsRequest;
use App\Features\LegacyImports\Services\LegacyParameterMatcherService;
use App\Features\LegacyImports\Services\LegacySiacClient;
use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LegacyImportController extends Controller
{
    public function index(Request $request, Team $current_team, LegacySiacClient $client): Response
    {
        abort_unless((bool) $request->user()?->is_admin, 403);

        $availableTeams = Team::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return Inertia::render('legacy-imports/Index', [
            'currentTeam' => $current_team->only(['id', 'name', 'slug']),
            'availableTeams' => $availableTeams,
            'isConfigured' => $client->isConfigured(),
            'legacyTimezone' => (string) config('services.legacy_siac.timezone', 'America/Sao_Paulo'),
        ]);
    }

    public function legacyUnits(Request $request, Team $current_team, LegacySiacClient $client): JsonResponse
    {
        abort_unless((bool) $request->user()?->is_admin, 403);

        try {
            $rawUnits = $client->listSystemUnits();
        } catch (LegacySiacApiException $exception) {
            return response()->json(['message' => $exception->getMessage()], 502);
        }

        $units = [];
        foreach ($rawUnits as $unit) {
            $id = isset($unit['id']) && is_numeric($unit['id']) ? (int) $unit['id'] : 0;
            if ($id <= 0) {
                continue;
            }

            $units[] = [
                'id' => $id,
                'name' => trim((string) ($unit['name'] ?? "Empresa #{$id}")),
                'active' => strtoupper((string) ($unit['active'] ?? 'Y')) === 'Y',
            ];
        }

        usort($units, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return response()->json(['units' => $units]);
    }

    public function loadMapping(
        LoadLegacyMappingRequest $request,
        Team $current_team,
        LegacyParameterMatcherService $matcher,
    ): JsonResponse {
        $validated = $request->validated();
        $targetTeam = Team::query()->findOrFail((int) $validated['team_id']);

        try {
            $result = $matcher->buildMapping((int) $validated['legacy_system_unit_id'], $targetTeam);
        } catch (LegacySiacApiException $exception) {
            return response()->json(['message' => $exception->getMessage()], 502);
        }

        return response()->json($result);
    }

    public function saveMapping(
        SaveLegacyMappingsRequest $request,
        Team $current_team,
        SaveLegacyMappingsAction $action,
    ): JsonResponse {
        $validated = $request->validated();
        $targetTeam = Team::query()->findOrFail((int) $validated['team_id']);
        /** @var User $user */
        $user = $request->user();

        /** @var list<array{legacy_parameter_id: string, parameter_id: int|null, is_enabled?: bool}> $mappings */
        $mappings = array_values(array_map(
            static fn (array $entry): array => [
                'legacy_parameter_id' => (string) $entry['legacy_parameter_id'],
                'parameter_id' => isset($entry['parameter_id']) ? (int) $entry['parameter_id'] : null,
                'is_enabled' => array_key_exists('is_enabled', $entry) ? (bool) $entry['is_enabled'] : true,
            ],
            $validated['mappings'],
        ));

        $result = $action->execute(
            team: $targetTeam,
            legacySystemUnitId: (int) $validated['legacy_system_unit_id'],
            mappings: $mappings,
            user: $user,
        );

        return response()->json($result);
    }

    public function importChunk(
        ImportLegacyChunkRequest $request,
        Team $current_team,
        ImportLegacyChunkAction $action,
    ): JsonResponse {
        $validated = $request->validated();
        $targetTeam = Team::query()->findOrFail((int) $validated['team_id']);
        /** @var User $user */
        $user = $request->user();

        try {
            $result = $action->execute(
                team: $targetTeam,
                user: $user,
                legacySystemUnitId: (int) $validated['legacy_system_unit_id'],
                dateFrom: (string) $validated['date_from'],
                dateTo: (string) $validated['date_to'],
                dateField: (string) $validated['date_field'],
                conflictStrategy: (string) $validated['conflict_strategy'],
                page: (int) $validated['page'],
                limit: (int) ($validated['limit'] ?? 100),
                skipNullValues: (bool) ($validated['skip_null_values'] ?? false),
                legacyParameterId: isset($validated['legacy_parameter_id']) && $validated['legacy_parameter_id'] !== ''
                    ? (string) $validated['legacy_parameter_id']
                    : null,
            );
        } catch (LegacySiacApiException $exception) {
            return response()->json(['message' => $exception->getMessage()], 502);
        }

        return response()->json($result);
    }

    public function recalculate(
        RecalculateLegacyImportRequest $request,
        Team $current_team,
        RecalculateLegacyImportAction $action,
    ): JsonResponse {
        $validated = $request->validated();
        $targetTeam = Team::query()->findOrFail((int) $validated['team_id']);
        /** @var User $user */
        $user = $request->user();

        /** @var list<int> $parameterIds */
        $parameterIds = array_values(array_map(
            static fn ($id): int => (int) $id,
            $validated['parameter_ids'],
        ));

        /** @var list<string> $timestamps */
        $timestamps = array_values(array_map(
            static fn ($ts): string => (string) $ts,
            $validated['timestamps'],
        ));

        $counts = $action->execute($targetTeam, $parameterIds, $timestamps, $user);

        return response()->json(['calculations' => $counts]);
    }
}
