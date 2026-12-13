<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Accounts;

use App\Domain\Notifications\CustomerRequestAlert;
use App\Enums\CustomerLinkStatus;
use App\Enums\CustomerRequestType;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerRequest;
use App\Models\Driver;
use App\Support\Privacy\BlindIndex;
use App\Support\Text\SearchNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rattachement d'un compte en ligne à une fiche client existante (L-02, D112) : C-Connexion,
 * étape 3, « Déjà client d'une agence ? ».
 *
 * Comparaison en aveugle : le numéro saisi (CIN, passeport ou permis) n'est jamais conservé ;
 * seules ses empreintes HMAC (D8) sont comparées à celles des fiches et des conducteurs.
 * Le client reçoit la même réponse qu'une fiche corresponde ou non, et le compte passe
 * « En vérification » dans les deux cas : rien ne permet de savoir si un numéro est connu.
 * Si une fiche correspond, une demande (CustomerRequest « link ») part à l'agence de la fiche
 * (`origin_agency_id`), seule à pouvoir la valider (App\Domain\Crm\Actions\ReviewAccountLink).
 * Le compte n'est rattaché qu'après cette validation.
 *
 * Une seule demande à la fois : tant qu'elle est en vérification, un nouvel essai ne fait rien
 * (aucune série d'essais possible). Après un refus, le client peut réessayer.
 */
final class AccountLinks
{
    public const FIELD = 'numero';

    public const MIN_LENGTH = 5;

    public const MAX_LENGTH = 30;

    public const MATCHED_ID_DOCUMENT = 'id_document';

    public const MATCHED_LICENSE = 'license';

    public function __construct(
        private readonly BlindIndex $index,
        private readonly CustomerRequestAlert $alert,
    ) {}

    /** Le formulaire est proposé : compte sans fiche, sans demande en cours. */
    public static function canRequest(CustomerAccount $account): bool
    {
        return $account->customer_id === null
            && in_array($account->link_status, [CustomerLinkStatus::None, CustomerLinkStatus::Refused], true);
    }

    public function request(CustomerAccount $account, string $number): void
    {
        $normalized = SearchNormalizer::identifier($number);

        if (mb_strlen($normalized) < self::MIN_LENGTH || mb_strlen($normalized) > self::MAX_LENGTH) {
            throw ValidationException::withMessages([self::FIELD => 'Saisissez le numéro de votre CIN, de votre passeport ou de votre permis.']);
        }

        if (! self::canRequest($account)) {
            return;
        }

        $documentHash = $this->index->hash($normalized, Customer::ID_DOCUMENT_INDEX);
        [$customer, $matchedBy] = $this->match($documentHash, $this->index->hash($normalized, Driver::LICENSE_INDEX));

        $request = DB::transaction(function () use ($account, $documentHash, $customer, $matchedBy): ?CustomerRequest {
            // Ligne du compte verrouillée : deux envois simultanés ne créent qu'une demande.
            $locked = CustomerAccount::query()->lockForUpdate()->findOrFail($account->id);

            if (! self::canRequest($locked)) {
                return null;
            }

            $locked->forceFill([
                'link_status' => CustomerLinkStatus::Requested,
                'link_document_hash' => $documentHash,
            ])->save();
            $account->setRawAttributes($locked->getAttributes(), sync: true);

            if ($customer === null) {
                return null;
            }

            return CustomerRequest::query()->create([
                'customer_account_id' => $locked->id,
                'agency_id' => $customer->origin_agency_id,
                'customer_id' => $customer->id,
                'type' => CustomerRequestType::Link,
                'payload' => ['matched_by' => $matchedBy],
            ]);
        });

        if ($request !== null) {
            $this->alert->linkRequested($request);
        }
    }

    /**
     * Fiche active correspondant à la pièce d'identité (fiche ou conducteur), sinon au permis
     * d'un conducteur. Fiche anonymisée ou déjà rattachée à un autre compte : aucune.
     *
     * @return array{0: Customer|null, 1: string|null}
     */
    private function match(string $documentHash, string $licenseHash): array
    {
        $byDocument = Customer::query()->withoutGlobalScopes()->where('id_document_hash', $documentHash)->pluck('id')
            ->merge(Driver::query()->withoutGlobalScopes()->where('id_document_hash', $documentHash)->pluck('customer_id'));
        $byLicense = Driver::query()->withoutGlobalScopes()->where('license_hash', $licenseHash)->pluck('customer_id');

        foreach ([self::MATCHED_ID_DOCUMENT => $byDocument, self::MATCHED_LICENSE => $byLicense] as $matchedBy => $ids) {
            $customer = Customer::query()->withoutGlobalScopes()
                ->whereIn('id', $ids->filter()->unique()->values())
                ->whereNull('anonymized_at')
                ->whereDoesntHave('onlineAccount')
                ->latest('id')
                ->first();

            if ($customer !== null) {
                return [$customer, $matchedBy];
            }
        }

        return [null, null];
    }
}
