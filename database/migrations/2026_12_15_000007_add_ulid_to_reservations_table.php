<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Identifiant public non devinable d'une réservation (D110, lot L9 de la phase 11) : adresse de
 * sa modification et de son annulation dans l'espace client (`/compte/reservations/{ulid}/…`), jamais le numéro.
 * Écrit une fois, ici pour les réservations existantes, à la création ensuite (HasUlids).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->char('ulid', 26)->nullable()->after('id');
        });

        DB::table('reservations')->whereNull('ulid')->orderBy('id')->select('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('reservations')->where('id', $row->id)->update(['ulid' => strtolower((string) Str::ulid())]);
            }
        });

        Schema::table('reservations', function (Blueprint $table): void {
            $table->unique('ulid');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropUnique(['ulid']);
            $table->dropColumn('ulid');
        });
    }
};
