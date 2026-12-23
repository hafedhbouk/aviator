<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Amendes (avenant « Évolutions du parc », lot E6) : avis de contravention saisi avec sa
 * pièce, contrat retrouvé d'après la date et l'heure, agence concernée, décision et suivi
 * jusqu'au paiement. Aucune refacturation au client (Q135, bloquante).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fines', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 32)->unique();
            $table->string('notice_number', 64)->unique();
            $table->string('authority', 120);
            $table->string('nature', 120);
            $table->dateTime('offence_at');
            $table->string('location', 255)->nullable();
            $table->foreignId('vehicle_id')->constrained();
            $table->string('plate_number', 32);
            $table->decimal('amount', 15, 3);
            $table->date('due_on');
            $table->string('file_path')->nullable();
            $table->foreignId('agency_id')->constrained();
            $table->foreignId('contract_id')->nullable()->constrained()->nullOnDelete();
            $table->string('match_state', 16);
            $table->string('status', 24);
            $table->string('decision_note', 500)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('paid_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'offence_at']);
            $table->index(['status', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fines');
    }
};
