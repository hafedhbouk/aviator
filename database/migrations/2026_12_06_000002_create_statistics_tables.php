<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 9, lot L1 : préférences de notification (J-13, D87), agrégat mensuel des
 * statistiques par véhicule (D79 à D82) et vérifications de la clôture mensuelle (D89).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Préférences push par type d'alerte (le centre de notifications reçoit toujours tout).
        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 64);
            $table->boolean('enabled');
            $table->timestamps();
            $table->unique(['user_id', 'type']);
        });

        // Agrégat reconstruit depuis les documents ; jamais une source (D79).
        Schema::create('kpi_monthly_vehicle', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agency_id')->constrained();
            $table->foreignId('vehicle_category_id')->nullable()->constrained();
            $table->date('month');
            // CA HT net des avoirs (D80).
            $table->decimal('revenue_excl_tax', 15, 3)->default(0);
            // Charges par nature, HT (D81).
            foreach (['leasing', 'credit_interest', 'maintenance', 'repair', 'insurance', 'road_tax', 'inspection', 'fuel', 'uninsured_claim', 'other', 'initial_payment', 'purchase'] as $nature) {
                $table->decimal('charge_'.$nature, 15, 3)->default(0);
            }
            // Jours et kilomètres (D82, D78).
            $table->unsignedSmallInteger('rented_days')->default(0);
            $table->unsignedSmallInteger('available_days')->default(0);
            $table->unsignedSmallInteger('immobilised_days')->default(0);
            $table->unsignedInteger('km_driven')->default(0);
            $table->unsignedSmallInteger('contracts_count')->default(0);
            $table->boolean('is_dirty')->default(true);
            $table->dateTime('computed_at')->nullable();
            $table->timestamps();

            $table->unique(['vehicle_id', 'month']);
            $table->index(['agency_id', 'month']);
            $table->index(['is_dirty', 'month']);
        });

        // Contrôles « À vérifier » cochés avant la clôture d'un mois (D89).
        Schema::create('closing_check_acknowledgements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('export_period_id')->constrained()->cascadeOnDelete();
            $table->string('check', 64);
            $table->foreignId('acknowledged_by')->constrained('users');
            $table->dateTime('acknowledged_at');
            $table->text('note')->nullable();
            $table->unique(['export_period_id', 'check']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closing_check_acknowledgements');
        Schema::dropIfExists('kpi_monthly_vehicle');
        Schema::dropIfExists('notification_preferences');
    }
};
