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
        Schema::create('interview_rubrics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('interview_stage_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->json('bounds');
            $table->timestamps();
        });
        Schema::create('interview_assessment_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('interview_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->unsignedInteger('data_revision');
            $table->unsignedInteger('schedule_revision');
            $table->unsignedInteger('rubric_version');
            $table->json('rubric_bounds');
            $table->string('status', 16);
            $table->json('values');
            $table->text('notes')->nullable();
            $table->unsignedInteger('total')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['interview_session_id', 'revision'], 'interview_assessment_revision_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('interview_assessment_revisions')->exists() || DB::table('interview_rubrics')->exists()) {
            throw new RuntimeException('Assessment history and rubric configuration must be preserved.');
        }
        Schema::dropIfExists('interview_assessment_revisions');
        Schema::dropIfExists('interview_rubrics');
    }
};
