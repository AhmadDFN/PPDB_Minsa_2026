<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * P04A v2 student-form deltas: additive nullable draft fields per
     * docs/ppdbm-v2/changes/P00-field-mapping-reconciled.csv
     * (tinggi_badan, berat_badan, status_dalam_keluarga -> NEW_CANDIDATE, P04).
     */
    public function up(): void
    {
        Schema::table('applicants', function (Blueprint $table) {
            $table->decimal('height_cm', 5, 1)->nullable()->after('birth_date');
            $table->decimal('weight_kg', 5, 1)->nullable()->after('height_cm');
            $table->string('family_status', 20)->nullable()->after('child_order');
        });
    }

    public function down(): void
    {
        Schema::table('applicants', function (Blueprint $table) {
            $table->dropColumn(['height_cm', 'weight_kg', 'family_status']);
        });
    }
};
