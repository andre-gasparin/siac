<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_comment_templates', function (Blueprint $table) {
            $table->string('status', 20)->nullable()->after('created_by');
            $table->json('parameter_names')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('report_comment_templates', function (Blueprint $table) {
            $table->dropColumn(['status', 'parameter_names']);
        });
    }
};
