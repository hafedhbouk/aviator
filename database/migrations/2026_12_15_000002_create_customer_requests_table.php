<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demandes de l'espace client transmises à l'agence (plan de la phase 11 §3, D116) :
 * prolongation (lot L11), puis modification et annulation hors délai (lot L9). Traitées
 * par l'agence du document (`agency_id`, RG-13) ; jamais supprimées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('customer_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 16);
            $table->json('payload');
            $table->string('status', 16)->default('open');
            $table->foreignId('handled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->string('refusal_reason', 1000)->nullable();
            $table->timestamps();

            $table->index(['agency_id', 'status']);
            $table->index(['contract_id', 'type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_requests');
    }
};
