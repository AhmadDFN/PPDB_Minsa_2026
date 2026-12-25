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
        Schema::table('registration_reopen_windows', function (Blueprint $table): void {
            $table->json('sections')->nullable();
        });
        Schema::table('registration_pdf_versions', function (Blueprint $table): void {
            $table->unsignedInteger('schedule_revision')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('registration_reopen_windows')->whereNotNull('sections')->exists()
            || DB::table('registration_pdf_versions')->whereNotNull('schedule_revision')->exists()) {
            throw new RuntimeException('Riwayat cakupan edit dan versi jadwal tidak dapat dihapus.');
        }
        Schema::table('registration_pdf_versions', fn (Blueprint $table) => $table->dropColumn('schedule_revision'));
        Schema::table('registration_reopen_windows', fn (Blueprint $table) => $table->dropColumn('sections'));
    }
};
