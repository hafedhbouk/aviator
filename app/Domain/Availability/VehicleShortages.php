<?php

declare(strict_types=1);

namespace App\Domain\Availability;

use App\Enums\ReservationStatus;
use App\Enums\TransferStatus;
use App\Enums\VehicleDocumentType;
use App\Models\Agency;
use App\Models\Reservation;
use App\Models\Transfer;
use App\Models\VehicleCategory;
use App\Settings\FleetSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Manque de véhicules au planning (complément « Évolutions du parc », lot C5a, Q145) : par
 * agence et par catégorie, les réservations confirmées sans véhicule qui partent dans l'horizon
 * réglé (7 jours par défaut) et qui n'ont plus de véhicule libre, avec les véhicules libres des
 * autres agences. Affichage seul : rien n'est envoyé, rien n'est réservé.
 *
 * - Pas de surréservation à la prise (Q36) : un manque apparaît après coup, quand un véhicule
 *   part en maintenance, en transfert ou devient indisponible. Décompte de ReservationHold :
 *   véhicules disponibles moins les autres réservations sans véhicule qui chevauchent.
 * - Véhicules proposés : de la même catégorie, libres sur toute la période de la réservation
 *   (AvailabilityQuery), dans une agence qui en garde au moins un libre pour ses propres
 *   réservations sans véhicule ; sans assurance valide au départ, ou déjà pris par un transfert
 *   ouvert, ils ne sont pas proposés (D149). Une visite technique échue est signalée.
 * - Le transfert lui-même reste soumis à tous les contrôles de RequestTransfer et DepartTransfer.
 * - Lecture seule, sans verrou ; aucune donnée client.
 */
final class VehicleShortages
{
    public function __construct(
        private readonly AvailabilityQuery $availability,
        private readonly ReservationHold $hold,
        private readonly FleetSettings $settings,
    ) {}

    /**
     * @param  Builder<Reservation>  $reservations  réservations dans la portée de l'utilisateur (AgencyScope) et les filtres de l'écran
     * @return list<VehicleShortage> les départs les plus proches d'abord
     */
    public function among(Builder $reservations, ?CarbonImmutable $now = null): array
    {
        $days = $this->settings->shortage_horizon_days;

        if ($days < 1) {
            return [];
        }

        $now ??= CarbonImmutable::now();
        $short = $reservations
            ->where('status', ReservationStatus::Confirmed->value)
            ->whereNull('vehicle_id')
            ->where('starts_at', '>=', $now)
            ->where('starts_at', '<', $now->addDays($days))
            ->orderBy('starts_at')->orderBy('id')
            ->get()
            ->filter(fn (Reservation $reservation): bool => $this->hold->freeUnitsFor($reservation) < 1)
            ->values();

        if ($short->isEmpty()) {
            return [];
        }

        $agencies = Agency::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
        $inTransfer = Transfer::query()->withoutGlobalScopes()
            ->whereIn('status', array_map(fn (TransferStatus $status): string => $status->value, array_filter(TransferStatus::cases(), fn (TransferStatus $status): bool => $status->isOpen())))
            ->pluck('vehicle_id')->map(fn (mixed $id): int => (int) $id)->all();

        return $short->map(fn (Reservation $reservation): VehicleShortage => new VehicleShortage(
            $reservation,
            $this->candidates($reservation, $agencies, $inTransfer),
        ))->all();
    }

    /**
     * @param  array<int, string>  $agencies
     * @param  list<int>  $inTransfer
     * @return list<array{vehicle_id: int, label: string, agency_id: int, agency_name: string, inspection_due: bool}>
     */
    private function candidates(Reservation $reservation, array $agencies, array $inTransfer): array
    {
        $category = VehicleCategory::query()->findOrFail($reservation->vehicle_category_id);
        $period = new Period($reservation->starts_at, $reservation->ends_at);
        $candidates = [];

        foreach ($agencies as $agencyId => $name) {
            if ($agencyId === $reservation->agency_id || $this->hold->freeUnits($category, $agencyId, $period) < 1) {
                continue;
            }

            foreach ($this->availability->vehicles($agencyId, $category->id, $period) as $vehicle) {
                if (in_array($vehicle['vehicle_id'], $inTransfer, true) || in_array(VehicleDocumentType::Insurance, $vehicle['missing_documents'], true)) {
                    continue;
                }

                $candidates[] = [
                    'vehicle_id' => $vehicle['vehicle_id'],
                    'label' => $vehicle['label'],
                    'agency_id' => $agencyId,
                    'agency_name' => $name,
                    'inspection_due' => in_array(VehicleDocumentType::TechnicalInspection, $vehicle['missing_documents'], true),
                ];
            }
        }

        return $candidates;
    }
}
