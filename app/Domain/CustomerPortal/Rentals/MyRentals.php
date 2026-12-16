<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Rentals;

use App\Domain\CustomerPortal\Catalogue\CatalogueAgency;
use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Reviews\MyReviews;
use App\Domain\Rental\Documents\ContractDocuments;
use App\Enums\ContractStatus;
use App\Enums\CustomerRequestStatus;
use App\Enums\CustomerRequestType;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\CustomerRequest;
use App\Models\Deposit;
use App\Models\Inspection;
use App\Models\Reservation;
use App\Models\VehicleCategory;
use App\Support\Files\PublicFiles;
use App\Support\Ui\VehicleIllustration;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * « Mes locations » (C-Locations, L-13, L-14) : réservations et contrats de la fiche
 * rattachée au compte connecté, et leurs documents.
 *
 * Toute lecture passe par CustomerPortal::owned (RG-19, D110) : sans compte rattaché, aucune
 * ligne. Les documents s'adressent par l'ULID du contrat, jamais par son identifiant ni son
 * numéro (adresses non devinables) ; un contrat d'un autre client est introuvable (scénario 18).
 *
 * - À venir : réservations en attente ou confirmées (les brouillons du comptoir restent internes).
 * - En cours : contrats ouverts ; contrat en PDF dès le départ validé, état des lieux de
 *   départ une fois son exemplaire signé figé (D43) ; prolongation à demander (L-15) ou
 *   demande en cours.
 * - Passées : contrats rendus ou clôturés, réservations annulées, expirées ou non honorées.
 */
final class MyRentals
{
    public const TAB_UPCOMING = 'a-venir';

    public const TAB_CURRENT = 'en-cours';

    public const TAB_PAST = 'passees';

    /** Passées affichées ; les plus anciennes sont seulement comptées. */
    public const PAST_LIMIT = 20;

    private const UPCOMING = [ReservationStatus::Pending, ReservationStatus::Confirmed];

    private const CLOSED_RESERVATIONS = [ReservationStatus::Cancelled, ReservationStatus::Expired, ReservationStatus::NoShow];

    private const CURRENT = [ContractStatus::Draft, ContractStatus::Active];

    private const PAST_CONTRACTS = [ContractStatus::Returned, ContractStatus::Closed];

    /** Contrat signé au départ : son PDF est remis au client. */
    private const SIGNED = [ContractStatus::Active, ContractStatus::Returned, ContractStatus::Closed];

    /** @var array<int, CatalogueAgency> */
    private array $agencies = [];

    /** @var array<int, CarbonImmutable> contrat => retour demandé, demande ouverte */
    private array $extensions = [];

    /** @var list<int> contrats clôturés déjà notés (L-19) */
    private array $reviewed = [];

    public function __construct(
        private readonly CustomerPortal $portal,
        private readonly ContractDocuments $documents,
        private readonly MyReviews $reviews,
    ) {}

    public function overview(?CarbonImmutable $now = null): RentalsOverview
    {
        $now ??= CarbonImmutable::now();

        $reservations = $this->portal->owned(Reservation::class)
            ->with('category')
            ->whereIn('status', array_map(fn (ReservationStatus $s): string => $s->value, [...self::UPCOMING, ...self::CLOSED_RESERVATIONS]))
            ->get();

        $contracts = $this->portal->owned(Contract::class)
            ->with(['category', 'vehicle' => fn ($query) => $query->withoutGlobalScopes()])
            ->whereIn('status', array_map(fn (ContractStatus $s): string => $s->value, [...self::CURRENT, ...self::PAST_CONTRACTS]))
            ->get();

        $this->loadAgencies($reservations, $contracts);
        $signedInspections = $this->signedDepartureInspections($contracts);
        $deposits = $this->deposits($contracts);
        $this->extensions = $this->openExtensions($contracts);
        $this->reviewed = $this->reviews->reviewedContractIds(
            $contracts->filter(fn (Contract $c): bool => $c->status === ContractStatus::Closed)->modelKeys(),
        );

        $upcoming = $reservations
            ->filter(fn (Reservation $r): bool => in_array($r->status, self::UPCOMING, true))
            ->sortBy('starts_at')
            ->map(fn (Reservation $r): RentalCard => $this->reservationCard($r))
            ->values()->all();

        $current = $contracts
            ->filter(fn (Contract $c): bool => in_array($c->status, self::CURRENT, true))
            ->sortBy('starts_at')
            ->map(fn (Contract $c): RentalCard => $this->contractCard($c, $now, in_array($c->id, $signedInspections, true), $deposits[$c->id] ?? null))
            ->values()->all();

        $past = collect([
            ...$contracts
                ->filter(fn (Contract $c): bool => in_array($c->status, self::PAST_CONTRACTS, true))
                ->map(fn (Contract $c): RentalCard => $this->contractCard($c, $now, in_array($c->id, $signedInspections, true), $deposits[$c->id] ?? null)),
            ...$reservations
                ->filter(fn (Reservation $r): bool => in_array($r->status, self::CLOSED_RESERVATIONS, true))
                ->map(fn (Reservation $r): RentalCard => $this->reservationCard($r)),
        ])->sortByDesc(fn (RentalCard $card): int => $card->startsAt->getTimestamp())->values();

        return new RentalsOverview(
            upcoming: $upcoming,
            current: $current,
            past: $past->take(self::PAST_LIMIT)->all(),
            olderCount: max(0, $past->count() - self::PAST_LIMIT),
        );
    }

