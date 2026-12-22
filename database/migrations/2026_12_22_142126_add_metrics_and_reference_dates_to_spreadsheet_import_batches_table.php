<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('spreadsheet_import_batches', function (Blueprint $table) {
            if (! Schema::hasColumn('spreadsheet_import_batches', 'reference_dates')) {
                $table->json('reference_dates')->nullable()->after('reference_date');
            }

            if (! Schema::hasColumn('spreadsheet_import_batches', 'filled_values_count')) {
                $table->unsignedInteger('filled_values_count')->nullable()->after('saved_values_count');
            }
        });

        DB::table('spreadsheet_import_batches')
            ->select(['id', 'reference_date', 'saved_values_count', 'snapshot'])
            ->orderBy('id')
            ->chunkById(100, function ($batches): void {
                foreach ($batches as $batch) {
                    $snapshot = is_string($batch->snapshot) ? json_decode($batch->snapshot, true) : $batch->snapshot;
                    $snapshot = is_array($snapshot) ? $snapshot : [];

                    $items = isset($snapshot['items']) && is_array($snapshot['items']) ? $snapshot['items'] : [];
                    $changes = isset($snapshot['changes']) && is_array($snapshot['changes']) ? $snapshot['changes'] : [];

                    $dates = [];
                    $filledCount = null;

                    if (! empty($items)) {
                        $filledCount = 0;

                        foreach ($items as $item) {
                            if (! is_array($item)) {
                                continue;
                            }

                            if (($item['status'] ?? 'valid') === 'empty_or_invalid' || ! array_key_exists('final_value', $item)) {
                                continue;
                            }

                            if ($item['final_value'] !== null) {
                                $filledCount++;
                            }

                            $date = $item['measured_date'] ?? (isset($item['measured_at']) ? substr((string) $item['measured_at'], 0, 10) : null);
                            if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
                                $dates[$date] = true;
                            }
                        }
                    } elseif (! empty($changes)) {
                        foreach ($changes as $change) {
                            if (! is_array($change)) {
                                continue;
                            }

                            $date = isset($change['measured_at']) ? substr((string) $change['measured_at'], 0, 10) : null;
                            if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
                                $dates[$date] = true;
                            }
                        }
                    }

                    if (empty($dates) && ! empty($batch->reference_date)) {
                        $refDate = substr((string) $batch->reference_date, 0, 10);
                        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $refDate) === 1) {
                            $dates[$refDate] = true;
                        }
                    }

                    $sortedDates = array_keys($dates);
                    sort($sortedDates);

                    $update = [
                        'reference_dates' => ! empty($sortedDates) ? json_encode($sortedDates) : null,
                    ];

                    if ($filledCount !== null) {
                        $update['filled_values_count'] = $filledCount;
                    }

                    DB::table('spreadsheet_import_batches')
                        ->where('id', $batch->id)
                        ->update($update);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('spreadsheet_import_batches', function (Blueprint $table) {
            if (Schema::hasColumn('spreadsheet_import_batches', 'filled_values_count')) {
                $table->dropColumn('filled_values_count');
            }

            if (Schema::hasColumn('spreadsheet_import_batches', 'reference_dates')) {
                $table->dropColumn('reference_dates');
            }
        });
    }
};
