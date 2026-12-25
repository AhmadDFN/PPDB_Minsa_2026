<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applicant_addresses', function (Blueprint $table): void {
            if (! Schema::hasColumn('applicant_addresses', 'latitude')) {
                $table->decimal('latitude', 9, 6)->nullable();
            }
            if (! Schema::hasColumn('applicant_addresses', 'longitude')) {
                $table->decimal('longitude', 9, 6)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('applicant_addresses', function (Blueprint $table): void {
            foreach (['latitude', 'longitude'] as $column) {
                if (Schema::hasColumn('applicant_addresses', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
