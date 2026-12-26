<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communication_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('capacity_total_per_minute')->nullable();
            $table->unsignedSmallInteger('capacity_bulk_per_minute')->nullable();
            $table->unsignedSmallInteger('capacity_auth_reserve')->nullable();
            $table->unsignedInteger('daily_message_limit')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('communication_settings', function (Blueprint $table) {
            $table->dropColumn(['capacity_total_per_minute', 'capacity_bulk_per_minute', 'capacity_auth_reserve', 'daily_message_limit']);
        });
    }
};
