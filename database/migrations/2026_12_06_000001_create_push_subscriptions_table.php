<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Abonnements aux notifications push (J-12, D86) : table du paquet webpush (polymorphe :
 * utilisateurs, puis clients au lot 2), plus le libellé de l'appareil et la date du
 * dernier envoi réussi (appareils abonnés, J-13).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->morphs('subscribable', 'push_subscriptions_subscribable_morph_idx');
            // Adresse fournie par le service de push du navigateur ; ASCII, unique.
            $table->string('endpoint', 1024)->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('public_key')->nullable();
            $table->string('auth_token')->nullable();
            $table->string('content_encoding')->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
