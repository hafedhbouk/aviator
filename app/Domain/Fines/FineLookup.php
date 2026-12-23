<?php

declare(strict_types=1);

namespace App\Domain\Fines;

use App\Enums\ContractStatus;
use App\Enums\FineMatchState;
use App\Models\Contract;
use App\Models\Vehicle;
use App\Settings\FleetSettings;
use Carbon\CarbonImmutable;

/**
 * Qui conduisait ? (avenant « Évolutions du parc », lot E6) : contrats du véhicule réellement
 * partis (départ enregistré, non annulés), pris du départ au retour réel — un contrat non
 * restitué court encore. Marge réglable autour de chaque départ et de chaque retour (Q136).
 *
 * - **Contrat trouvé** : un seul contrat couvre l'instant, à plus de la marge de ses bornes
 *   et de celles des autres contrats.
 * - **À vérifier** : l'instant tombe à moins de la marge d'un départ ou d'un retour (ou deux
 *   contrats le couvrent) ; aucun contrat retenu d'office, candidats proposés.
 * - **Hors location** : aucun contrat ; l'amende revient à l'agence qui détenait le véhicule,
 *   celle du retour du dernier contrat restitué avant l'infraction, sinon l'agence du véhicule.
 *
 * Agence de l'amende : celle du contrat trouvé ; à vérifier, celle du premier candidat qui
 * couvre l'instant, sinon du plus proche.
 */
final class FineLookup
{
    public function __construct(private readonly FleetSettings $settings) {}

    public function find(Vehicle $vehicle, CarbonImmutable $offenceAt, ?CarbonImmutable $now = null): FineMatch
    {
        $now ??= CarbonImmutable::now();
        $margin = max(0, $this->settings->fines_margin_hours) * 3600;
        $from = $offenceAt->subSeconds($margin);
        $to = $offenceAt->addSeconds($margin);

        $contracts = Contract::query()->withoutGlobalScopes()
            ->where('vehicle_id', $vehicle->id)
            ->whereNotNull('departed_at')
            ->where('status', '!=', ContractStatus::Cancelled->value)
            ->where('departed_at', '<=', $to)
            ->where(fn ($query) => $query->whereNull('returned_at')->orWhere('returned_at', '>=', $from))
            ->orderBy('departed_at')->orderBy('id')
            ->get()->all();

        $covering = [];
        $near = false;

        foreach ($contracts as $contract) {
            $departed = $contract->departed_at;
            $returned = $contract->returned_at ?? $now;

            if ($departed === null) {
                continue;
            }

            if (! $offenceAt->lessThan($departed) && ! $offenceAt->greaterThan($returned)) {
                $covering[] = $contract;
            }

            if (abs($offenceAt->getTimestamp() - $departed->getTimestamp()) <= $margin
                || ($contract->returned_at !== null && abs($offenceAt->getTimestamp() - $contract->returned_at->getTimestamp()) <= $margin)) {
                $near = true;
            }
        }

        if (count($covering) === 1 && ! $near) {
            return new FineMatch(FineMatchState::Found, $covering[0], $covering, $covering[0]->agency_id);
        }

        if ($contracts !== []) {
            $first = $covering[0] ?? $contracts[0];

            return new FineMatch(FineMatchState::ToCheck, null, $contracts, $first->agency_id);
        }

        return new FineMatch(FineMatchState::OutOfRental, null, [], $this->holdingAgency($vehicle, $offenceAt));
    }

    private function holdingAgency(Vehicle $vehicle, CarbonImmutable $offenceAt): int
    {
        $last = Contract::query()->withoutGlobalScopes()
            ->where('vehicle_id', $vehicle->id)
            ->whereNotNull('returned_at')
            ->where('returned_at', '<=', $offenceAt)
            ->orderByDesc('returned_at')
            ->first();

        return $last !== null ? $last->return_agency_id : $vehicle->agency_id;
    }
}
