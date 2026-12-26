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
        Schema::create('interview_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('registration_id')->constrained()->restrictOnDelete();
            $table->foreignId('interview_batch_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('data_revision');
            $table->unsignedInteger('schedule_revision');
            $table->foreignId('checked_in_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('checked_in_at');
            $table->string('physical', 16)->default('pending');
            $table->foreignId('physical_checked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('physical_checked_at')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
            $table->unique(['registration_id', 'interview_batch_id', 'data_revision', 'schedule_revision'], 'interview_attendance_revision_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('interview_attendances')->exists()) {
            throw new RuntimeException('Attendance history must be preserved.');
        }
        Schema::dropIfExists('interview_attendances');
    }
};
