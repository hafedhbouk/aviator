<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Module G (phase 8) : entretiens préventifs (G-01), ordres de réparation et contrôles
 * techniques (G-02, G-03), sinistres (G-06), mises à l'écart manuelles (G-07).
 * Documents d'agence (RG-13) ; aucune suppression : annulation motivée.
 * Plan : docs/plans/phase_8.md §3, décisions D69, D70, D76, D77.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->string('label', 120);
            $table->unsignedInteger('interval_km')->nullable();
            $table->unsignedSmallInteger('interval_months')->nullable();
            $table->date('last_done_on')->nullable();
            $table->unsignedInteger('last_done_mileage')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'active']);
        });

        Schema::create('maintenance_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->string('type', 16);
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('maintenance_plan_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('planned_start_at');
            $table->dateTime('planned_end_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->unsignedInteger('ended_mileage')->nullable();
            $table->string('amount_kind', 16)->nullable();
            $table->decimal('amount', 15, 3)->nullable();
            $table->date('charge_month')->nullable();
            $table->string('file_path')->nullable();
            $table->string('status', 16)->default('planned');
            $table->text('description');
            $table->string('cancellation_reason', 500)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'status']);
            $table->index(['agency_id', 'status']);
        });

        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('damage_file_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->string('location', 255)->nullable();
            $table->text('description');
            $table->text('third_party')->nullable();
            $table->foreignId('insurer_supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            $table->string('report_reference', 64)->nullable();
            $table->string('report_file_path')->nullable();
            $table->decimal('estimated_amount', 15, 3)->nullable();
            $table->decimal('indemnified_amount', 15, 3)->nullable();
            $table->string('status', 16)->default('open');
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'occurred_at']);
            $table->index(['agency_id', 'status']);
        });

        Schema::create('vehicle_unavailabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('agency_id')->constrained()->restrictOnDelete();
            $table->string('reason', 32);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_unavailabilities');
        Schema::dropIfExists('incidents');
        Schema::dropIfExists('maintenance_orders');
        Schema::dropIfExists('maintenance_plans');
    }
};
