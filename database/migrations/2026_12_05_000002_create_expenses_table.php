<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Dépenses (G-04, RG-17, E18, phase 8) : source unique des charges d'un véhicule, avec
 * les échéances de financement (D67). TVA recopiée de la pièce du fournisseur (D68).
 * Un seul mois d'imputation ; une dépense par intervention et par document du véhicule
 * (clés uniques). Aucune suppression : annulation motivée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('nature', 32);
            $table->string('document_number', 64)->nullable();
            $table->date('spent_on');
            $table->decimal('amount_excl_tax', 15, 3);
            $table->decimal('tax_rate', 7, 4);
            $table->decimal('tax_amount', 15, 3);
            $table->decimal('amount_incl_tax', 15, 3);
            $table->foreignId('payment_method_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('charge_month');
            $table->string('file_path')->nullable();
            $table->string('description', 255)->nullable();
            $table->foreignId('maintenance_order_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_document_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('recorded');
            $table->string('cancellation_reason', 500)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'charge_month']);
            $table->index(['agency_id', 'charge_month']);
            $table->index(['supplier_id', 'document_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
