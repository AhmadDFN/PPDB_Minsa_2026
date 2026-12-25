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
        Schema::create('registration_section_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('registration_id')->constrained()->cascadeOnDelete();
            $table->string('section', 16);
            $table->unsignedBigInteger('section_revision');
            $table->unsignedBigInteger('base_revision');
            $table->longText('payload')->nullable();
            $table->timestamps();
            $table->unique(['registration_id', 'section'], 'registration_section_draft_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('registration_section_drafts')->whereNotNull('payload')->exists()) {
            throw new LogicException('Draf formulir belum diselesaikan.');
        }
        Schema::dropIfExists('registration_section_drafts');
    }
};
