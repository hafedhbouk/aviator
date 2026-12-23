<?php

declare(strict_types=1);

namespace App\Filament\Pages\Today;

use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Crm\AccountLinkBoard;
use App\Domain\Crm\CustomerDocumentBoard;
use App\Domain\Crm\CustomerRiskGate;
use App\Domain\Fleet\DepartureGuard;
use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\ContractStatus;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Enums\DepositStatus;
use App\Enums\RecommendationLevel;
use App\Enums\ReservationStatus;
use App\Enums\VehicleStatus;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Agency;
use App\Models\ApprovalRequest;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Deposit;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Agency\CurrentAgency;
use App\Support\Ui\Format;
use App\Support\Ui\StatusDisplay;
use App\Support\Ui\Tone;
use Carbon\CarbonImmutable;

/**
 * Données d'affichage de « Aujourd'hui » (BO-Dashboard-Agence, R-Agence-Tablette) : mêmes
 * départs et retours que l'écran de la phase 5 (réservations confirmées et contrats en
 * brouillon qui partent aujourd'hui ; contrats en cours à rendre aujourd'hui ou en retard),
 * complétés des mouvements déjà faits (partis, rentrés), des tuiles et des cartes de la
 * maquette. Lecture seule : aucune règle métier ici, la portée par agence (RG-13) s'applique
 * aux requêtes. Aucune coordonnée du client (D13).
 */
final class TodayBoard
{
    private CarbonImmutable $now;

    private CarbonImmutable $start;

    private CarbonImmutable $end;

    private ?int $agencyId;

    /** @var array<int, bool> contrats en brouillon avec une remise en attente d'approbation */
    private array $pendingDiscounts = [];

    /**
     * @param  CarbonImmutable|null  $day  jour affiché (agenda du planning) ; aujourd'hui par défaut
     */
    public function __construct(private readonly User $user, ?CarbonImmutable $day = null)
    {
        $this->now = CarbonImmutable::now((string) config('app.timezone'));
        $shown = $day?->timezone((string) config('app.timezone')) ?? $this->now;
        $this->start = $shown->startOfDay()->utc();
        $this->end = $shown->endOfDay()->utc();
        $this->agencyId = app(CurrentAgency::class)->id($user);
    }

    public function title(): string
    {
        return 'Aujourd’hui · '.Format::longDay($this->now);
    }

    public function subtitle(): string
    {
        if ($this->agencyId === null) {
            return 'Toutes agences';
        }

        $agency = Agency::query()->find($this->agencyId);
        $hours = $agency === null ? null : $this->todayHours($agency);

        return 'Agence de '.($agency->name ?? '—').($hours === null ? '' : ' · '.$hours);
    }

