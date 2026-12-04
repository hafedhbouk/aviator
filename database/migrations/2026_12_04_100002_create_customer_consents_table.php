<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Consentement aux messages commerciaux (phase 7, K-07, D66) : un seul canal, la
 * notification push (lot 2). Ajout seul : la dernière entrée fait foi, avec sa date et
 * sa source (comptoir, import, espace client).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('channel', 16);
            $table->boolean('granted');
            $table->dateTime('recorded_at');
            $table->string('source', 32);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['customer_id', 'channel', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_consents');
    }
};
