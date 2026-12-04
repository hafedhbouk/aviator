<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\ContractStatus;
use App\Enums\CustomerSegment;
use App\Enums\CustomerType;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\User;
use App\Settings\CrmSettings;
use App\Support\Authorization\Permission;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;

/**
 * Segments de clients (K-16, D64), calculés à la demande, sans tâche permanente ni table,
 * sur les 4 agences. Réservés au super admin (D15) : ils listent tout le carnet (RG-14).
 *
 * - Particuliers, entreprises : type de la fiche.
 * - Fidèles : au moins `crm.loyal_min_rentals` locations (contrats non annulés, par date de
 *   départ prévue) sur 12 mois glissants.
 * - Meilleurs clients : les 20 premiers en chiffre d'affaires HT net des avoirs sur 12 mois
 *   (CustomerRevenue), chiffre d'affaires positif.
 * - Inactifs : aucune location depuis `crm.inactive_months` mois, fiche créée avant cette
 *   date (un client importé sans location y figure ; un client créé récemment, non).
 */
final class CustomerSegments
{
    public const BEST_COUNT = 20;

    public const MONTHS = 12;

    public function __construct(
        private readonly CrmSettings $settings,
        private readonly CustomerRevenue $revenue,
    ) {}

    public static function allowed(?User $user): bool
    {
        return $user !== null && $user->is_active && $user->checkPermissionTo(Permission::CustomersAddressBook->value);
    }

    /**
     * @return list<int> identifiants des clients du segment
     */
    public function ids(CustomerSegment $segment): array
    {
        return match ($segment) {
            CustomerSegment::Individuals => $this->ofType(CustomerType::Individual),
            CustomerSegment::Companies => $this->ofType(CustomerType::Company),
            CustomerSegment::Loyal => $this->loyal(),
            CustomerSegment::Best => $this->best(),
            CustomerSegment::Inactive => $this->inactive(),
        };
    }

    /**
     * @return array<string, int> effectif par segment (valeur de CustomerSegment)
     */
    public function counts(): array
    {
        $counts = [];

        foreach (CustomerSegment::cases() as $segment) {
            $counts[$segment->value] = count($this->ids($segment));
        }

        return $counts;
    }

    public function description(CustomerSegment $segment): string
    {
        return match ($segment) {
            CustomerSegment::Individuals => 'clients de type particulier',
            CustomerSegment::Companies => 'clients de type entreprise',
            CustomerSegment::Loyal => max(1, $this->settings->loyal_min_rentals).' locations ou plus sur 12 mois',
            CustomerSegment::Best => 'les '.self::BEST_COUNT.' premiers par chiffre d\'affaires sur 12 mois',
            CustomerSegment::Inactive => 'aucune location depuis le '.Format::date($this->inactiveSince()).' (durée paramétrable)',
        };
    }

    public function inactiveSince(): CarbonImmutable
    {
        return CarbonImmutable::today()->subMonths(max(1, $this->settings->inactive_months));
    }

    /**
     * @return list<int>
     */
    private function ofType(CustomerType $type): array
    {
        return $this->customerIds(Customer::query()->where('type', $type->value)->pluck('id')->all());
    }

    /**
     * @return list<int>
     */
    private function loyal(): array
    {
        $minimum = max(1, $this->settings->loyal_min_rentals);

        $counts = Contract::query()->withoutGlobalScopes()
            ->where('status', '!=', ContractStatus::Cancelled)
            ->where('starts_at', '>=', CarbonImmutable::now()->subMonths(self::MONTHS))
            ->pluck('customer_id')
            ->countBy();

        return $this->customerIds($counts->filter(fn (int $count): bool => $count >= $minimum)->keys()->all());
    }

    /**
     * @return list<int>
     */
    private function best(): array
    {
        $revenue = $this->revenue->lastTwelveMonths($this->customerIds(Customer::query()->pluck('id')->all()));
        $positive = array_filter($revenue, fn (Money $amount): bool => $amount->isPositive());
        uasort($positive, fn (Money $a, Money $b): int => $b->compareTo($a));

        return $this->customerIds(array_slice(array_keys($positive), 0, self::BEST_COUNT));
    }

    /**
     * @return list<int>
     */
    private function inactive(): array
    {
        $since = $this->inactiveSince();

        $active = Contract::query()->withoutGlobalScopes()
            ->where('status', '!=', ContractStatus::Cancelled)
            ->where('starts_at', '>=', $since)
            ->distinct()->pluck('customer_id')->all();

        return $this->customerIds(Customer::query()
            ->where('created_at', '<', $since)
            ->whereNotIn('id', $active)
            ->pluck('id')->all());
    }

    /**
     * @param  array<int|string, mixed>  $ids
     * @return list<int>
     */
    private function customerIds(array $ids): array
    {
        return array_values(array_map(fn (mixed $id): int => (int) $id, $ids));
    }
}
