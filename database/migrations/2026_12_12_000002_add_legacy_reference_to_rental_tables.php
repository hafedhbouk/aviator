<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référence d'origine des contrats en cours et des cautions repris de l'ancien système
 * (phase 10, D97, D99), unique ; numéro du reçu d'origine d'un encaissement repris (D98),
 * non unique (un reçu peut couvrir plusieurs contrats dans l'ancien système).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['contracts', 'deposits'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('legacy_reference', 64)->nullable()->unique();
            });
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->string('legacy_reference', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['legacy_reference']);
            $table->dropColumn('legacy_reference');
        });

        foreach (['contracts', 'deposits'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropUnique(['legacy_reference']);
                $table->dropColumn('legacy_reference');
            });
        }
    }
};
