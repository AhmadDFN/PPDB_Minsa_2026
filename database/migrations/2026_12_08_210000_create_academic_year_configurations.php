<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_year_configurations', function (Blueprint $table): void {
            $table->id();
            $table->string('academic_year', 9)->unique();
            $table->unsignedInteger('version')->default(1);
            $table->string('institution_name', 160);
            $table->string('institution_abbreviation', 40);
            $table->date('age_reference_date');
            $table->json('options');
            $table->timestamps();
        });

        Schema::create('academic_year_config_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_configuration_id')->constrained(indexName: 'annual_revision_year_fk')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('institution_name', 160);
            $table->string('institution_abbreviation', 40);
            $table->date('age_reference_date');
            $table->json('options');
            $table->timestamps();
            $table->unique(['academic_year_configuration_id', 'version'], 'annual_config_revision_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_year_config_revisions');
        Schema::dropIfExists('academic_year_configurations');
    }
};
