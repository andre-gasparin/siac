<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_comment_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_comment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('edited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('edited_by_recipient_id')->nullable()->constrained('report_recipients')->nullOnDelete();
            $table->text('body');
            $table->timestamp('previous_created_at')->nullable();
            $table->timestamps();

            $table->index(['report_comment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_comment_revisions');
    }
};
