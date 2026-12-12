<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Codes à 6 chiffres de l'espace client (phase 11, lot L2, L-01) : vérification de l'adresse
 * e-mail et réinitialisation du mot de passe. Seule l'empreinte du code est conservée ; un
 * code sert une fois (`used_at`), expire (`expires_at`) et n'accepte qu'un nombre limité
 * d'essais (`attempts`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_account_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 32);
            $table->string('code_hash', 64);
            $table->dateTime('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('used_at')->nullable();
            $table->timestamps();

            $table->index(['customer_account_id', 'purpose', 'used_at'], 'customer_account_codes_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_account_codes');
    }
};
