<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Frais du trajet d'un transfert (C5e, Q146) : dépense rattachée au transfert, plusieurs
 * par transfert (carburant, péage, convoyage, autre).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('transfer_id')->nullable()->after('maintenance_order_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transfer_id');
        });
    }
};
