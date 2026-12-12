<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comptes de l'espace client (lot 2, phase 11, lot L1, D109) : authentification séparée de
 * celle des utilisateurs du back-office (§6.2 du cahier).
 *
 * - `ulid` : identifiant public, seul utilisé dans les adresses (D110) ;
 * - `customer_id` : fiche client rattachée (1 pour 1) ; vide tant que le compte n'est pas
 *   rattaché à une fiche, puis rempli à la vérification (L-02, D112) ou à la première
 *   réservation ;
 * - `email` : inscription par e-mail (vérifiée, `email_verified_at`) ; `phone` : inscription
 *   par téléphone, sans vérification possible faute de SMS (D113) ;
 * - `link_*` : demande de rattachement à une fiche existante (L-02, lot L3), l'empreinte
 *   (index aveugle, D8) du numéro saisi, jamais le numéro lui-même ;
 * - consentements datés : conditions (`terms_accepted_at`), messages commerciaux (K-07).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_accounts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('customer_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('name', 190);
            $table->string('email', 190)->nullable()->unique();
            $table->dateTime('email_verified_at')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->string('status', 16)->default('active');
            $table->string('link_status', 16)->default('none');
            $table->string('link_document_hash', 64)->nullable();
            $table->dateTime('terms_accepted_at')->nullable();
            $table->dateTime('marketing_consent_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->dateTime('deletion_requested_at')->nullable();
            $table->timestamps();

            $table->index(['link_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_accounts');
    }
};
