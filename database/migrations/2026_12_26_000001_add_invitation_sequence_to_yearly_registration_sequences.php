<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Undangan (1-100) is counted apart from Umum (101 and up); last_sequence stays the Umum counter. */
    public function up(): void
    {
        Schema::table('yearly_registration_sequences', function (Blueprint $table): void {
            $table->unsignedInteger('last_invitation_sequence')->default(0)->after('last_sequence');
        });
    }

    public function down(): void
    {
        Schema::table('yearly_registration_sequences', function (Blueprint $table): void {
            $table->dropColumn('last_invitation_sequence');
        });
    }
};
