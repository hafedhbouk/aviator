<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Parrainage (L-22, K-13, lot L18) :
 * - `referral_code` : code aléatoire du lien personnel du compte, sans donnée personnelle,
 *   créé à la première demande ;
 * - `referred_by_account_id` : compte dont le lien a mené à l'inscription ; reporté comme
 *   parrain (`customers.referrer_customer_id`) sur la fiche créée à la première réservation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_accounts', function (Blueprint $table): void {
            $table->string('referral_code', 16)->nullable()->unique()->after('link_document_hash');
            $table->foreignId('referred_by_account_id')->nullable()->after('referral_code')
                ->constrained('customer_accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_accounts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referred_by_account_id');
            $table->dropUnique(['referral_code']);
            $table->dropColumn('referral_code');
        });
    }
};
