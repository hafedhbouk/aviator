<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 9, lot L16 (D92) : adresse IP et appareil de chaque entrée du journal faite depuis
 * l'application (détail de BO-Audit). Vides pour la console, la file et les entrées antérieures.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable()->after('batch_uuid');
            $table->string('device', 120)->nullable()->after('ip_address');
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropColumn(['ip_address', 'device']);
        });
    }
};
