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
        Schema::table('interview_batches', function (Blueprint $table): void {
            $table->string('schedule_kind', 20)->default('common')->after('is_active'); // 'common' | 'psychology'
            $table->unsignedInteger('reserved_slots')->default(0)->after('quota');
            $table->index(['admission_period_id', 'schedule_kind']);
        });

        Schema::table('registrations', function (Blueprint $table): void {
            $table->foreignId('psychology_batch_id')->nullable()->after('interview_batch_id')->constrained('interview_batches')->restrictOnDelete();
            $table->timestamp('common_published_at')->nullable()->after('psychology_batch_id');
            $table->timestamp('psychology_published_at')->nullable()->after('common_published_at');
            $table->unsignedInteger('schedule_revision')->default(0)->after('psychology_published_at');
        });

        Schema::table('admission_periods', function (Blueprint $table): void {
            $table->string('schedule_publication_mode', 20)->default('immediate')->after('is_active'); // 'immediate' | 'manual' | 'scheduled'
            $table->timestamp('schedule_publish_at')->nullable()->after('schedule_publication_mode');
        });
    }

    public function down(): void
    {
        // Refuse rollback when populated schedule history exists (additive, history-preserving).
        $hasAssignments = DB::table('registrations')
            ->where(fn ($q) => $q->whereNotNull('psychology_batch_id')
                ->orWhereNotNull('common_published_at')
                ->orWhereNotNull('psychology_published_at')
                ->orWhere('schedule_revision', '>', 0))
            ->exists();
        $hasRequests = Schema::hasTable('interview_reschedule_requests') && DB::table('interview_reschedule_requests')->exists();
        if ($hasAssignments || $hasRequests) {
            throw new RuntimeException('P08 schedule rollback refused: populated schedule history exists.');
        }

        Schema::table('registrations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('psychology_batch_id');
            $table->dropColumn(['common_published_at', 'psychology_published_at', 'schedule_revision']);
        });
        Schema::table('admission_periods', function (Blueprint $table): void {
            $table->dropColumn(['schedule_publication_mode', 'schedule_publish_at']);
        });
        Schema::table('interview_batches', function (Blueprint $table): void {
            $table->dropIndex(['admission_period_id', 'schedule_kind']);
            $table->dropColumn(['schedule_kind', 'reserved_slots']);
        });
    }
};
