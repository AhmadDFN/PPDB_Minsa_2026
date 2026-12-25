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
        Schema::create('interview_reschedule_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('registration_id')->constrained('registrations')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->foreignId('target_batch_id')->nullable()->constrained('interview_batches')->nullOnDelete();
            $table->foreignId('old_batch_id')->nullable()->constrained('interview_batches')->nullOnDelete();
            $table->unsignedInteger('expected_schedule_revision')->default(0);
            $table->string('status', 20)->default('pending');
            $table->text('reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamps();

            $table->index(['registration_id', 'kind', 'status']);
        });
    }

    public function down(): void
    {
        if (DB::table('interview_reschedule_requests')->exists()) {
            throw new RuntimeException('Riwayat perubahan jadwal tidak dapat dihapus.');
        }
        Schema::dropIfExists('interview_reschedule_requests');
    }
};
