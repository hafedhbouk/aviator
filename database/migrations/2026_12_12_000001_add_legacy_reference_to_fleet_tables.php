<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référence d'origine des véhicules et des financements repris de l'ancien système
 * (phase 10, D95, D96) : vide pour une saisie dans l'application, unique sinon.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['vehicles', 'vehicle_financings'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('legacy_reference', 64)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (['vehicles', 'vehicle_financings'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropUnique(['legacy_reference']);
                $table->dropColumn('legacy_reference');
            });
        }
    }
};