    /** Contrat en PDF, pour son seul titulaire, une fois signé au départ (L-14). */
    public function contractPdf(string $publicId): ?RentalDocument
    {
        $contract = $this->signedContract($publicId);

        return $contract === null
            ? null
            : new RentalDocument("contrat-{$contract->number}", bytes: $this->documents->contractPdf($contract));
    }

    /** État des lieux de départ : l'exemplaire signé figé (D43), jamais un brouillon. */
    public function departureInspection(string $publicId): ?RentalDocument
    {
        $contract = $this->signedContract($publicId);

        if ($contract === null) {
            return null;
        }

        $path = Inspection::query()
            ->where('contract_id', $contract->id)
            ->where('type', InspectionType::Departure->value)
            ->whereNotNull('signed_pdf_path')
            ->value('signed_pdf_path');

        return is_string($path) ? new RentalDocument("etat-des-lieux-depart-{$contract->number}", path: $path) : null;
    }

    private function signedContract(string $publicId): ?Contract
    {
        return $this->portal->owned(Contract::class)
            ->where('ulid', strtolower($publicId))
            ->whereIn('status', array_map(fn (ContractStatus $s): string => $s->value, self::SIGNED))
            ->first();
    }

    private function reservationCard(Reservation $reservation): RentalCard
    {
        $category = $reservation->category;
        $upcoming = in_array($reservation->status, self::UPCOMING, true);
        $changes = app(ReservationChanges::class);

        return new RentalCard(
            number: $reservation->number,
            status: $reservation->status,
            vehicle: $category === null ? 'Véhicule' : "{$category->name} ou similaire",
            plate: null,
            illustration: VehicleIllustration::kind($category?->name),
            color: VehicleIllustration::DEFAULT_COLOR,
            photoUrl: $this->photo($category),
            agency: $this->agency($reservation->agency_id),
            returnAgency: $this->agency($reservation->return_agency_id),
            startsAt: $reservation->starts_at,
            endsAt: $reservation->ends_at,
            expiresAt: $reservation->status === ReservationStatus::Pending ? $reservation->expires_at : null,
            changeId: $upcoming ? $reservation->ulid : null,
            changeDeadline: $upcoming && $changes->inDeadline($reservation) ? $changes->deadline($reservation) : null,
            changeDirect: $upcoming && $changes->direct($reservation),
            pendingChange: $upcoming ? ReservationChanges::openRequest($reservation)?->type : null,
        );
    }

    private function contractCard(Contract $contract, CarbonImmutable $now, bool $hasInspection, ?Deposit $deposit): RentalCard
    {
        $vehicle = $contract->vehicle;
        $returnAgency = $this->agency($contract->return_agency_id);
        $open = in_array($contract->status, self::CURRENT, true);
        $active = $contract->status === ContractStatus::Active;
        $signed = in_array($contract->status, self::SIGNED, true);

        return new RentalCard(
            number: $contract->number,
            status: $contract->status,
            vehicle: $vehicle === null ? ($contract->category->name ?? 'Véhicule') : trim("{$vehicle->brand} {$vehicle->model}"),
            plate: $vehicle?->plate_number,
            illustration: VehicleIllustration::kind($contract->category?->name),
            color: VehicleIllustration::color($vehicle?->color),
            photoUrl: $this->photo($contract->category),
            agency: $this->agency($contract->agency_id),
            returnAgency: $returnAgency,
            startsAt: $contract->departed_at ?? $contract->starts_at,
            endsAt: $contract->returned_at ?? $contract->ends_at,
            publicId: $contract->ulid,
            hasContractPdf: $signed,
            hasDepartureInspection: $signed && $hasInspection,
            progressPercent: $active ? self::progress($contract->departed_at ?? $contract->starts_at, $contract->ends_at, $now) : null,
            returnNote: $open ? self::returnNote($contract, $this->agency($contract->agency_id), $returnAgency, $now) : null,
            depositAmount: $deposit?->amount_received,
            depositReceivedAt: $deposit?->received_at,
            canRequestExtension: $active && ! isset($this->extensions[$contract->id]) && $contract->ends_at->greaterThan($now),
            pendingExtensionUntil: $active ? ($this->extensions[$contract->id] ?? null) : null,
            canReview: $contract->status === ContractStatus::Closed && ! in_array($contract->id, $this->reviewed, true),
        );
    }

