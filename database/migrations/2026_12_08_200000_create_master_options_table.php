<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_options', function (Blueprint $table): void {
            $table->id();
            $table->string('group_key', 64);
            $table->string('code', 64);
            $table->string('label', 160);
            $table->unsignedInteger('sort_order');
            $table->boolean('is_active')->default(true);
            $table->boolean('requires_other_text')->default(false);
            $table->timestamps();
            $table->unique(['group_key', 'code']);
            $table->index(['group_key', 'is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_options');
    }
};
