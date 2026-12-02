<?php

declare(strict_types=1);

namespace App\Filament\Resources\Contracts;

use App\Enums\ApprovalStatus;
use App\Enums\ContractStatus;
use App\Enums\InspectionType;
use App\Models\Contract;
use App\Models\Deposit;

/**
 * Barre des 7 étapes du contrat (BO-Contrat-Wizard : Client · Conducteurs · Véhicule ·
 * Tarif et options · Caution · Récapitulatif · État des lieux et signature), lue dans
 * l'état du contrat en brouillon. Chaque étape renvoie à l'action existante de la fiche ;
 * le parcours n'est pas modifié (décision C15). Aucune règle ici : l'aptitude au départ
 * reste contrôlée par le domaine (StartRental) à la validation de l'état des lieux.
 */
final class ContractProgress
{
    /**
     * @return list<array{label: string, state: string, hint: string}>
     */
    public static function steps(Contract $contract): array
    {
        $drivers = $contract->drivers()->get();
        $primary = $contract->drivers()->wherePivot('is_primary', true)->exists();
        $discount = $contract->discountApproval;
        $override = $contract->overrideApproval;
        $deposit = Deposit::query()->where('contract_id', $contract->id)->exists();
        $departure = $contract->inspections()->where('type', InspectionType::Departure->value)->first();

        $steps = [
            ['Client', $override === null || $override->status === ApprovalStatus::Approved, $override !== null && $override->status === ApprovalStatus::Pending
                ? 'Dérogation à la liste noire en attente du super admin' : $contract->customer->displayName()],
            ['Conducteurs', $primary, $primary ? $drivers->count().' conducteur'.($drivers->count() > 1 ? 's' : '') : 'Ajoutez le conducteur principal (« Ajouter un conducteur »)'],
            ['Véhicule', true, $contract->vehicle->label()],
            ['Tarif et options', $discount === null || $discount->status === ApprovalStatus::Approved, $discount !== null && $discount->status === ApprovalStatus::Pending
                ? 'Remise en attente d’approbation du super admin (RG-10)' : 'Grille appliquée ; taxes calculées à la facture'],
            ['Caution', $deposit, $deposit ? 'Caution reçue' : 'Recevez la caution (« Recevoir la caution »)'],
            ['Récapitulatif', true, 'Contrat et conditions générales en PDF (« Imprimer »)'],
            ['État des lieux et signature', $departure?->validated_at !== null, $departure?->validated_at !== null
                ? 'Départ validé' : 'Ouvrez l’état des lieux de départ sur la tablette'],
        ];

        $current = null;
        $result = [];

        foreach ($steps as $index => [$label, $done, $hint]) {
            if ($contract->status !== ContractStatus::Draft || $done) {
                $state = 'done';
            } else {
                // Première étape incomplète : en cours ; les suivantes incomplètes : à venir.
                $state = $current === null ? 'current' : 'todo';
                $current ??= $index;
            }

            $result[] = ['label' => ($index + 1).'. '.$label, 'state' => $state, 'hint' => $hint];
        }

        return $result;
    }
}
