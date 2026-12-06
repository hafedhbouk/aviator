<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Exports pour l'expert-comptable (module H, phase 8) : périodes mensuelles (RG-12, H-06,
 * D73) et fichiers générés, conservés en versions avec leur empreinte (E20, D74).
 * Une période close bloque toute écriture datée de son mois (ClosedPeriodGuard).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_periods', function (Blueprint $table) {
            $table->id();
            $table->date('month')->unique();
            $table->string('status', 16)->default('open');
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reopened_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reopen_reason', 500)->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('export_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('export_period_id')->constrained()->restrictOnDelete();
            $table->string('journal', 32);
            $table->foreignId('agency_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('format', 8);
            $table->unsignedInteger('version');
            $table->string('path');
            $table->char('sha256', 64);
            $table->unsignedInteger('rows_count');
            $table->boolean('is_closing_reference')->default(false);
            $table->foreignId('generated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('generated_at');
            $table->timestamps();

            $table->index(['export_period_id', 'journal', 'agency_id', 'format']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_files');
        Schema::dropIfExists('export_periods');
    }
};
