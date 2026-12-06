<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applicant_phone_change_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('applicant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->text('new_phone_encrypted');
            $table->string('new_phone_masked', 32);
            $table->text('reason');
            $table->boolean('identity_verified');
            $table->dateTime('changed_at');
            $table->timestamps();

            $table->index(['applicant_id', 'changed_at'], 'phone_change_applicant_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applicant_phone_change_logs');
    }
};
