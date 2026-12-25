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
        Schema::table('registrations', function (Blueprint $table): void {
            $table->unsignedInteger('submitted_data_revision')->nullable();
            $table->dateTime('review_returned_at')->nullable();
            $table->index(['admission_period_id', 'status', 'verified_at', 'submitted_at'], 'registrations_review_queue_idx');
        });
        Schema::create('registration_submission_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('registration_id')->constrained('registrations')->restrictOnDelete();
            $table->unsignedInteger('data_revision')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->text('consent_snapshot');
            $table->dateTime('created_at');
            $table->unique(['registration_id', 'data_revision'], 'registration_snapshot_revision_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('registration_submission_snapshots')->exists()
            || DB::table('registrations')->whereNotNull('submitted_data_revision')->orWhereNotNull('review_returned_at')->exists()) {
            throw new RuntimeException('Riwayat pengajuan tidak boleh dihapus melalui rollback.');
        }

        Schema::dropIfExists('registration_submission_snapshots');
        Schema::table('registrations', function (Blueprint $table): void {
            $table->dropIndex('registrations_review_queue_idx');
            $table->dropColumn(['submitted_data_revision', 'review_returned_at']);
        });
    }
};
