<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Check-list mécanique de l'état des lieux de retour (avenant « Évolutions du parc », lot E3b,
 * Q133) : un résultat par point contrôlé. Le libellé du point est recopié : une liste
 * modifiée plus tard ne change pas les contrôles passés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->string('point', 80);
            $table->string('result', 16);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['inspection_id', 'point']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_checks');
    }
};
