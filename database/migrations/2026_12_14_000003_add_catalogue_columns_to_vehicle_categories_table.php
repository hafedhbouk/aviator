<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contenus du catalogue public (L-06, D121, Q116) : photo, équipements, exemples de
 * modèles et présentation, saisis par l'admin du siège sur la catégorie. Tous facultatifs :
 * sans photo, l'espace client affiche l'illustration neutre de la catégorie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_categories', function (Blueprint $table): void {
            $table->string('photo_path', 190)->nullable()->after('description');
            $table->json('equipment')->nullable()->after('photo_path');
            $table->string('example_models', 190)->nullable()->after('equipment');
            $table->string('public_description', 500)->nullable()->after('example_models');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_categories', function (Blueprint $table): void {
            $table->dropColumn(['photo_path', 'equipment', 'example_models', 'public_description']);
        });
    }
};
