<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ptsp_activation_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('manual_code_hash', 64)->nullable()->unique('ptsp_token_manual_uniq');
            $table->dateTime('expires_at');
            $table->dateTime('consumed_at')->nullable();
            $table->dateTime('identity_verified_at');
            $table->timestamps();

            $table->index(['user_id', 'expires_at'], 'ptsp_token_user_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ptsp_activation_tokens');
    }
};
