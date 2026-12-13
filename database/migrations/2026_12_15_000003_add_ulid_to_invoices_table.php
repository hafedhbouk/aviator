<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Identifiant public non devinable de la facture (D110, lot L12) : adresse de son PDF dans
 * l'espace client (`/compte/factures/{ulid}/pdf`), jamais l'identifiant ni le numéro.
 * Colonne technique hors du verrou des factures validées (RG-06) : écrite une fois, ici pour
 * les factures existantes, à la création ensuite (HasUlids). Aucune donnée fiscale ne change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->char('ulid', 26)->nullable()->after('id');
        });

        DB::table('invoices')->whereNull('ulid')->orderBy('id')->select('id')->chunkById(500, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('invoices')->where('id', $row->id)->update(['ulid' => strtolower((string) Str::ulid())]);
            }
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->unique('ulid');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropUnique(['ulid']);
            $table->dropColumn('ulid');
        });
    }
};
