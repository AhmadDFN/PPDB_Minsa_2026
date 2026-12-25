<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('interview_stage_id')->constrained()->restrictOnDelete();
            $table->foreignId('interview_batch_id')->constrained()->restrictOnDelete();
            $table->boolean('can_import')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'interview_stage_id', 'interview_batch_id'], 'interview_assignment_scope_unique');
        });
        Schema::table('interview_sessions', function (Blueprint $table): void {
            $table->foreignId('interview_assignment_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('interview_assignments')->exists()) {
            throw new RuntimeException('Assignment history must be preserved.');
        }
        Schema::table('interview_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('interview_assignment_id');
        });
        Schema::dropIfExists('interview_assignments');
    }
};
