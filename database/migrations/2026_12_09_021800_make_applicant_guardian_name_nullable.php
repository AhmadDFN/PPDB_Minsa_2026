<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('applicant_guardians', function (Blueprint $table): void {
            $table->string('name')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('applicant_guardians')->whereNull('name')->exists()) {
            throw new RuntimeException('Cannot require guardian names while records contain unknown names.');
        }

        Schema::table('applicant_guardians', function (Blueprint $table): void {
            $table->string('name')->nullable(false)->change();
        });
    }
};
