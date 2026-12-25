<?php

declare(strict_types=1);

namespace App\Domain\Rental;

use App\Enums\InspectionType;
use App\Models\Contract;
use App\Models\Inspection;

/**
 * Départ contre retour d'un contrat (complément « Évolutions du parc », lot C2c) : kilométrage,
 * carburant et dommages relevés aux deux états des lieux, pour le bandeau de l'écran de
 * comparaison des photos et le dossier photo. Lecture seule ; une valeur non relevée reste nulle,
 * et l'écart n'est donné que si les deux valeurs existent.
 *
 * Dommages : ceux de chaque état des lieux ; au retour, « nouveaux » = marqués nouveaux à la
 * saisie (`is_new`), comme pour les frais du retour (ReturnCharges).
 */
final class InspectionDelta
{
    /**
     * @return array{
     *     mileage: array{departure: ?int, return: ?int, difference: ?int},
     *     fuel: array{departure: ?int, return: ?int, difference: ?int},
     *     damages: array{departure: ?int, return: ?int, new: ?int},
     * }
     */
    public function for(Contract $contract): array
    {
        $departure = $this->inspection($contract, InspectionType::Departure);
        $return = $this->inspection($contract, InspectionType::Return);

        return [
            'mileage' => $this->pair($departure?->mileage, $return?->mileage),
            'fuel' => $this->pair($departure?->fuel_eighths, $return?->fuel_eighths),
            'damages' => [
                'departure' => $this->count($departure, 'damages_count'),
                'return' => $this->count($return, 'damages_count'),
                'new' => $this->count($return, 'new_damages_count'),
            ],
        ];
    }

    /**
     * @return array{departure: ?int, return: ?int, difference: ?int}
     */
    private function pair(?int $departure, ?int $return): array
    {
        return [
            'departure' => $departure,
            'return' => $return,
            'difference' => $departure === null || $return === null ? null : $return - $departure,
        ];
    }

    private function count(?Inspection $inspection, string $column): ?int
    {
        return $inspection === null ? null : (int) $inspection->getAttribute($column);
    }

    private function inspection(Contract $contract, InspectionType $type): ?Inspection
    {
        return Inspection::query()->where('contract_id', $contract->id)->where('type', $type->value)
            ->withCount(['damages', 'damages as new_damages_count' => fn ($query) => $query->where('is_new', true)])
            ->first();
    }
}
