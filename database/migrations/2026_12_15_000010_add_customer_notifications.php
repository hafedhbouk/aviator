<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications au client (L-20, D120, lot L15 de la phase 11) :
 * - `customer_accounts.notification_preferences` : événements réglables coupés par le client
 *   (liste JSON des types désactivés ; vide : tout activé) ;
 * - `customer_reminders` : rappels déjà envoyés (veille du départ, veille du retour), un par
 *   document et par compte : la tâche planifiée peut repasser sans doublon.
 * Les appareils sont dans `push_subscriptions` (polymorphe, phase 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_accounts', function (Blueprint $table): void {
            $table->json('notification_preferences')->nullable();
        });

        Schema::create('customer_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedBigInteger('subject_id');
            $table->dateTime('sent_at');

            $table->unique(['kind', 'subject_id', 'customer_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_reminders');

        Schema::table('customer_accounts', function (Blueprint $table): void {
            $table->dropColumn('notification_preferences');
        });
    }
};
