<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transferts entre agences (avenant « Évolutions du parc », lot E7, Q3, Q138, D147) : demande
 * de l'agence qui a besoin du véhicule, accord du super admin (approbation), départ et arrivée
 * avec kilométrage, carburant et photos, convoyeur, écart de kilométrage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfers', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('vehicle_id')->constrained();
            $table->foreignId('from_agency_id')->constrained('agencies');
            $table->foreignId('to_agency_id')->constrained('agencies');
            $table->string('status', 16);
            $table->string('reason', 500);
            $table->date('needed_on');
            $table->unsignedInteger('distance_km');
            $table->foreignId('approval_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('driver_kind', 16)->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->dateTime('planned_arrival_at')->nullable();
            $table->dateTime('departed_at')->nullable();
            $table->unsignedInteger('departure_mileage')->nullable();
            $table->unsignedTinyInteger('departure_fuel_eighths')->nullable();
            $table->foreignId('departed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('arrived_at')->nullable();
            $table->unsignedInteger('arrival_mileage')->nullable();
            $table->unsignedTinyInteger('arrival_fuel_eighths')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('mileage_gap_km')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['vehicle_id', 'status']);
            $table->index(['from_agency_id', 'status']);
            $table->index(['to_agency_id', 'status']);
        });

        Schema::create('transfer_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transfer_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 16);
            $table->string('path');
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['transfer_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_photos');
        Schema::dropIfExists('transfers');
    }
};
