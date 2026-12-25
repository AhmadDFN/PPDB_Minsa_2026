<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prestasi_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('prestasi_invitation_batches')->cascadeOnDelete();
            $table->foreignId('admission_period_id')->constrained('admission_periods')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->text('code_encrypted');
            $table->char('nik_hash', 64)->nullable();
            $table->foreignId('registration_id')->nullable()->unique()->constrained('registrations')->nullOnDelete();
            $table->string('status', 16)->default('issued');
            $table->dateTime('expires_at');
            $table->dateTime('reserved_at')->nullable();
            $table->dateTime('consumed_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['admission_period_id', 'nik_hash'], 'prestasi_inv_period_nik_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prestasi_invitations');
    }
};
