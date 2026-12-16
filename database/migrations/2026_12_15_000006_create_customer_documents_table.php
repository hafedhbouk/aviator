<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pièces envoyées par le client depuis l'espace en ligne (L-04, D118, lot L5 de la phase 11) :
 * permis et pièce d'identité, photo recompressée ou PDF sur le disque privé. Liées à la fiche
 * (`customer_id`) et au compte qui les a envoyées ; vérifiées ou refusées par l'agence.
 * Aucune n'est reprise sur la fiche avant vérification. Conservation : Q20, Q118.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_documents', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->string('file_path');
            $table->string('status', 16)->default('sent');
            $table->date('valid_until')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_documents');
    }
};
