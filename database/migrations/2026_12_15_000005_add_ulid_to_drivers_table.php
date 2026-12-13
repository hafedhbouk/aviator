<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Identifiant public non devinable d'un conducteur (D110, lot L4 de la phase 11) : adresse de
 * sa modification dans l'espace client (`/compte/conducteurs/{ulid}`), jamais l'identifiant.
 * Écrit une fois, ici pour les conducteurs existants, à la création ensuite (HasUlids).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drivers', function (Blueprint $table): void {
            $table->char('ulid', 26)->nullable()->after('id');
        });

        DB::table('drivers')->whereNull('ulid')->orderBy('id')->select('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('drivers')->where('id', $row->id)->update(['ulid' => strtolower((string) Str::ulid())]);
            }
        });

        Schema::table('drivers', function (Blueprint $table): void {
            $table->unique('ulid');
        });
    }

    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table): void {
            $table->dropUnique(['ulid']);
            $table->dropColumn('ulid');
        });
    }
};
