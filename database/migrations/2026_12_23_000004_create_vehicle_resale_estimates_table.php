<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prix de revente estimés d'un véhicule (avenant « Évolutions du parc », lot E8, D145, Q137) :
 * saisis par le super admin, datés et gardés (la dernière saisie sert à la comparaison
 * « garder un an ou céder maintenant »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_resale_estimates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->decimal('now_amount', 15, 3);
            $table->decimal('in_twelve_months_amount', 15, 3);
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_resale_estimates');
    }
};