    /** Part écoulée de la location, de 0 à 100. */
    private static function progress(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $now): int
    {
        $total = $to->getTimestamp() - $from->getTimestamp();

        if ($total <= 0) {
            return 100;
        }

        return max(0, min(100, intdiv(100 * ($now->getTimestamp() - $from->getTimestamp()), $total)));
    }

    private static function returnNote(Contract $contract, CatalogueAgency $departure, CatalogueAgency $agency, CarbonImmutable $now): string
    {
        $where = "à l'agence de {$agency->city}";

        if ($contract->status === ContractStatus::Draft) {
            return "Départ en préparation à l'agence de {$departure->city}.";
        }

        if ($contract->ends_at->lessThan($now)) {
            return "Retour prévu dépassé : rapportez le véhicule {$where} ou appelez-la.";
        }

        $days = (int) $now->startOfDay()->diffInDays($contract->ends_at->startOfDay());
        $time = $contract->ends_at->format('H:i');

        return match ($days) {
            0 => "Retour aujourd'hui à {$time}, {$where}.",
            1 => "Retour demain à {$time}, {$where}.",
            default => "Retour dans {$days} jours, {$where}.",
        };
    }

    private function photo(?VehicleCategory $category): ?string
    {
        return $category?->photo_path !== null && PublicFiles::hasAllowedShape($category->photo_path)
            ? route('public-files.show', ['path' => $category->photo_path], absolute: false)
            : null;
    }

    private function agency(int $id): CatalogueAgency
    {
        return $this->agencies[$id] ?? new CatalogueAgency('', 'Agence', 'votre agence');
    }

    /**
     * @param  Collection<int, Reservation>  $reservations
     * @param  Collection<int, Contract>  $contracts
     */
    private function loadAgencies(Collection $reservations, Collection $contracts): void
    {
        $ids = array_unique([
            ...$reservations->pluck('agency_id')->all(),
            ...$reservations->pluck('return_agency_id')->all(),
            ...$contracts->pluck('agency_id')->all(),
            ...$contracts->pluck('return_agency_id')->all(),
        ]);

        $this->agencies = [];

        foreach (Agency::query()->whereIn('id', $ids)->get() as $agency) {
            $this->agencies[$agency->id] = new CatalogueAgency($agency->code, $agency->name, $agency->city, $agency->phone, $agency->address);
        }
    }

    /**
     * @param  Collection<int, Contract>  $contracts
     * @return list<int> contrats dont l'état des lieux de départ signé est figé
     */
    private function signedDepartureInspections(Collection $contracts): array
    {
        if ($contracts->isEmpty()) {
            return [];
        }

        return Inspection::query()
            ->whereIn('contract_id', $contracts->modelKeys())
            ->where('type', InspectionType::Departure->value)
            ->whereNotNull('signed_pdf_path')
            ->pluck('contract_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @param  Collection<int, Contract>  $contracts
     * @return array<int, CarbonImmutable> retour demandé par contrat, demande de prolongation ouverte (L-15)
     */
    private function openExtensions(Collection $contracts): array
    {
        $active = $contracts->filter(fn (Contract $c): bool => $c->status === ContractStatus::Active);

        if ($active->isEmpty()) {
            return [];
        }

        $open = [];

        foreach (CustomerRequest::query()->withoutGlobalScopes()
            ->whereIn('contract_id', $active->modelKeys())
            ->where('type', CustomerRequestType::Extension->value)
            ->where('status', CustomerRequestStatus::Open->value)
            ->orderBy('id')->get() as $request) {
            $endsAt = $request->requestedEndsAt();

            if ($request->contract_id !== null && $endsAt !== null) {
                $open[$request->contract_id] = $endsAt;
            }
        }

        return $open;
    }

    /**
     * @param  Collection<int, Contract>  $contracts
     * @return array<int, Deposit> caution la plus récente de chaque contrat
     */
    private function deposits(Collection $contracts): array
    {
        if ($contracts->isEmpty()) {
            return [];
        }

        $deposits = [];

        foreach ($this->portal->owned(Deposit::class)->whereIn('contract_id', $contracts->modelKeys())->orderBy('received_at')->get() as $deposit) {
            $deposits[$deposit->contract_id] = $deposit;
        }

        return $deposits;
    }
}
