<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_outbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('interview_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $table->string('recipient_phone');
            $table->text('message_body');
            // Idempotency: batch_id:registration_id:type:schedule_version
            $table->string('idempotency_key')->unique();
            $table->string('notification_type')->default('schedule');
            $table->string('schedule_version')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
            $table->index(['interview_batch_id', 'status']);
            $table->index(['registration_id', 'notification_type']);
        });

        Schema::create('non_consent_contact_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('interview_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $table->string('applicant_name');
            $table->string('phone');
            $table->string('status')->default('not_contacted');
            $table->text('note')->nullable();
            $table->foreignId('contacted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('contacted_at')->nullable();
            $table->timestamps();
        });

        Schema::table('communication_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('communication_settings', 'schedule_change_template')) {
                $table->text('schedule_change_template')->nullable()->after('document_approved_schedule_template');
            }
        });
    }

    public function down(): void
    {
        Schema::table('communication_settings', function (Blueprint $table): void {
            if (Schema::hasColumn('communication_settings', 'schedule_change_template')) {
                $table->dropColumn('schedule_change_template');
            }
        });
        Schema::dropIfExists('non_consent_contact_logs');
        Schema::dropIfExists('communication_outbox');
    }
};
