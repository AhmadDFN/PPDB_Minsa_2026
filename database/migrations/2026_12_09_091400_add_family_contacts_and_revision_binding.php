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
        Schema::table('applicants', function (Blueprint $table): void {
            $table->string('responsibility', 20)->nullable();
            $table->string('primary_contact', 10)->nullable();
            $table->string('alternative_contact', 10)->nullable();
        });
        Schema::table('registrations', function (Blueprint $table): void {
            $table->boolean('family_contact_required')->default(false);
            $table->foreignId('academic_year_config_revision_id')->nullable()->constrained('academic_year_config_revisions', indexName: 'registration_annual_revision_fk')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('applicants')->whereNotNull('responsibility')->orWhereNotNull('primary_contact')->orWhereNotNull('alternative_contact')->exists()
            || DB::table('registrations')->where('family_contact_required', true)->orWhereNotNull('academic_year_config_revision_id')->exists()) {
            throw new LogicException('Rollback akan menghilangkan data keluarga atau konfigurasi pendaftaran.');
        }
        Schema::table('registrations', function (Blueprint $table): void {
            $table->dropForeign('registration_annual_revision_fk');
            $table->dropColumn(['family_contact_required', 'academic_year_config_revision_id']);
        });
        Schema::table('applicants', function (Blueprint $table): void {
            $table->dropColumn(['responsibility', 'primary_contact', 'alternative_contact']);
        });
    }
};
