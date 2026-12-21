<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Caractéristiques des catégories (D133, lot R3 de docs/plans/site_public_refonte.md) : places,
 * bagages, portes, boîte, carburant et climatisation deviennent des champs, pour les pictogrammes
 * et les filtres de « Nos véhicules » ; une mention courte (« La plus demandée ») et une galerie
 * de photos de modèles (« ou similaire »), liste JSON {path, model}. Tous facultatifs : une valeur
 * absente n'est pas affichée et la catégorie n'entre dans aucun filtre de cette valeur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_categories', function (Blueprint $table): void {
            $table->unsignedTinyInteger('seats')->nullable()->after('public_description');
            $table->unsignedTinyInteger('luggage')->nullable()->after('seats');
            $table->unsignedTinyInteger('doors')->nullable()->after('luggage');
            $table->string('transmission', 16)->nullable()->after('doors');
            $table->string('fuel_type', 16)->nullable()->after('transmission');
            $table->boolean('air_conditioning')->nullable()->after('fuel_type');
            $table->string('public_badge', 40)->nullable()->after('air_conditioning');
            $table->json('gallery')->nullable()->after('public_badge');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_categories', function (Blueprint $table): void {
            $table->dropColumn(['seats', 'luggage', 'doors', 'transmission', 'fuel_type', 'air_conditioning', 'public_badge', 'gallery']);
        });
    }
};
