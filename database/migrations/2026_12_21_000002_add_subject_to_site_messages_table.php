<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sujet du message d'un visiteur (lot R5) : location, longue durée, autre… (App\Enums\ContactSubject).
 * Vide pour les messages reçus avant ce lot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_messages', function (Blueprint $table): void {
            $table->string('subject', 16)->nullable()->after('agency_id');
        });
    }

    public function down(): void
    {
        Schema::table('site_messages', function (Blueprint $table): void {
            $table->dropColumn('subject');
        });
    }
};
