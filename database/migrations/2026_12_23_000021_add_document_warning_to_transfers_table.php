<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Q143 (23/12/2026) : un transfert peut partir avec une visite technique échue, jamais
 * sans assurance valide. Le document échu au départ est noté sur le transfert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfers', function (Blueprint $table): void {
            $table->string('departure_document_warning', 255)->nullable()->after('departure_fuel_eighths');
        });
    }

    public function down(): void
    {
        Schema::table('transfers', function (Blueprint $table): void {
            $table->dropColumn('departure_document_warning');
        });
    }
};