    /**
     * @return list<TodayMovement>
     */
    public function departures(): array
    {
        $rows = [];

        $reservations = Reservation::query()->with(['customer', 'vehicle.category', 'category'])
            ->where('status', ReservationStatus::Confirmed->value)
            ->whereBetween('starts_at', [$this->start, $this->end])
            ->orderBy('starts_at')->get();

        foreach ($reservations as $reservation) {
            $notes = $reservation->vehicle_id === null ? [new StatusDisplay('Véhicule à affecter', '▲', Tone::Warning)] : [];
            $rows[] = new TodayMovement(
                kind: TodayMovement::DEPARTURE,
                at: $reservation->starts_at,
                time: Format::time($reservation->starts_at),
                number: $reservation->number,
                customer: $reservation->customer->displayName(),
                vehicle: $reservation->vehicle,
                vehicleLabel: $reservation->vehicle?->label() ?? 'Catégorie '.($reservation->category->name ?? '—').' · véhicule à affecter',
                status: StatusDisplay::from(ReservationStatus::Confirmed),
                notes: [...$this->riskNotes($reservation->customer), ...$notes, ...$this->documentNotes($reservation)],
                actionLabel: 'Démarrer le contrat',
                actionUrl: ReservationResource::getUrl('view', ['record' => $reservation]),
                primary: true,
                url: ReservationResource::getUrl('view', ['record' => $reservation]),
            );
        }

        $drafts = Contract::query()->with(['customer', 'vehicle.category'])
            ->where('status', ContractStatus::Draft->value)
            ->where('starts_at', '<=', $this->end)
            ->orderBy('starts_at')->get();
        $this->loadPendingDiscounts($drafts->pluck('id')->all());

        foreach ($drafts as $contract) {
            $url = ContractResource::getUrl('view', ['record' => $contract]);
            $rows[] = new TodayMovement(
                kind: TodayMovement::DEPARTURE,
                at: $contract->starts_at,
                time: Format::time($contract->starts_at),
                number: $contract->number,
                customer: $contract->customer->displayName(),
                vehicle: $contract->vehicle,
                vehicleLabel: $contract->vehicle->label(),
                status: isset($this->pendingDiscounts[$contract->id])
                    ? new StatusDisplay('Remise à approuver', '◷', Tone::Approval)
                    : StatusDisplay::from(ContractStatus::Draft),
                notes: [...$this->riskNotes($contract->customer), ...$this->documentNotes($contract)],
                actionLabel: 'Ouvrir le brouillon',
                actionUrl: $url,
                primary: false,
                url: $url,
            );
        }

        $departed = Contract::query()->with(['customer', 'vehicle.category'])
            ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Returned->value, ContractStatus::Closed->value])
            ->whereBetween('departed_at', [$this->start, $this->end])
            ->orderBy('departed_at')->get();

        foreach ($departed as $contract) {
            $url = ContractResource::getUrl('view', ['record' => $contract]);
            $rows[] = new TodayMovement(
                kind: TodayMovement::DEPARTURE,
                at: $contract->departed_at ?? $contract->starts_at,
                time: Format::time($contract->departed_at ?? $contract->starts_at),
                number: $contract->number,
                customer: $contract->customer->displayName(),
                vehicle: $contract->vehicle,
                vehicleLabel: $contract->vehicle->label(),
                status: new StatusDisplay('Parti', '●', Tone::Success),
                notes: [],
                actionLabel: 'Voir le contrat',
                actionUrl: $url,
                primary: false,
                url: $url,
                done: true,
            );
        }

        return $this->sorted($rows);
    }

    /**
     * @return list<TodayMovement>
     */
    public function returns(): array
    {
        $rows = [];

        $active = Contract::query()->with(['customer', 'vehicle.category'])
            ->where('status', ContractStatus::Active->value)
            ->where('ends_at', '<=', $this->end)
            ->orderBy('ends_at')->get();

        foreach ($active as $contract) {
            $late = $contract->ends_at->lessThan($this->now);
            $rows[] = new TodayMovement(
                kind: TodayMovement::RETURN,
                at: $contract->ends_at,
                time: Format::time($contract->ends_at),
                number: $contract->number,
                customer: $contract->customer->displayName(),
                vehicle: $contract->vehicle,
                vehicleLabel: $contract->vehicle->label(),
                status: $late
                    ? new StatusDisplay('En retard', '!', Tone::Danger)
                    : StatusDisplay::from(ContractStatus::Active),
                notes: $late ? [new StatusDisplay('Prévu le '.Format::dateTime($contract->ends_at), '!', Tone::Danger)] : [],
                actionLabel: 'Enregistrer le retour',
                actionUrl: ContractResource::getUrl('inspect', ['record' => $contract, 'type' => 'return']),
                primary: true,
                url: ContractResource::getUrl('view', ['record' => $contract]),
                late: $late,
            );
        }

        $returned = Contract::query()->with(['customer', 'vehicle.category'])
            ->whereIn('status', [ContractStatus::Returned->value, ContractStatus::Closed->value])
            ->whereBetween('returned_at', [$this->start, $this->end])
            ->orderBy('returned_at')->get();

        foreach ($returned as $contract) {
            $rows[] = new TodayMovement(
                kind: TodayMovement::RETURN,
                at: $contract->returned_at ?? $contract->ends_at,
                time: Format::time($contract->returned_at ?? $contract->ends_at),
                number: $contract->number,
                customer: $contract->customer->displayName(),
                vehicle: $contract->vehicle,
                vehicleLabel: $contract->vehicle->label(),
                status: new StatusDisplay('Rentré', '●', Tone::Success),
                notes: [],
                actionLabel: 'Voir l’état des lieux',
                actionUrl: ContractResource::getUrl('inspect', ['record' => $contract, 'type' => 'return']),
                primary: false,
                url: ContractResource::getUrl('view', ['record' => $contract]),
                done: true,
            );
        }

        return $this->sorted($rows);
    }

    /**
     * @param  list<TodayMovement>  $departures
     * @param  list<TodayMovement>  $returns
     * @return array{departures: int, departed: int, returns: int, returned: int, late: int, lateSince: ?string, available: int, fleet: int}
     */
    public function tiles(array $departures, array $returns): array
    {
        $late = array_values(array_filter($returns, fn (TodayMovement $row): bool => $row->late));
        $vehicles = Vehicle::query()
            ->where('status', '!=', VehicleStatus::Retired->value)
            ->when($this->agencyId !== null, fn ($query) => $query->where('current_agency_id', $this->agencyId))
            ->get(['id', 'status']);

        return [
            'departures' => count($departures),
            'departed' => count(array_filter($departures, fn (TodayMovement $row): bool => $row->done)),
            'returns' => count($returns),
            'returned' => count(array_filter($returns, fn (TodayMovement $row): bool => $row->done)),
            'late' => count($late),
            'lateSince' => $late === [] ? null : Format::dateTime($late[0]->at),
            'available' => $vehicles->where('status', VehicleStatus::Available)->count(),
            'fleet' => $vehicles->count(),
        ];
    }

    /**
     * Demandes de réservation en ligne en attente (D114, L-09), la plus proche de son
     * échéance d'abord : à confirmer ou refuser depuis la réservation. Portée par agence.
     * Toutes affichées : une demande cachée expirerait sans réponse.
     *
     * @return list<array{number: string, customer: string, meta: string, expires: string, url: string}>
     */
    public function onlineRequests(): array
    {
        return Reservation::query()->with(['customer', 'category'])
            ->where('status', ReservationStatus::Pending->value)
            ->where('channel', SaveReservation::CHANNEL_ONLINE)
            ->orderBy('expires_at')->orderBy('id')
            ->get()
            ->map(fn (Reservation $reservation): array => [
                'number' => $reservation->number,
                'customer' => $reservation->customer->displayName(),
                'meta' => ($reservation->category->name ?? '—').' · '.Format::dateTime($reservation->starts_at).' → '.Format::dateTime($reservation->ends_at),
                'expires' => $reservation->expires_at === null ? '' : 'Échéance '.Format::dateTime($reservation->expires_at),
                'url' => ReservationResource::getUrl('view', ['record' => $reservation]),
            ])->values()->all();
    }

    /**
     * Demandes de prolongation de l'espace client à traiter (L-15, D116), les plus anciennes
     * d'abord ; portée de l'agence (AgencyScope sur la demande).
     *
     * @return list<array{number: string, customer: string, meta: string, url: string}>
     */
    public function extensionRequests(): array
    {
        return CustomerRequest::query()
            ->with(['contract.customer'])
            ->where('type', CustomerRequestType::Extension->value)
            ->where('status', CustomerRequestStatus::Open->value)
            ->whereHas('contract', fn ($query) => $query->where('status', ContractStatus::Active->value))
            ->orderBy('id')
            ->get()
            ->map(fn (CustomerRequest $request): array => [
                'number' => $request->contract->number ?? '',
                'customer' => $request->contract?->customer?->displayName() ?? '',
                'meta' => 'Retour demandé le '.Format::dateTime($request->requestedEndsAt()).' (prévu le '.Format::dateTime($request->contract?->ends_at).')',
                'url' => ContractResource::getUrl('view', ['record' => $request->contract_id]),
            ])->values()->all();
    }

    /**
     * Modifications et annulations de réservations demandées en ligne après le délai (L-11,
     * D116), agences de l'utilisateur : accepter ou refuser depuis la réservation.
     *
     * @return list<array{number: string, customer: string, meta: string, url: string}>
     */
    public function reservationChangeRequests(): array
    {
        return CustomerRequest::query()
            ->with(['reservation.customer'])
            ->whereIn('type', [CustomerRequestType::Change->value, CustomerRequestType::Cancel->value])
            ->where('status', CustomerRequestStatus::Open->value)
            ->whereHas('reservation', fn ($query) => $query->whereIn('status', [ReservationStatus::Pending->value, ReservationStatus::Confirmed->value]))
            ->orderBy('id')
            ->get()
            ->map(fn (CustomerRequest $request): array => [
                'number' => $request->reservation->number ?? '',
                'customer' => $request->reservation?->customer?->displayName() ?? '',
                'meta' => $request->type->label().' demandée le '.Format::dateTime($request->created_at).' · départ le '.Format::dateTime($request->reservation?->starts_at),
                'url' => ReservationResource::getUrl('view', ['record' => $request->reservation_id]),
            ])->values()->all();
    }

    /** Rattachements de comptes en ligne à vérifier (L-02, D112), agences de l'utilisateur. */
    public function linkRequests(): int
    {
        return app(AccountLinkBoard::class)->count();
    }

    /** Pièces envoyées en ligne à vérifier (L-04, D118), clients dont l'utilisateur ouvre la fiche. */
    public function documentsToVerify(): int
    {
        return app(CustomerDocumentBoard::class)->count($this->user);
    }

    /**
     * Demandes de l'utilisateur au super admin des 7 derniers jours.
     *
     * @return list<array{title: string, meta: string, status: StatusDisplay, url: ?string}>
     */
    public function myRequests(): array
    {
        return ApprovalRequest::query()
            ->where('requested_by', $this->user->id)
            ->where('created_at', '>=', $this->now->subDays(7)->utc())
            ->latest('created_at')->limit(4)->get()
            ->map(fn (ApprovalRequest $request): array => [
                'title' => $this->approvalTypeLabel($request->type).' · '.($request->payload[$request->type === ApprovalType::Blacklist ? 'customer_name' : 'document_number'] ?? ''),
                'meta' => $request->isPending()
                    ? 'Envoyée le '.Format::dateTime($request->created_at)
                    : $request->status->label().' le '.Format::dateTime($request->decided_at),
                'status' => StatusDisplay::from($request->status),
                'url' => ApprovalRequestResource::canAccess() ? ApprovalRequestResource::getUrl('view', ['record' => $request]) : null,
            ])->values()->all();
    }

    /**
     * Cautions de contrats restitués encore à rendre (F-08).
     *
     * @return list<array{customer: string, meta: string, amount: string, url: string}>
     */
    public function depositsToRefund(): array
    {
        return Deposit::query()->with(['contract.customer', 'paymentMethod'])
            ->whereHas('contract', fn ($query) => $query->whereIn('status', [ContractStatus::Returned->value, ContractStatus::Closed->value]))
            ->latest('id')->limit(50)->get()
            ->filter(fn (Deposit $deposit): bool => $deposit->status() === DepositStatus::ToRefund)
            ->take(5)
            ->map(fn (Deposit $deposit): array => [
                'customer' => $deposit->contract->customer->displayName(),
                'meta' => collect([$deposit->paymentMethod->name, $deposit->contract->number, $deposit->contract->returned_at === null ? null : 'rentré le '.Format::date($deposit->contract->returned_at)])->filter()->implode(' · '),
                'amount' => $deposit->remaining()->format(),
                'url' => ContractResource::getUrl('view', ['record' => $deposit->contract]),
            ])->values()->all();
    }

    /**
     * Véhicules disponibles maintenant dans les autres agences, par catégorie, en lecture
     * seule (3.1, Q37) : nombres seulement, aucune donnée client.
     *
     * @return array{agencies: list<string>, rows: list<array{category: string, counts: list<int>}>}
     */
    public function availableElsewhere(): array
    {
        if ($this->agencyId === null) {
            return ['agencies' => [], 'rows' => []];
        }

        $agencies = Agency::query()->where('is_active', true)->where('id', '!=', $this->agencyId)->orderBy('name')->get(['id', 'name']);
        $vehicles = Vehicle::query()->withoutGlobalScopes()->with('category:id,name')
            ->where('status', VehicleStatus::Available->value)
            ->whereIn('current_agency_id', $agencies->pluck('id')->all())
            ->get(['id', 'vehicle_category_id', 'current_agency_id']);

        $rows = $vehicles->groupBy(fn (Vehicle $vehicle): string => $vehicle->category->name ?? '—')
            ->sortKeys()
            ->map(fn ($group, string $category): array => [
                'category' => $category,
                'counts' => $agencies->map(fn (Agency $agency): int => $group->where('current_agency_id', $agency->id)->count())->values()->all(),
            ])->values()->all();

        return ['agencies' => $agencies->pluck('name')->values()->all(), 'rows' => $rows];
    }

    /**
     * @param  list<TodayMovement>  $rows
     * @return list<TodayMovement>
     */
    private function sorted(array $rows): array
    {
        usort($rows, fn (TodayMovement $a, TodayMovement $b): int => [! $a->late, $a->at->getTimestamp()] <=> [! $b->late, $b->at->getTimestamp()]);

        return $rows;
    }

    /**
     * @return list<StatusDisplay>
     */
    private function riskNotes(Customer $customer): array
    {
        $risk = app(CustomerRiskGate::class);

        if ($risk->isBlacklisted($customer)) {
            return [StatusDisplay::from(RecommendationLevel::Blacklist)];
        }

        return $risk->isWatched($customer) ? [StatusDisplay::from(RecommendationLevel::Watch)] : [];
    }

    /**
     * @return list<StatusDisplay>
     */
    private function documentNotes(Reservation|Contract $document): array
    {
        $vehicle = $document->vehicle;

        if ($vehicle === null) {
            return [];
        }

        $guard = app(DepartureGuard::class);

        if ($guard->missingOn($vehicle, $document->starts_at) !== []) {
            return [new StatusDisplay('Document du véhicule non valide au départ', '!', Tone::Danger)];
        }

        return $guard->expiringDuring($vehicle, $document->starts_at, $document->ends_at) !== []
            ? [new StatusDisplay('Document du véhicule à échéance pendant la location', '▲', Tone::Warning)]
            : [];
    }

    /**
     * @param  list<int>  $contractIds
     */
    private function loadPendingDiscounts(array $contractIds): void
    {
        if ($contractIds === []) {
            return;
        }

        $this->pendingDiscounts = ApprovalRequest::query()
            ->where('type', ApprovalType::Discount->value)
            ->where('status', ApprovalStatus::Pending->value)
            ->where('subject_type', (new Contract)->getMorphClass())
            ->whereIn('subject_id', $contractIds)
            ->pluck('subject_id')
            ->mapWithKeys(fn (mixed $id): array => [(int) $id => true])
            ->all();
    }

    private function approvalTypeLabel(ApprovalType $type): string
    {
        return match ($type) {
            ApprovalType::Discount => 'Remise',
            ApprovalType::Retention => 'Retenue',
            ApprovalType::BlacklistOverride => 'Dérogation',
            ApprovalType::Blacklist => 'Liste noire',
            ApprovalType::Transfer => 'Transfert',
        };
    }

    private function todayHours(Agency $agency): ?string
    {
        $day = strtolower($this->now->locale('en')->dayName);

        foreach ($agency->locations()->where('is_active', true)->get() as $location) {
            $ranges = $location->openingHours()->toArray()[$day] ?? null;

            if (is_array($ranges)) {
                return $ranges === []
                    ? 'fermée aujourd’hui'
                    : 'ouverte '.implode(', ', array_map(fn (array $range): string => "de {$range['open']} à {$range['close']}", $ranges));
            }
        }

        return null;
    }
}
