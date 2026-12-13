<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Availability\Actions\CloseReservation;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\CustomerLinkStatus;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Models\CustomerAccount;
use App\Models\CustomerRequest;
use App\Models\User;
use App\Notifications\Client\AccountLinkNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Décision de l'agence de la fiche sur un rattachement demandé en ligne (L-02, D112).
 *
 * - Valider : après vérification de l'identité (au comptoir ou par téléphone), le compte est
 *   relié à la fiche : le client voit alors ses locations, factures et cautions (D110).
 *   Compte déjà relié à une autre fiche (créée par une réservation en ligne entre-temps) ou
 *   fiche déjà reliée à un autre compte : refus, rien n'est fusionné.
 * - Refuser : motif obligatoire, gardé au back-office ; le client reçoit un texte générique
 *   et peut refaire une demande.
 * Droits : utilisateur de l'agence de la fiche (ou de toutes les agences) ; aucun autre.
 */
final class ReviewAccountLink
{
    public function accept(CustomerRequest $request, User $actor): CustomerAccount
    {
        $this->authorize($request, $actor);

        $account = DB::transaction(function () use ($request, $actor): CustomerAccount {
            $locked = $this->lockOpen($request);
            $account = CustomerAccount::query()->lockForUpdate()->findOrFail($locked->customer_account_id);

            if ($account->customer_id !== null && $account->customer_id !== $locked->customer_id) {
                throw ValidationException::withMessages(['request' => 'Ce compte est déjà relié à une autre fiche, créée par une réservation en ligne : rattachement impossible ici, rien n\'est fusionné. Refusez la demande et signalez le doublon au super admin.']);
            }

            if (CustomerAccount::query()->where('customer_id', $locked->customer_id)->whereKeyNot($account->id)->exists()) {
                throw ValidationException::withMessages(['request' => 'Cette fiche est déjà rattachée à un autre compte en ligne.']);
            }

            $account->forceFill([
                'customer_id' => $locked->customer_id,
                'link_status' => CustomerLinkStatus::Verified,
            ])->save();

            $locked->forceFill([
                'status' => CustomerRequestStatus::Accepted,
                'handled_by' => $actor->id,
                'handled_at' => CarbonImmutable::now(),
            ])->save();

            activity('audit')
                ->causedBy($actor)
                ->performedOn($locked)
                ->event('online_account_linked')
                ->withProperties(['customer_id' => $locked->customer_id, 'customer_account' => $account->ulid])
                ->log('Compte en ligne rattaché à la fiche client');

            return $account;
        });

        $account->notify(new AccountLinkNotification(AccountLinkNotification::VERIFIED));

        return $account;
    }

    public function refuse(CustomerRequest $request, string $reason, User $actor): CustomerRequest
    {
        $this->authorize($request, $actor);
        $reason = trim($reason);

        if (mb_strlen($reason) < CloseReservation::MIN_REASON_LENGTH) {
            throw ValidationException::withMessages(['reason' => 'Indiquez le motif du refus ('.CloseReservation::MIN_REASON_LENGTH.' caractères au moins).']);
        }

        $refused = DB::transaction(function () use ($request, $reason, $actor): CustomerRequest {
            $locked = $this->lockOpen($request);
            $locked->forceFill([
                'status' => CustomerRequestStatus::Refused,
                'handled_by' => $actor->id,
                'handled_at' => CarbonImmutable::now(),
                'refusal_reason' => $reason,
            ])->save();

            $account = CustomerAccount::query()->lockForUpdate()->findOrFail($locked->customer_account_id);

            if ($account->link_status === CustomerLinkStatus::Requested) {
                $account->forceFill(['link_status' => CustomerLinkStatus::Refused])->save();
            }

            return $locked;
        });

        CustomerAccount::query()->find($refused->customer_account_id)
            ?->notify(new AccountLinkNotification(AccountLinkNotification::REFUSED));

        return $refused;
    }

    private function authorize(CustomerRequest $request, User $actor): void
    {
        if ($request->type !== CustomerRequestType::Link || $request->customer_id === null || ! $actor->canActOnAgency($request->agency_id)) {
            throw CrmException::notAllowed('cette demande de rattachement');
        }
    }

    private function lockOpen(CustomerRequest $request): CustomerRequest
    {
        $locked = CustomerRequest::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($request->id);

        if ($locked->status !== CustomerRequestStatus::Open) {
            throw ValidationException::withMessages(['request' => 'Cette demande a déjà été traitée.']);
        }

        return $locked;
    }
}
