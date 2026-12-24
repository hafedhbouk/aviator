<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Health;

use App\Enums\VehicleDocumentType;
use App\Enums\VehicleHealthLevel;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;

/**
 * Santé d'un véhicule à une date (lot E3), produite par VehicleHealth ; lue telle quelle par
 * l'onglet « Santé » de la fiche et la liste « Santé du parc ». Aucun calcul dans les vues.
 */
final readonly class HealthReport
{
    /**
     * @param  list<HealthPoint>  $deadlines  assurance, visite, vignette, financement
     * @param  list<VehicleDocumentType>  $missingForDeparture  documents qui empêchent le départ aujourd'hui
     * @param  list<HealthPoint>  $maintenance  plans d'entretien actifs
     * @param  list<array{month: CarbonImmutable, km: int}>  $monthlyKm  12 derniers mois, du plus ancien au plus récent
     * @param  list<HealthPoint>  $other  immobilisation en cours, sinistres et dommages ouverts
     * @param  list<HealthPoint>  $mechanical  check-list du dernier retour validé (lot E3b)
     */
    public function __construct(
        public Vehicle $vehicle,
        public array $deadlines,
        public array $missingForDeparture,
        public array $maintenance,
        public int $kmLast12Months,
        public array $monthlyKm,
        public string $immobilisedDays12Months,
        public array $other,
        public array $mechanical = [],
        public ?string $mechanicalSource = null,
    ) {}

    /**
     * Points à signaler (hors « bon état »), du plus grave au moins grave, puis par échéance.
     *
     * @return list<HealthPoint>
     */
    public function alerts(): array
    {
        $alerts = array_values(array_filter(
            [...$this->departurePoints(), ...$this->deadlines, ...$this->maintenance, ...$this->mechanical, ...$this->other],
            fn (HealthPoint $point): bool => $point->level !== VehicleHealthLevel::Good,
        ));

        usort($alerts, fn (HealthPoint $a, HealthPoint $b): int => $a->urgencyKey() <=> $b->urgencyKey());

        return $alerts;
    }

    public function level(): VehicleHealthLevel
    {
        return VehicleHealthLevel::worst(...array_map(fn (HealthPoint $point): VehicleHealthLevel => $point->level, $this->alerts()));
    }

    /** Point le plus urgent, pour la colonne « Prochaine échéance » de la liste. */
    public function mostUrgent(): ?HealthPoint
    {
        return $this->alerts()[0] ?? $this->nextDue();
    }

    /**
     * Clé de tri de la liste « Santé du parc » : le plus grave d'abord, puis l'échéance la plus proche.
     *
     * @return array{0: int, 1: string}
     */
    public function urgencyKey(): array
    {
        return [-$this->level()->rank(), $this->mostUrgent()?->urgencyKey()[1] ?? '9999-12-31'];
    }

    public function canDepart(): bool
    {
        return $this->missingForDeparture === [];
    }

    /**
     * @return list<HealthPoint>
     */
    private function departurePoints(): array
    {
        if ($this->canDepart()) {
            return [];
        }

        $documents = implode(', ', array_map(fn (VehicleDocumentType $type): string => mb_strtolower($type->label()), $this->missingForDeparture));

        return [new HealthPoint('Départ en location', VehicleHealthLevel::Action, 'Bloqué', "bloqué ({$documents} non valide)")];
    }

    /** Prochaine échéance datée, quand rien n'est à signaler. */
    private function nextDue(): ?HealthPoint
    {
        $dated = array_values(array_filter([...$this->deadlines, ...$this->maintenance], fn (HealthPoint $point): bool => $point->dueOn !== null));
        usort($dated, fn (HealthPoint $a, HealthPoint $b): int => $a->dueOn <=> $b->dueOn);

        return $dated[0] ?? null;
    }
}
