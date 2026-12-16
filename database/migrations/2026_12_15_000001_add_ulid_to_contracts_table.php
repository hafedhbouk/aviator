<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Identifiant public non devinable du contrat (D110, lot L10) : adresse des documents de
 * l'espace client (`/compte/locations/{ulid}/…`), jamais l'identifiant ni le numéro. Les
 * contrats existants reçoivent le leur ici ; les suivants à la création (HasUlids).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contracts', function (Blueprint $table): void {
            $table->char('ulid', 26)->nullable()->after('id');
        });

        DB::table('contracts')->whereNull('ulid')->orderBy('id')->select('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('contracts')->where('id', $row->id)->update(['ulid' => strtolower((string) Str::ulid())]);
            }
        });

        Schema::table('contracts', function (Blueprint $table): void {
            $table->unique('ulid');
        });
    }

    public function down(): void
    {
        Schema::table('contracts', function (Blueprint $table): void {
            $table->dropUnique(['ulid']);
            $table->dropColumn('ulid');
        });
    }
};
