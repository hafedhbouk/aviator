<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Rentals;

use App\Domain\Availability\BlockRegistry;
use App\Domain\Availability\Period;
use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\Notifications\CustomerRequestAlert;
use App\Domain\Setup\CategoryRules;
use App\Enums\ContractStatus;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Models\Contract;
use App\Models\CustomerAccount;
use App\Models\CustomerRequest;
use App\Models\VehicleCategory;
use App\Notifications\Client\ReservationUpdateNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Demande de prolongation depuis l'espace client (L-15, D116) : toujours une demande à
 * l'agence, jamais une prolongation directe.
 *
 * - Contrat en cours de la fiche du compte (CustomerPortal::owned, RG-19), adressé par son ULID.
 * - Nouvelles dates proposées : retour actuel + `DAYS` jours, même heure ; aucune si le
 *   retour prévu est dépassé (le client s'adresse à l'agence). Disponibilité du
 *   véhicule lue tout de suite, sans verrou (BlockRegistry::isFree, délai de préparation
 *   compris) : une date indisponible ne s'envoie pas.
 * - Une seule demande ouverte par contrat. L'agence décide par l'action de prolongation du
 *   comptoir (ReviewCustomerRequest → ExtendContract), qui recalcule le prix et contrôle de
 *   nouveau la disponibilité sous verrou.
 */
final class ExtensionRequests
{
    /** Jours ajoutés proposés au client. */
    public const DAYS = [1, 2, 3, 7];

    public const VALUE_FORMAT = 'Y-m-d\TH:i';

    public function __construct(
        private readonly CustomerPortal $portal,
        private readonly BlockRegistry $blocks,
        private readonly CustomerRequestAlert $alert,
    ) {}

    public function form(string $publicId): ?ExtensionForm
    {
        $contract = $this->activeContract($publicId);

        if ($contract === null) {
            return null;
        }

        $buffer = CategoryRules::for(VehicleCategory::query()->findOrFail($contract->vehicle_category_id))->preparationBufferMinutes;
        $start = $contract->departed_at !== null && $contract->departed_at->lessThan($contract->starts_at) ? $contract->departed_at : $contract->starts_at;
        $choices = [];

        $now = CarbonImmutable::now();

        foreach (self::DAYS as $days) {
            $endsAt = $contract->ends_at->addDays($days);

            // Retour prévu dépassé : aucune date proposée, le client s'adresse à l'agence.
            if ($contract->ends_at->lessThanOrEqualTo($now)) {
                break;
            }
            $choices[] = new ExtensionChoice(
                endsAt: $endsAt,
                addedDays: $days,
                available: $this->blocks->isFree($contract->vehicle_id, new Period($start, $endsAt), $contract, $buffer),
                value: $endsAt->format(self::VALUE_FORMAT),
            );
        }

        $vehicle = $contract->vehicle;

        return new ExtensionForm(
            publicId: $contract->ulid,
            number: $contract->number,
            vehicle: $vehicle === null ? 'Véhicule' : trim("{$vehicle->brand} {$vehicle->model}"),
            currentEndsAt: $contract->ends_at,
            choices: $choices,
            pendingEndsAt: self::openRequest($contract)?->requestedEndsAt(),
        );
    }

    /**
     * @throws ValidationException date non proposée, véhicule indisponible ou demande déjà ouverte
     */
    public function request(CustomerAccount $account, string $publicId, ?string $value): CustomerRequest
    {
        $form = $this->form($publicId);
        $choice = $form?->choice($value);

        if ($form === null) {
            throw ValidationException::withMessages(['retour' => 'Cette location ne peut plus être prolongée en ligne.']);
        }

        if ($form->pendingEndsAt !== null) {
            throw ValidationException::withMessages(['retour' => 'Une demande de prolongation est déjà en cours pour cette location.']);
        }

        if ($form->choices === []) {
            throw ValidationException::withMessages(['retour' => 'Retour prévu dépassé : la location ne se prolonge plus en ligne, appelez l\'agence.']);
        }

        if ($choice === null) {
            throw ValidationException::withMessages(['retour' => 'Choisissez une nouvelle date de retour.']);
        }

        if (! $choice->available) {
            throw ValidationException::withMessages(['retour' => 'Le véhicule est déjà réservé à cette date : choisissez une date plus proche ou contactez l\'agence.']);
        }

        $request = DB::transaction(function () use ($account, $form, $choice): CustomerRequest {
            // Ligne du contrat verrouillée : deux envois simultanés ne créent qu'une demande.
            $contract = Contract::query()->withoutGlobalScopes()->lockForUpdate()->where('ulid', $form->publicId)->firstOrFail();

            if (self::openRequest($contract) !== null) {
                throw ValidationException::withMessages(['retour' => 'Une demande de prolongation est déjà en cours pour cette location.']);
            }

            return CustomerRequest::query()->create([
                'customer_account_id' => $account->id,
                'agency_id' => $contract->agency_id,
                'contract_id' => $contract->id,
                'type' => CustomerRequestType::Extension,
                'payload' => [
                    'previous_ends_at' => $contract->ends_at->toIso8601String(),
                    'new_ends_at' => $choice->endsAt->toIso8601String(),
                ],
            ]);
        });

        $account->notify(new ReservationUpdateNotification(ReservationUpdateNotification::EXTENSION_REQUESTED, $form->number));
        $this->alert->requested($request);

        return $request;
    }

    /** Demande de prolongation ouverte d'un contrat. */
    public static function openRequest(Contract $contract): ?CustomerRequest
    {
        return CustomerRequest::query()->withoutGlobalScopes()
            ->where('contract_id', $contract->id)
            ->where('type', CustomerRequestType::Extension->value)
            ->where('status', CustomerRequestStatus::Open->value)
            ->latest('id')
            ->first();
    }

    private function activeContract(string $publicId): ?Contract
    {
        return $this->portal->owned(Contract::class)
            ->with(['vehicle' => fn ($query) => $query->withoutGlobalScopes()])
            ->where('ulid', strtolower($publicId))
            ->where('status', ContractStatus::Active->value)
            ->first();
    }
}
