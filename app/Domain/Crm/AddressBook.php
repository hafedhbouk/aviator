<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\ContractStatus;
use App\Enums\CustomerSegment;
use App\Enums\CustomerType;
use App\Enums\RecommendationLevel;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerConsent;
use App\Models\Driver;
use App\Models\User;
use App\Support\Files\SpreadsheetWriters;
use App\Support\Money\Money;
use App\Support\Privacy\CustomerDataAccess;
use App\Support\Text\SearchNormalizer;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Carnet d'adresses (K-03, RG-14, D13, BO-Carnet) : liste complète des clients avec leurs
 * coordonnées, filtres et export. **Super admin uniquement** : chaque méthode contrôle le
 * droit par CustomerDataAccess, qui journalise les refus ; chaque ouverture et chaque
 * export autorisés sont inscrits au journal `customer_access` (sans la valeur recherchée,
 * comme D24).
 *
 * Niveau de recommandation et consentement : ceux de la dernière entrée (CustomerRiskGate,
 * RecordConsent), calculés ici pour l'ensemble des clients. Sans recommandation effective,
 * le client est au niveau « Standard », niveau par défaut (K-08).
 *
 * @phpstan-type Filters array{search?: string|null, agency_id?: int|string|null, type?: string|null, level?: string|null, consent?: string|null, segment?: string|null}
 * @phpstan-type Stats array{rentals: int, revenue: Money, level: RecommendationLevel, consent_on: CarbonImmutable|null}
 */
final class AddressBook
{
    public const CONSENT_GRANTED = 'granted';

    public const CONSENT_NOT_GRANTED = 'not_granted';

    /** Clients lus par paquet pour l'export (hébergement mutualisé : mémoire limitée). */
    private const CHUNK = 200;

    public function __construct(
        private readonly CustomerDataAccess $access,
        private readonly CustomerRevenue $revenue,
        private readonly CustomerRiskGate $risk,
        private readonly CustomerSegments $segments,
    ) {}

    /**
     * Ouverture du carnet : refus journalisé, ou consultation journalisée.
     */
    public function open(User $user): bool
    {
        if (! $this->access->canViewAddressBook($user)) {
            return false;
        }

        $this->access->recordAddressBookUse($user, 'address_book_viewed');

        return true;
    }

    /**
     * @param  Filters  $filters
     * @return Builder<Customer>
     *
     * @throws AuthorizationException
     */
    public function query(User $user, array $filters = []): Builder
    {
        $this->authorize($this->access->canViewAddressBook($user));

        return $this->filter(Customer::query()->with('originAgency')->orderBy('search_name')->orderBy('id'), $filters);
    }

    /**
     * Applique les filtres du carnet (recherche, agence d'origine, type, recommandation,
     * consentement) à une requête déjà autorisée.
     *
     * @param  Builder<Customer>  $query
     * @param  Filters  $filters
     * @return Builder<Customer>
     */
    public function filter(Builder $query, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $name = SearchNormalizer::name($search);
            $digits = (string) preg_replace('/\D+/', '', $search);

            $query->where(function (Builder $where) use ($search, $name, $digits): void {
                $where->where('email', 'like', '%'.self::escapeLike(mb_strtolower($search)).'%')
                    ->when($name !== '', fn (Builder $q) => $q->orWhere('search_name', 'like', '%'.self::escapeLike($name).'%'))
                    ->when(strlen($digits) >= 3, fn (Builder $q) => $q->orWhere('phone_search', 'like', '%'.$digits.'%'));
            });
        }

        if (filled($filters['agency_id'] ?? null)) {
            $query->where('origin_agency_id', (int) $filters['agency_id']);
        }

        if (CustomerType::tryFrom((string) ($filters['type'] ?? '')) !== null) {
            $query->where('type', $filters['type']);
        }

        $level = RecommendationLevel::tryFrom((string) ($filters['level'] ?? ''));

        if ($level !== null) {
            $levels = $this->risk->levels();
            $query->where(fn (Builder $where) => $where
                ->whereIn('id', array_keys(array_filter($levels, fn (RecommendationLevel $l): bool => $l === $level)))
                ->when($level === RecommendationLevel::Standard, fn (Builder $q) => $q->orWhereNotIn('id', array_keys($levels))));
        }

        // Segment (K-16, D64) : calculé à la demande ; le carnet et les segments sont au super admin.
        $segment = CustomerSegment::tryFrom((string) ($filters['segment'] ?? ''));

        if ($segment !== null) {
            $query->whereIn('id', $this->segments->ids($segment));
        }

        $consent = $filters['consent'] ?? null;

        if (in_array($consent, [self::CONSENT_GRANTED, self::CONSENT_NOT_GRANTED], true)) {
            $granted = array_keys(array_filter($this->consents(), fn (?CarbonImmutable $on): bool => $on !== null));
            $consent === self::CONSENT_GRANTED ? $query->whereIn('id', $granted) : $query->whereNotIn('id', $granted);
        }

