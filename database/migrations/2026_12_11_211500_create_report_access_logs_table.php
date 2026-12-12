<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_access_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('report_recipient_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('access_method', 20);
            $table->string('visitor_name');
            $table->string('visitor_email');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('device_type', 20)->nullable();
            $table->string('browser', 60)->nullable();
            $table->string('os', 60)->nullable();
            $table->string('referer', 500)->nullable();
            $table->timestamp('accessed_at')->useCurrent();

            $table->index(['report_id', 'accessed_at'], 'report_access_logs_report_time_idx');
            $table->index(['report_id', 'access_method', 'accessed_at'], 'report_access_logs_report_method_idx');
            $table->index(['report_recipient_id', 'accessed_at'], 'report_access_logs_recipient_time_idx');
            $table->index(['user_id', 'accessed_at'], 'report_access_logs_user_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_access_logs');
    }
};
