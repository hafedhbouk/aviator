<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messages et réclamations de l'espace client (L-18, lot L13 de la phase 11) : un fil par
 * demande (question, réclamation, modification d'une réservation), avec les réponses de
 * l'agence et du client. Chaque demande alimente le CRM : une interaction (K-14) et, pour une
 * réclamation, une réclamation suivie (K-15). L'interaction d'un message en ligne n'a pas
 * d'auteur utilisateur : `customer_interactions.user_id` devient facultatif.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_messages', function (Blueprint $table): void {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_account_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->string('type', 16);
            $table->foreignId('contract_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('subject', 120);
            $table->string('status', 16)->default('sent');
            $table->foreignId('interaction_id')->nullable()->constrained('customer_interactions')->restrictOnDelete();
            $table->foreignId('complaint_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('last_reply_at')->nullable();
            $table->dateTime('customer_read_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'updated_at']);
            $table->index(['agency_id', 'status']);
        });

        Schema::create('customer_message_replies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['customer_message_id', 'id']);
        });

        Schema::table('customer_interactions', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_message_replies');
        Schema::dropIfExists('customer_messages');

        Schema::table('customer_interactions', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable(false)->change();
        });
    }
};
