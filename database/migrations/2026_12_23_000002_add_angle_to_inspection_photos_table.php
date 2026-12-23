<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Angle de prise de vue d'une photo d'état des lieux (avenant « Évolutions du parc », lot E4,
 * D141) : libellé recopié de la liste réglée ; vide pour les photos plus anciennes
 * (« non classées » dans la comparaison).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_photos', function (Blueprint $table): void {
            $table->string('angle', 40)->nullable()->after('path');
        });
    }

    public function down(): void
    {
        Schema::table('inspection_photos', function (Blueprint $table): void {
            $table->dropColumn('angle');
        });
    }
};
