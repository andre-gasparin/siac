<?php

namespace App\Features\LegacyImports\Actions;

use App\Features\LegacyImports\Services\LegacySiacClient;
use App\Models\LegacyParameterMapping;
use App\Models\Parameter;
use App\Models\ParameterValue;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ImportLegacyChunkAction
{
    public function __construct(private readonly LegacySiacClient $client) {}

    /**
     * Fetch one page of legacy parameter values and bulk-persist matched entries into the target team.
     *
     * @return array{
     *     page: int,
     *     limit: int,
     *     total_items: int,
     *     total_pages: int,
     *     has_more: bool,
     *     next_page: int|null,
     *     stats: array{
     *         scanned: int,
     *         matched: int,
     *         created: int,
     *         updated: int,
     *         skipped_existing: int,
     *         ignored_unmapped: int,
     *         ignored_invalid_date: int,
     *         ignored_null: int,
     *         ignored_duplicate_in_chunk: int,
     *     },
     *     affected_timestamps: list<string>,
     *     affected_parameter_ids: list<int>,
     *     sample: list<array{
     *         parameter_name: string,
     *         system_name: string,
     *         measured_at_local: string,
     *         value: float|null,
     *         action: string,
     *     }>,
     * }
     */
    public function execute(
        Team $team,
        User $user,
        int $legacySystemUnitId,
        string $dateFrom,
        string $dateTo,
        string $dateField,
        string $conflictStrategy,
        int $page,
        int $limit = 100,
        bool $skipNullValues = false,
        ?string $legacyParameterId = null,
    ): array {
        $mappings = LegacyParameterMapping::query()
            ->where('team_id', $team->id)
            ->where('legacy_system_unit_id', $legacySystemUnitId)
            ->where('is_enabled', true)
            ->whereNotNull('parameter_id')
            ->when(
                $legacyParameterId !== null && $legacyParameterId !== '',
                static fn ($query) => $query->where('legacy_parameter_id', $legacyParameterId),
            )
            ->with(['parameter:id,team_id,monitored_system_id,name', 'parameter.monitoredSystem:id,name'])
            ->get();

        /** @var array<string, Parameter> $mappedParameters */
        $mappedParameters = [];
        foreach ($mappings as $mapping) {
            $parameter = $mapping->parameter;
            if ($parameter !== null && $parameter->team_id === $team->id) {
                $mappedParameters[$mapping->legacy_parameter_id] = $parameter;
            }
        }

        if ($mappedParameters === []) {
            throw ValidationException::withMessages([
                'mappings' => 'Nenhum parâmetro ativo mapeado para esta empresa. Habilite ao menos um parâmetro antes de importar.',
            ]);
        }

        $pageResult = $this->client->fetchParameterValuesPage(
            dateFrom: $dateFrom,
            dateTo: $dateTo,
            page: $page,
            limit: $limit,
            dateField: $dateField,
            parameterId: $legacyParameterId,
        );

        $legacyTimezone = (string) config('services.legacy_siac.timezone', 'America/Sao_Paulo');

        $stats = [
            'scanned' => count($pageResult['data']),
            'matched' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped_existing' => 0,
            'ignored_unmapped' => 0,
            'ignored_invalid_date' => 0,
            'ignored_null' => 0,
            'ignored_duplicate_in_chunk' => 0,
        ];

        /** @var array<string, array{parameter: Parameter, measured_at_utc: string, measured_at_local: string, measured_date: string, value: float|null}> $prepared */
        $prepared = [];

        foreach ($pageResult['data'] as $row) {
            $legacyParamId = isset($row['parameter_id']) ? trim((string) $row['parameter_id']) : '';
            if ($legacyParamId === '' || ! isset($mappedParameters[$legacyParamId])) {
                $stats['ignored_unmapped']++;

                continue;
            }

            $parsedDate = $this->parseLegacyDate($row['date'] ?? null, $legacyTimezone);
            if ($parsedDate === null) {
                $stats['ignored_invalid_date']++;

                continue;
            }

            $numericValue = $this->parseNumericValue($row['value'] ?? null);
            if ($skipNullValues && $numericValue === null) {
                $stats['ignored_null']++;

                continue;
            }

            $parameter = $mappedParameters[$legacyParamId];
            $dedupKey = "{$parameter->id}|{$parsedDate['utc']}";

            if (isset($prepared[$dedupKey])) {
                $stats['ignored_duplicate_in_chunk']++;

                continue;
            }

            $prepared[$dedupKey] = [
                'parameter' => $parameter,
                'measured_at_utc' => $parsedDate['utc'],
                'measured_at_local' => $parsedDate['local'],
                'measured_date' => $parsedDate['measured_date'],
                'value' => $numericValue,
            ];
            $stats['matched']++;
        }

        $affectedTimestamps = [];
        $affectedParameterIds = [];
        $sample = [];

        if ($prepared !== []) {
            DB::transaction(function () use (
                $team,
                $user,
                $conflictStrategy,
                $prepared,
                &$stats,
                &$affectedTimestamps,
                &$affectedParameterIds,
                &$sample,
            ): void {
                $parameterIds = array_values(array_unique(array_map(
                    static fn (array $item): int => $item['parameter']->id,
                    $prepared,
                )));
                $timestamps = array_values(array_unique(array_map(
                    static fn (array $item): string => $item['measured_at_utc'],
                    $prepared,
                )));

                $existingRows = ParameterValue::query()
                    ->where('team_id', $team->id)
                    ->whereIn('parameter_id', $parameterIds)
                    ->whereIn('measured_at', $timestamps)
                    ->get(['parameter_id', 'measured_at']);

                /** @var array<string, true> $existingKeys */
                $existingKeys = [];
                foreach ($existingRows as $existingRow) {
                    $utcKey = $existingRow->measured_at->copy()->setTimezone('UTC')->format('Y-m-d H:i:s');
                    $existingKeys["{$existingRow->parameter_id}|{$utcKey}"] = true;
                }

                $now = now()->format('Y-m-d H:i:s');
                $rowsToInsert = [];
                $rowsToUpsert = [];

                foreach ($prepared as $dedupKey => $item) {
                    $parameter = $item['parameter'];
                    $exists = isset($existingKeys[$dedupKey]);

                    $payloadRow = [
                        'team_id' => $team->id,
                        'monitored_system_id' => $parameter->monitored_system_id,
                        'parameter_id' => $parameter->id,
                        'measured_at' => $item['measured_at_utc'],
                        'measured_date' => $item['measured_date'],
                        'value' => $item['value'],
                        'source_type' => 'legacy_api',
                        'calculation_rule_id' => null,
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    if ($exists) {
                        if ($conflictStrategy === 'overwrite') {
                            $rowsToUpsert[] = $payloadRow;
                            $stats['updated']++;
                            $affectedTimestamps[$item['measured_at_utc']] = true;
                            $affectedParameterIds[$parameter->id] = true;
                            $action = 'updated';
                        } else {
                            $stats['skipped_existing']++;
                            $action = 'skipped';
                        }
                    } else {
                        if ($conflictStrategy === 'overwrite') {
                            $rowsToUpsert[] = $payloadRow;
                        } else {
                            $rowsToInsert[] = $payloadRow;
                        }

                        $stats['created']++;
                        $affectedTimestamps[$item['measured_at_utc']] = true;
                        $affectedParameterIds[$parameter->id] = true;
                        $action = 'created';
                    }

                    if (count($sample) < 10) {
                        $sample[] = [
                            'parameter_name' => $parameter->name,
                            'system_name' => $parameter->monitoredSystem->name ?? 'Sem sistema',
                            'measured_at_local' => $item['measured_at_local'],
                            'value' => $item['value'],
                            'action' => $action,
                        ];
                    }
                }

                if ($rowsToInsert !== []) {
                    ParameterValue::query()->insertOrIgnore($rowsToInsert);
                }

                if ($rowsToUpsert !== []) {
                    ParameterValue::query()->upsert(
                        $rowsToUpsert,
                        ['parameter_id', 'measured_at'],
                        ['monitored_system_id', 'measured_date', 'value', 'source_type', 'calculation_rule_id', 'updated_by', 'updated_at'],
                    );
                }
            }, 3);
        }

        $hasMore = $pageResult['page'] < $pageResult['total_pages'];

        return [
            'page' => $pageResult['page'],
            'limit' => $pageResult['limit'],
            'total_items' => $pageResult['total_items'],
            'total_pages' => $pageResult['total_pages'],
            'has_more' => $hasMore,
            'next_page' => $hasMore ? $pageResult['page'] + 1 : null,
            'stats' => $stats,
            'affected_timestamps' => array_keys($affectedTimestamps),
            'affected_parameter_ids' => array_keys($affectedParameterIds),
            'sample' => $sample,
        ];
    }

    /**
     * @return array{utc: string, local: string, measured_date: string}|null
     */
    private function parseLegacyDate(mixed $rawDate, string $legacyTimezone): ?array
    {
        if (! is_string($rawDate)) {
            return null;
        }

        $trimmed = trim($rawDate);
        if ($trimmed === '' || str_starts_with($trimmed, '0000-00-00')) {
            return null;
        }

        try {
            $local = Carbon::parse($trimmed, $legacyTimezone);
        } catch (\Throwable) {
            return null;
        }

        return [
            'utc' => $local->copy()->setTimezone('UTC')->format('Y-m-d H:i:s'),
            'local' => $local->format('d/m/Y H:i'),
            'measured_date' => $local->format('Y-m-d'),
        ];
    }

    private function parseNumericValue(mixed $rawValue): ?float
    {
        if ($rawValue === null || $rawValue === '') {
            return null;
        }

        if (is_int($rawValue) || is_float($rawValue)) {
            return is_finite((float) $rawValue) ? (float) $rawValue : null;
        }

        if (! is_string($rawValue)) {
            return null;
        }

        $normalized = str_replace(',', '.', trim($rawValue));
        if (! is_numeric($normalized)) {
            return null;
        }

        $float = (float) $normalized;

        return is_finite($float) ? $float : null;
    }
}
