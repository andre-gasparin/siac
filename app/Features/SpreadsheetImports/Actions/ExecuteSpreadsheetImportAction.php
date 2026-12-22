<?php

namespace App\Features\SpreadsheetImports\Actions;

use App\Features\Calculations\Services\ParameterCalculationService;
use App\Models\ParameterValue;
use App\Models\SpreadsheetImportBatch;
use App\Models\SpreadsheetTemplate;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ExecuteSpreadsheetImportAction
{
    public function __construct(private readonly ParameterCalculationService $calculator) {}

    /**
     * @param array<int, array{
     *     system_id: int,
     *     parameter_id: int,
     *     final_value?: float|null,
     *     measured_at?: string|null,
     *     measured_date?: string|null,
     *     status?: string,
     * }> $items
     * @return array{
     *     batch_id: int,
     *     saved_count: int,
     *     filled_values_count: int,
     *     created_count: int,
     *     updated_count: int,
     * }
     */
    public function execute(
        Team $team,
        User $user,
        SpreadsheetTemplate $template,
        string $fileName,
        ?string $filePath,
        ?string $referenceDate,
        array $items,
    ): array {
        return DB::transaction(function () use ($team, $user, $template, $fileName, $filePath, $referenceDate, $items) {
            $this->calculator->lock($team);
            $batch = SpreadsheetImportBatch::create([
                'team_id' => $team->id,
                'user_id' => $user->id,
                'spreadsheet_template_id' => $template->id,
                'file_name' => $fileName,
                'file_path' => $filePath,
                'reference_date' => $referenceDate,
                'status' => 'completed',
                'saved_values_count' => 0,
                'snapshot' => [],
            ]);

            $snapshot = [];
            $affected = [];
            $createdCount = 0;
            $updatedCount = 0;
            $filledValuesCount = 0;
            $referenceDatesSet = [];

            foreach ($items as $item) {
                if (
                    ($item['status'] ?? 'valid') === 'empty_or_invalid'
                    || ! array_key_exists('final_value', $item)
                    || empty($item['measured_at'])
                    || empty($item['measured_date'])
                ) {
                    continue;
                }

                $finalValue = $item['final_value'] !== null ? (float) $item['final_value'] : null;
                if ($finalValue !== null) {
                    $filledValuesCount++;
                }

                $measuredDate = (string) $item['measured_date'];
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $measuredDate) === 1) {
                    $referenceDatesSet[$measuredDate] = true;
                }

                $affected[(string) $item['measured_at']][] = $item['parameter_id'];

                $existing = ParameterValue::query()
                    ->where('team_id', $team->id)
                    ->where('parameter_id', (int) $item['parameter_id'])
                    ->where('measured_at', (string) $item['measured_at'])
                    ->first();

                if ($existing) {
                    $snapshot[] = [
                        'action' => 'update',
                        'id' => $existing->id,
                        'previous_value' => $existing->value,
                        'previous_source_type' => $existing->source_type,
                        'previous_calculation_rule_id' => $existing->getAttribute('calculation_rule_id'),
                        'new_value' => $finalValue,
                        'parameter_id' => $existing->parameter_id,
                        'measured_at' => $existing->measured_at->format('Y-m-d H:i:s'),
                    ];

                    $existing->update([
                        'value' => $finalValue,
                        'updated_by' => $user->id,
                        'source_type' => 'spreadsheet',
                        'calculation_rule_id' => null,
                    ]);

                    $updatedCount++;
                } else {
                    $created = ParameterValue::create([
                        'team_id' => $team->id,
                        'monitored_system_id' => (int) $item['system_id'],
                        'parameter_id' => (int) $item['parameter_id'],
                        'measured_at' => (string) $item['measured_at'],
                        'measured_date' => $measuredDate,
                        'value' => $finalValue,
                        'source_type' => 'spreadsheet',
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                    ]);

                    $snapshot[] = [
                        'action' => 'create',
                        'id' => $created->id,
                        'parameter_id' => $created->parameter_id,
                        'measured_at' => $created->measured_at->format('Y-m-d H:i:s'),
                    ];

                    $createdCount++;
                }
            }

            $totalSaved = $createdCount + $updatedCount;
            $referenceDates = array_keys($referenceDatesSet);
            sort($referenceDates);

            $effectiveReferenceDate = $referenceDate;
            if (empty($effectiveReferenceDate) && count($referenceDates) === 1) {
                $effectiveReferenceDate = $referenceDates[0];
            }

            $storedReferenceDates = ! empty($referenceDates)
                ? $referenceDates
                : (! empty($effectiveReferenceDate) ? [$effectiveReferenceDate] : null);

            $batch->update([
                'reference_date' => $effectiveReferenceDate,
                'reference_dates' => $storedReferenceDates,
                'saved_values_count' => $totalSaved,
                'filled_values_count' => $filledValuesCount,
                'snapshot' => [
                    'changes' => $snapshot,
                    'items' => $items,
                    'summary' => [
                        'total_extracted' => count($items),
                        'total_new' => $createdCount,
                        'total_updates' => $updatedCount,
                        'total_empty_or_invalid' => count($items) - $totalSaved,
                        'total_filled_values' => $filledValuesCount,
                        'total_empty_saved' => $totalSaved - $filledValuesCount,
                    ],
                ],
            ]);

            foreach ($affected as $timestamp => $parameterIds) {
                $this->calculator->execute($team, $parameterIds, [$timestamp], $user);
            }

            return [
                'batch_id' => $batch->id,
                'saved_count' => $totalSaved,
                'filled_values_count' => $filledValuesCount,
                'created_count' => $createdCount,
                'updated_count' => $updatedCount,
            ];
        }, 3);
    }
}
