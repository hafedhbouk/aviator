<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Facturation électronique, **structure seulement** (phase 6, lot L12, E13, référentiel
 * §7.4, Q16, Q84) : champs de suivi sur la facture (statut électronique, référence
 * unique, fichier signé, accusé de réception) et table des envois. Aucune transmission :
 * le fournisseur par défaut est « désactivé » ; le connecteur TEIF / TTN relève d'un
 * avenant séparé et remplira cette structure sans toucher à la facturation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('electronic_status', 32)->default('not_submitted')->after('issued_pdf_sha256');
            $table->string('electronic_reference', 128)->nullable()->after('electronic_status');
            $table->string('electronic_signed_file_path')->nullable()->after('electronic_reference');
            $table->char('electronic_signed_file_sha256', 64)->nullable()->after('electronic_signed_file_path');
            $table->dateTime('electronic_acknowledged_at')->nullable()->after('electronic_signed_file_sha256');
            $table->string('electronic_acknowledgement_path')->nullable()->after('electronic_acknowledged_at');
        });

        Schema::create('electronic_invoice_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->string('provider', 64);
            $table->string('status', 32);
            $table->string('external_reference', 128)->nullable();
            $table->string('request_file_path')->nullable();
            $table->char('request_file_sha256', 64)->nullable();
            $table->string('response_file_path')->nullable();
            $table->string('rejection_reason', 1000)->nullable();
            $table->dateTime('attempted_at');
            $table->dateTime('responded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['invoice_id', 'attempted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('electronic_invoice_submissions');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn([
                'electronic_status', 'electronic_reference', 'electronic_signed_file_path', 'electronic_signed_file_sha256',
                'electronic_acknowledged_at', 'electronic_acknowledgement_path',
            ]);
        });
    }
};
