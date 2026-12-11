<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reprise des données de l'ancien système (phase 10, D95) : un lot par fichier et par
 * type, une ligne par ligne traitée. `imported_key` (type et référence d'origine) n'est
 * rempli que pour une ligne importée : son index unique interdit en base d'importer deux
 * fois le même objet, quels que soient le fichier et le moment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('migration_runs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->string('original_name', 200);
            $table->string('file_path');
            $table->char('file_sha256', 64);
            $table->string('status', 16);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('ready_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('rejected_count')->default(0);
            $table->string('report_path')->nullable();
            $table->dateTime('simulated_at')->nullable();
            $table->dateTime('imported_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->index('file_sha256');
        });

        Schema::create('migration_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('migration_run_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('legacy_reference', 64)->nullable();
            $table->string('imported_key', 100)->nullable();
            $table->string('outcome', 16);
            $table->string('message', 500)->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamps();

            $table->unique(['migration_run_id', 'row_number']);
            $table->unique('imported_key');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('migration_rows');
        Schema::dropIfExists('migration_runs');
    }
};
