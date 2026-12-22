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
        Schema::create('legacy_parameter_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('legacy_system_unit_id');
            $table->string('legacy_parameter_id', 64);
            $table->foreignId('parameter_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['team_id', 'legacy_system_unit_id', 'legacy_parameter_id'],
                'legacy_param_map_unique',
            );
            $table->index(['team_id', 'legacy_system_unit_id'], 'legacy_param_map_team_unit_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('legacy_parameter_mappings');
    }
};
