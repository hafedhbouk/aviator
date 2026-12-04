<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Autorisations d'accès à une fiche client (phase 7, lot L1, D11, D60, Q64) : créées par
 * une recherche exacte de l'utilisateur (ou une création au comptoir), valables
 * `crm.search_grant_hours` heures. Une ligne par couple (utilisateur, client), prolongée
 * à chaque nouvelle recherche ; l'historique des recherches est dans `customer_access`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_search_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->dateTime('expires_at');
            $table->timestamps();

            $table->unique(['user_id', 'customer_id']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_search_grants');
    }
};
