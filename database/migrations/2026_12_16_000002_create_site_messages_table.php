<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messages des visiteurs du site public (avenant D122, D128, lot S5) : enregistrés à part,
 * sans fiche client, pour l'agence choisie ; supprimés après online.site_message_months (Q124).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 20)->nullable();
            $table->string('email', 190)->nullable();
            $table->text('body');
            $table->dateTime('handled_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['agency_id', 'handled_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_messages');
    }
};
