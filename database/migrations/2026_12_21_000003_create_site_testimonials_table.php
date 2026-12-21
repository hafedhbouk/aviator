<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avis clients du site public (D134, lot R6) : saisis par le super admin, avec la date de
 * l'accord du client ; un avis sans accord ne se publie pas. Aucun avis n'est créé ici :
 * les exemples restent dans la base de démonstration (D138).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_testimonials', function (Blueprint $table): void {
            $table->id();
            $table->string('first_name', 40);
            $table->string('last_initial', 1)->nullable();
            $table->foreignId('agency_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('text');
            $table->date('reviewed_on');
            $table->string('source', 16);
            $table->date('consent_on')->nullable();
            $table->string('consent_note', 300)->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->index(['is_published', 'reviewed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_testimonials');
    }
};
