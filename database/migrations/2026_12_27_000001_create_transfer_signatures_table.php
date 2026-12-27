<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Signatures d'un transfert (C5c, Q151, Q152) : l'agent et le convoyeur, au départ et à
 * l'arrivée ; image réencodée sur le disque privé, ou motif de l'absence.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained()->restrictOnDelete();
            $table->string('stage', 16);
            $table->string('role', 16);
            $table->string('signer_name', 120);
            $table->string('path')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->string('missing_reason', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['transfer_id', 'stage', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_signatures');
    }
};
