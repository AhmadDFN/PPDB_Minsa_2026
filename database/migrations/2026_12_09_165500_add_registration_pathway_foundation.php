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
        Schema::table('admission_periods', function (Blueprint $table): void {
            $table->dateTime('prestasi_start_date')->nullable();
            $table->dateTime('prestasi_end_date')->nullable();
        });
        Schema::table('registrations', function (Blueprint $table): void {
            $table->string('pathway', 16)->default('umum');
            $table->string('recommendation_source', 32)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('registrations')->where('pathway', '!=', 'umum')->orWhereNotNull('recommendation_source')->exists()
            || DB::table('admission_periods')->whereNotNull('prestasi_start_date')->orWhereNotNull('prestasi_end_date')->exists()) {
            throw new LogicException('Rollback would discard pathway data.');
        }
        Schema::table('registrations', function (Blueprint $table): void {
            $table->dropColumn(['pathway', 'recommendation_source']);
        });
        Schema::table('admission_periods', function (Blueprint $table): void {
            $table->dropColumn(['prestasi_start_date', 'prestasi_end_date']);
        });
    }
};
