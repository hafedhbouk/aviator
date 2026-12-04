<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C36 (décision de Hafedh, 04/12/2026) : la position sur le schéma devient facultative
 * pour les zones sans forme sur le schéma (jantes et pneus, intérieur).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_damages', function (Blueprint $table) {
            $table->decimal('x', 5, 2)->nullable()->change();
            $table->decimal('y', 5, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('inspection_damages', function (Blueprint $table) {
            $table->decimal('x', 5, 2)->nullable(false)->change();
            $table->decimal('y', 5, 2)->nullable(false)->change();
        });
    }
};
