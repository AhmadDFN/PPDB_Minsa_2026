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
        Schema::create('annual_config_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_config_revision_id')->constrained(indexName: 'annual_publication_revision_fk')->restrictOnDelete();
            $table->dateTime('prestasi_start');
            $table->dateTime('prestasi_end');
            $table->dateTime('umum_start');
            $table->dateTime('umum_end');
            $table->timestamps();
        });

        Schema::create('annual_publication_slots', function (Blueprint $table): void {
            $table->enum('slot', ['public'])->primary();
            $table->unsignedInteger('version')->default(0);
            $table->foreignId('publication_id')->nullable()->constrained('annual_config_publications', indexName: 'annual_slot_publication_fk')->restrictOnDelete();
        });

        DB::table('annual_publication_slots')->insert(['slot' => 'public', 'version' => 0, 'publication_id' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('annual_publication_slots');
        Schema::dropIfExists('annual_config_publications');
    }
};
