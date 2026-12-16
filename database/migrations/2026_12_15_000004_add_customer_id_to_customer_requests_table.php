<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demande de rattachement d'un compte en ligne à une fiche client existante (L-02, D112,
 * lot L3 de la phase 11) : la fiche retrouvée par comparaison en aveugle. Jamais montrée
 * au client ; seule l'agence de la fiche (`agency_id`) la voit et décide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_requests', function (Blueprint $table): void {
            $table->foreignId('customer_id')->nullable()->after('contract_id')->constrained()->restrictOnDelete();
            $table->index(['customer_id', 'type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('customer_requests', function (Blueprint $table): void {
            // Clé étrangère d'abord : MariaDB l'appuie sur l'index composé.
            $table->dropForeign(['customer_id']);
            $table->dropIndex(['customer_id', 'type', 'status']);
            $table->dropColumn('customer_id');
        });
    }
};