        return $query;
    }

    /**
     * Locations (contrats non annulés, 4 agences), chiffre d'affaires sur 12 mois, niveau de
     * recommandation et consentement, pour une page de clients.
     *
     * @param  iterable<Customer>  $customers
     * @return array<int, Stats>
     */
    public function stats(iterable $customers): array
    {
        $ids = [];

        foreach ($customers as $customer) {
            $ids[] = $customer->id;
        }

        if ($ids === []) {
            return [];
        }

        $rentals = Contract::query()->withoutGlobalScopes()->whereIn('customer_id', $ids)
            ->where('status', '!=', ContractStatus::Cancelled)
            ->get(['customer_id'])->countBy('customer_id');
        $revenue = $this->revenue->lastTwelveMonths($ids);
        $levels = $this->risk->levels($ids);
        $consents = $this->consents($ids);
        $stats = [];

        foreach ($ids as $id) {
            $stats[$id] = [
                'rentals' => (int) ($rentals->get($id) ?? 0),
                'revenue' => $revenue[$id],
                'level' => $levels[$id] ?? RecommendationLevel::Standard,
                'consent_on' => $consents[$id] ?? null,
            ];
        }

        return $stats;
    }

    /**
     * Export Excel du carnet filtré (K-03) : fichier temporaire, à envoyer puis supprimer.
     * Journalisé avec les filtres appliqués (la valeur recherchée est remplacée par un
     * indicateur) et le nombre de clients.
     *
     * @param  Filters  $filters
     * @return array{path: string, name: string, count: int}
     *
     * @throws AuthorizationException
     */
    public function export(User $user, array $filters = []): array
    {
        $this->authorize($this->access->canExportCustomerFile($user));

        $query = $this->query($user, $filters);
        $path = (string) tempnam(sys_get_temp_dir(), 'carnet');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues([
            'Client', 'Type', 'Téléphone', 'E-mail', 'Adresse', 'Ville', 'Pays', 'Agence d\'origine',
            'Pièce d\'identité', 'N° de pièce', 'Pièce valide jusqu\'au', 'N° de permis', 'Permis valide jusqu\'au',
            'Locations', 'CA 12 mois HT (DT)', 'Recommandation', 'Messages commerciaux', 'Client depuis le',
        ]));
        $count = 0;

        // Paquets par identifiant croissant : chunkById exige un tri sur la seule clé.
        $query->reorder()->chunkById(self::CHUNK, function ($customers) use ($writer, &$count): void {
            $stats = $this->stats($customers);
            $licenses = $this->licenses($customers->modelKeys());

            foreach ($customers as $customer) {
                $row = $stats[$customer->id];
                $license = $customer->type === CustomerType::Individual ? ($licenses[$customer->id] ?? null) : null;
                $writer->addRow(Row::fromValues([
                    $customer->displayName(), $customer->type->label(), $customer->phone ?? '', $customer->email ?? '',
                    $customer->address ?? '', $customer->city ?? '', $customer->country ?? '', $customer->originAgency->name ?? '',
                    CustomerProfile::ID_DOCUMENT_TYPES[$customer->id_document_type ?? ''] ?? '', $customer->id_document_number ?? '',
                    $customer->id_document_expires_at !== null ? Format::date($customer->id_document_expires_at) : '',
                    $license->license_number ?? '', $license?->license_expires_on !== null ? Format::date($license->license_expires_on) : '',
                    $row['rentals'], $row['revenue']->toDecimalString(), $row['level']->label(),
                    $row['consent_on'] !== null ? 'oui, le '.Format::date($row['consent_on']) : 'non',
                    Format::date($customer->created_at),
                ]));
                $count++;
            }
        });

        SpreadsheetWriters::close($writer);

        $this->access->recordAddressBookUse($user, 'address_book_exported', ['count' => $count, 'filters' => self::loggableFilters($filters)]);

        return ['path' => $path, 'name' => 'carnet-adresses-'.CarbonImmutable::now()->format('Y-m-d-His').'.xlsx', 'count' => $count];
    }

    /**
     * Filtres inscrits au journal : jamais la valeur recherchée (nom, téléphone, e-mail).
     *
     * @param  Filters  $filters
     * @return array<string, mixed>
     */
    public static function loggableFilters(array $filters): array
    {
        $logged = array_filter([
            'agency_id' => filled($filters['agency_id'] ?? null) ? (int) $filters['agency_id'] : null,
            'type' => $filters['type'] ?? null,
            'level' => $filters['level'] ?? null,
            'consent' => $filters['consent'] ?? null,
            'segment' => $filters['segment'] ?? null,
        ], fn (mixed $value): bool => filled($value));

        if (filled($filters['search'] ?? null)) {
            $logged['search'] = true;
        }

        return $logged;
    }

    /**
     * Permis du client particulier pour l'export : celui de son dernier conducteur enregistré
     * (le particulier qui donne son permis devient conducteur, Q47), comme la carte du client.
     * Une entreprise n'a pas de permis propre : ses conducteurs sont ses salariés.
     *
     * @param  list<int>  $customerIds
     * @return array<int, Driver>
     */
    private function licenses(array $customerIds): array
    {
        $licenses = [];

        Driver::query()->whereIn('customer_id', $customerIds)->orderBy('id')->get()
            ->each(function (Driver $driver) use (&$licenses): void {
                $licenses[$driver->customer_id] = $driver;
            });

        return $licenses;
    }

    /**
     * Date du consentement en vigueur par client (null s'il est retiré ou absent), d'après
     * la dernière entrée (comme RecordConsent::current).
     *
     * @param  list<int>|null  $customerIds  null = tous les clients
     * @return array<int, CarbonImmutable|null>
     */
    private function consents(?array $customerIds = null): array
    {
        $consents = [];

        CustomerConsent::query()
            ->where('channel', CustomerConsent::CHANNEL_PUSH)
            ->when($customerIds !== null, fn (Builder $query) => $query->whereIn('customer_id', $customerIds))
            ->orderBy('recorded_at')->orderBy('id')
            ->get(['id', 'customer_id', 'granted', 'recorded_at'])
            ->each(function (CustomerConsent $consent) use (&$consents): void {
                $consents[$consent->customer_id] = $consent->granted ? CarbonImmutable::instance($consent->recorded_at) : null;
            });

        return $consents;
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * @throws AuthorizationException
     */
    private function authorize(bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException('Le carnet d\'adresses est réservé au super admin.');
        }
    }
}
