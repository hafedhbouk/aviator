<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Import des clients existants (phase 7, K-06, D63) : un fichier (disque privé, SHA-256),
 * simulé puis importé par paquets ; une ligne de suivi par ligne du fichier, unique par
 * numéro de ligne, pour reprendre sans double import. Aucune valeur du fichier n'est
 * copiée dans ces tables : seulement le résultat et un message.
 *
 * Clients : `needs_completion` (importé sans pièce ni permis, ne peut pas louer, D40,
 * D63) et `import_row_id` (ligne d'origine).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_imports', function (Blueprint $table) {
            $table->id();
            $table->string('original_name', 255);
            $table->string('file_path', 255);
            $table->char('file_sha256', 64)->index();
            $table->string('status', 32);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->unsignedInteger('anomaly_count')->default(0);
            $table->unsignedInteger('incomplete_count')->default(0);
            $table->string('report_path', 255)->nullable();
            $table->dateTime('simulated_at')->nullable();
            $table->dateTime('imported_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('customer_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_import_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('outcome', 32);
            $table->string('message', 500)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['customer_import_id', 'row_number']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('needs_completion')->default(false)->after('referrer_customer_id');
            $table->foreignId('import_row_id')->nullable()->after('needs_completion')
                ->constrained('customer_import_rows')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('import_row_id');
            $table->dropColumn('needs_completion');
        });

        Schema::dropIfExists('customer_import_rows');
        Schema::dropIfExists('customer_imports');
    }
};
