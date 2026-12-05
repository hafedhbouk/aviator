<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\ContractStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerSearchGrant;
use App\Models\Deposit;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\User;
use App\Settings\CrmSettings;
use App\Support\Authorization\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Accès à la fiche d'un client (D11, D60, Q64, RG-14).
 *
 * - Super admin (carnet d'adresses) : toutes les fiches.
 * - Admin et utilisateur d'agence : une fiche seulement
 *   1. si le client a été trouvé par **leur** recherche exacte (ou créé ou retrouvé par
 *      eux au comptoir) depuis moins de `crm.search_grant_hours` heures ;
 *   2. ou s'il a un **document actif** dans une de leurs agences : réservation ouverte,
 *      contrat non clos, facture émise impayée, caution en cours.
 *   Toute autre ouverture est refusée (404 pour l'interface) et journalisée dans
 *   `customer_access`, avec l'identifiant du client seulement.
 *
 * Les documents sont lus sans AgencyScope (qui dépend de l'utilisateur connecté) :
 * l'agence est filtrée ici pour l'utilisateur évalué.
 */
final class CustomerRecordAccess
{
    public const VIA_ADDRESS_BOOK = 'address_book';

    public const VIA_SEARCH_GRANT = 'search_grant';

    public const VIA_ACTIVE_DOCUMENT = 'active_document';

    public function __construct(private readonly CrmSettings $settings) {}

    /**
     * Ouvre ou prolonge l'accès de l'utilisateur à ces clients (recherche exacte,
     * création au comptoir). Sans effet pour le super admin, qui voit tout.
     *
     * @param  iterable<Customer>  $customers
     */
    public function grant(User $user, iterable $customers): void
    {
        if ($this->hasAddressBook($user)) {
            return;
        }

        $expiresAt = CarbonImmutable::now()->addHours($this->settings->search_grant_hours);

        foreach ($customers as $customer) {
            CustomerSearchGrant::query()->updateOrCreate(
                ['user_id' => $user->id, 'customer_id' => $customer->id],
                ['expires_at' => $expiresAt],
            );
        }
    }

    /**
     * Motif de l'accès (constantes VIA_*), ou null si l'accès est refusé. Ne journalise rien.
     */
    public function via(User $user, Customer $customer): ?string
    {
        return match (true) {
            $this->hasAddressBook($user) => self::VIA_ADDRESS_BOOK,
            $this->hasValidGrant($user, $customer) => self::VIA_SEARCH_GRANT,
            $this->hasActiveDocument($user, $customer) => self::VIA_ACTIVE_DOCUMENT,
            default => null,
        };
    }

    /**
     * Lien vers la fiche dans une liste (BO-Recos, demande d'approbation) : sans journal,
     * car l'utilisateur ne demande pas l'ouverture ; la fiche, elle, passe par allows().
     */
    public function canOpen(User $user, Customer $customer): bool
    {
        return $this->via($user, $customer) !== null;
    }

    /**
     * Décision de la policy : refus journalisé dans `customer_access`.
     */
    public function allows(User $user, Customer $customer): bool
    {
        if ($this->via($user, $customer) !== null) {
            return true;
        }

        activity('customer_access')
            ->causedBy($user)
            ->event('access_denied')
            ->withProperties(['ability' => 'customer_record', 'profile' => $user->profile()?->value, 'customer_id' => $customer->id])
            ->log('Accès refusé aux données clients');

        return false;
    }

    public function hasValidGrant(User $user, Customer $customer): bool
    {
        return CustomerSearchGrant::query()
            ->where('user_id', $user->id)
            ->where('customer_id', $customer->id)
            ->valid()
            ->exists();
    }

    public function hasActiveDocument(User $user, Customer $customer): bool
    {
        return $this->inAgencies($user, Reservation::query()->withoutGlobalScopes()->where('customer_id', $customer->id)
            ->whereIn('status', ReservationStatus::open()))->exists()
            || $this->inAgencies($user, Contract::query()->withoutGlobalScopes()->where('customer_id', $customer->id)
                ->whereIn('status', [ContractStatus::Draft, ContractStatus::Active, ContractStatus::Returned]))->exists()
            || $this->inAgencies($user, Invoice::query()->withoutGlobalScopes()->where('customer_id', $customer->id)
                ->whereIn('status', [InvoiceStatus::Validated, InvoiceStatus::Issued])
                ->whereIn('payment_status', [PaymentStatus::Unpaid, PaymentStatus::PartiallyPaid]))->exists()
            // Statut de caution calculé (reçu − restitué − retenu) : quelques lignes par client.
            || $this->inAgencies($user, Deposit::query()->withoutGlobalScopes()->where('customer_id', $customer->id))->get()
                ->contains(fn (Deposit $deposit): bool => $deposit->remaining()->isPositive());
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function inAgencies(User $user, Builder $query): Builder
    {
        return $user->canActOnAllAgencies()
            ? $query
            : $query->whereIn('agency_id', $user->authorizedAgencyIds());
    }

    private function hasAddressBook(User $user): bool
    {
        return $user->checkPermissionTo(Permission::CustomersAddressBook->value);
    }
}
