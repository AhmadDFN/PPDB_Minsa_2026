<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 50);
            $table->string('consent_version', 50);
            $table->text('statement_text');
            $table->boolean('is_granted');
            $table->dateTime('decided_at');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'purpose', 'decided_at'], 'comm_consent_user_purpose_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communication_consents');
    }
};
