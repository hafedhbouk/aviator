<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Place de l'agence sur le schéma du trajet des transferts (C5b, Q159), en pour cent
 * du dessin ; vide : place calculée selon la ville. Réglée par le super admin seul.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->unsignedTinyInteger('diagram_x')->nullable()->after('city');
            $table->unsignedTinyInteger('diagram_y')->nullable()->after('diagram_x');
        });
    }

    public function down(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            $table->dropColumn(['diagram_x', 'diagram_y']);
        });
    }
};
