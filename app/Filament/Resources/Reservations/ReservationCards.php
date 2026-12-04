<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reservations;

use App\Domain\Fleet\DepartureGuard;
use App\Enums\ReservationStatus;
use App\Models\Contract;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Ui\Format;
use Spatie\Activitylog\Models\Activity;

/**
 * Lecture des cartes de la fiche de réservation (BO-Resa-Detail) : véhicule et documents au
 * départ (DepartureGuard), client, historique tiré du journal d'audit (J-05). Aucun calcul :
 * l'estimation affichée est le devis figé.
 */
final class ReservationCards
{
    public function __construct(public readonly Reservation $reservation) {}

    /** Documents du véhicule valides à la date de départ (null : aucun véhicule affecté). */
    public function documentsValid(): ?bool
    {
        $vehicle = $this->reservation->vehicle;

        return $vehicle === null ? null : app(DepartureGuard::class)->missingOn($vehicle, $this->reservation->starts_at) === [];
    }

    /** Nombre de contrats du client (toutes agences : simple compteur, sans détail). */
    public function rentals(): int
    {
        return Contract::query()->withoutGlobalScopes()->where('customer_id', $this->reservation->customer_id)->count();
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->reservation->customer->displayName())) ?: [];

        return mb_strtoupper(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 2))));
    }

    /**
     * Historique (x-av.timeline) : création, changements de statut, de dates et de véhicule,
     * lus dans le journal d'audit de la réservation.
     *
     * @return list<array{title: string, meta: string, state: string}>
     */
    public function history(): array
    {
        $items = [];
        $activities = Activity::query()->with('causer')
            ->where('subject_type', $this->reservation->getMorphClass())
            ->where('subject_id', $this->reservation->getKey())
            ->orderBy('id')->get();

        foreach ($activities as $activity) {
            $attributes = (array) $activity->properties->get('attributes', []);
            $titles = [];

            if ($activity->event === 'created') {
                $status = ReservationStatus::tryFrom((string) ($attributes['status'] ?? ''));
                $titles[] = 'Créée'.($status === null ? '' : ' ('.mb_strtolower($status->label()).')');
            } else {
                if (array_key_exists('status', $attributes) && ($status = ReservationStatus::tryFrom((string) $attributes['status'])) !== null) {
                    $titles[] = $status->label();
                }
                if (array_key_exists('starts_at', $attributes) || array_key_exists('ends_at', $attributes)) {
                    $titles[] = 'Dates modifiées';
                }
                if (array_key_exists('vehicle_id', $attributes)) {
                    $titles[] = $attributes['vehicle_id'] === null ? 'Véhicule retiré' : 'Véhicule affecté';
                }
            }

            if ($titles === []) {
                continue;
            }

            $causer = $activity->causer instanceof User ? $activity->causer->name : 'système';
            $items[] = [
                'title' => implode(' · ', $titles),
                'meta' => Format::dateTime($activity->created_at).' · '.$causer,
                'state' => 'done',
            ];
        }

        return $items;
    }
}
