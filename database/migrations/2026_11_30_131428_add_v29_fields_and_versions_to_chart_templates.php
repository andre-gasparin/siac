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
        if (Schema::hasTable('chart_templates')) {
            Schema::table('chart_templates', function (Blueprint $table) {
                if (! Schema::hasColumn('chart_templates', 'y3_min')) {
                    $table->double('y3_min')->nullable()->after('y2_max');
                }
                if (! Schema::hasColumn('chart_templates', 'y3_max')) {
                    $table->double('y3_max')->nullable()->after('y3_min');
                }
                if (! Schema::hasColumn('chart_templates', 'version')) {
                    $table->unsignedInteger('version')->default(1)->after('y3_max');
                }
                if (! Schema::hasColumn('chart_templates', 'updated_by')) {
                    $table->foreignId('updated_by')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('chart_templates', 'deleted_by')) {
                    $table->foreignId('deleted_by')->nullable()->after('updated_by')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('chart_templates', 'deleted_at')) {
                    $table->softDeletes();
                }
            });
        }

        if (! Schema::hasTable('chart_template_versions')) {
            Schema::create('chart_template_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('team_id')->constrained()->cascadeOnDelete();
                $table->foreignId('chart_template_id')->constrained('chart_templates')->cascadeOnDelete();
                $table->unsignedInteger('version');
                $table->string('action', 120)->default('Configuração anterior');
                $table->json('config');
                $table->foreignId('saved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->nullable();

                $table->index(['chart_template_id', 'version'], 'chart_template_versions_lookup_idx');
                $table->index(['team_id', 'chart_template_id'], 'chart_template_versions_team_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chart_template_versions');

        if (Schema::hasTable('chart_templates')) {
            Schema::table('chart_templates', function (Blueprint $table) {
                if (Schema::hasColumn('chart_templates', 'deleted_at')) {
                    $table->dropSoftDeletes();
                }
                if (Schema::hasColumn('chart_templates', 'deleted_by')) {
                    $table->dropConstrainedForeignId('deleted_by');
                }
                if (Schema::hasColumn('chart_templates', 'updated_by')) {
                    $table->dropConstrainedForeignId('updated_by');
                }
                if (Schema::hasColumn('chart_templates', 'version')) {
                    $table->dropColumn('version');
                }
                if (Schema::hasColumn('chart_templates', 'y3_max')) {
                    $table->dropColumn('y3_max');
                }
                if (Schema::hasColumn('chart_templates', 'y3_min')) {
                    $table->dropColumn('y3_min');
                }
            });
        }
    }
};
