<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Créances reprises de l'ancien système (phase 10, lot L4, D100, Q110) : factures d'origine
 * non soldées à la bascule, **jamais des factures de l'application** (ni série `AVI-`, ni
 * journal des ventes). Montants en DECIMAL(15,3).
 *
 * - `legacy_receivables` : client, agence, numéro et date d'origine, montant de la facture
 *   d'origine et reste dû à la bascule, cumul encaissé tenu sous verrou ;
 * - `legacy_receivable_allocations` : imputation d'un encaissement sur une créance, ajout
 *   seul ; ne compte plus quand l'encaissement est annulé ;
 * - `legacy_receivable_reminders` : relances (E-08), ajout seul.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_receivables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->string('legacy_number', 64)->unique();
            $table->date('legacy_date');
            $table->date('due_on')->nullable();
            $table->decimal('invoice_amount', 15, 3);
            $table->decimal('amount_due', 15, 3);
            $table->decimal('amount_paid', 15, 3)->default(0);
            $table->string('comment', 500)->nullable();
            $table->foreignId('migration_run_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['agency_id', 'customer_id']);
        });

        Schema::create('legacy_receivable_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('legacy_receivable_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 3);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['legacy_receivable_id', 'payment_id'], 'legacy_allocations_receivable_payment_index');
        });

        Schema::create('legacy_receivable_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('legacy_receivable_id')->constrained()->restrictOnDelete();
            $table->string('channel', 32);
            $table->dateTime('reminded_at');
            $table->text('outcome')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['legacy_receivable_id', 'reminded_at'], 'legacy_reminders_receivable_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_receivable_reminders');
        Schema::dropIfExists('legacy_receivable_allocations');
        Schema::dropIfExists('legacy_receivables');
    }
};
