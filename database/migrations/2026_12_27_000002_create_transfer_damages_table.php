<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dommages d'un transfert (C5d, Q153, Q154) : état de départ (repris du dernier état des lieux
 * de retour, confirmé ou complété) et dommages nouveaux constatés à l'arrivée. Relevés sans
 * schéma : zone, description, gravité.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_damages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained()->restrictOnDelete();
            $table->string('stage', 16);
            $table->string('zone', 32);
            $table->string('description', 255);
            $table->string('severity', 16);
            $table->boolean('is_new')->default(true);
            $table->foreignId('carried_from_id')->nullable()->constrained('inspection_damages')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['transfer_id', 'stage']);
        });

        Schema::table('incidents', function (Blueprint $table) {
            $table->foreignId('transfer_id')->nullable()->after('damage_file_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transfer_id');
        });

        Schema::dropIfExists('transfer_damages');
    }
};
