<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Suppression de compte (L-05, D119, lot L17) : date à laquelle le super admin a effacé les
 * données du compte. La demande du client est dans `deletion_requested_at` (lot L1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_accounts', function (Blueprint $table): void {
            $table->dateTime('data_erased_at')->nullable()->after('deletion_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('customer_accounts', function (Blueprint $table): void {
            $table->dropColumn('data_erased_at');
        });
    }
};
