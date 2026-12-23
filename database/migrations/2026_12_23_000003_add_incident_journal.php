<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sinistre de bout en bout (avenant « Évolutions du parc », lot E5) : ordre de réparation
 * rattaché au sinistre, et journal daté des étapes (D142 : table à part, statuts du sinistre
 * inchangés).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_orders', function (Blueprint $table): void {
            $table->foreignId('incident_id')->nullable()->after('contract_id')->constrained()->nullOnDelete();
        });

        Schema::create('incident_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('incident_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            $table->date('occurred_on');
            $table->string('note', 500)->nullable();
            $table->string('file_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['incident_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_steps');

        Schema::table('maintenance_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('incident_id');
        });
    }
};
