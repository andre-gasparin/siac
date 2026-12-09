<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('spreadsheet_import_queues', function (Blueprint $table) {
            if (! Schema::hasColumn('spreadsheet_import_queues', 'date_scope')) {
                $table->string('date_scope', 10)->nullable()->after('reference_date');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('spreadsheet_import_queues', function (Blueprint $table) {
            if (Schema::hasColumn('spreadsheet_import_queues', 'date_scope')) {
                $table->dropColumn('date_scope');
            }
        });
    }
};
