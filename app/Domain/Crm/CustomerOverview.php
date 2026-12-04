<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\Billing\InvoiceBalance;
use App\Enums\ContractStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\DamageFile;
use App\Models\Deposit;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\User;
use App\Settings\PricingSettings;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\PresentsStatus;
use App\Support\Ui\StatusPresenter;
use App\Support\Ui\VehicleIllustration;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Vue d'ensemble d'un client sur sa fiche (K-02, BO-Client-Fiche) : chiffres (locations,
 * chiffre d'affaires sur 12 mois, impayés, retards, sinistres) et liste chronologique des
 * réservations, contrats et factures, avec leurs cautions et leurs dossiers de dommage.
 *
 * Portée (RG-13) : l'utilisateur d'agence ne voit que les documents de ses agences ; le
 * super admin et l'admin voient les 4 agences. Les documents sont lus sans AgencyScope
 * (qui dépend de l'utilisateur connecté) : l'agence est filtrée ici pour l'utilisateur
 * passé en paramètre, comme dans CustomerRecordAccess.
 *
 * Aucune nouvelle règle : statuts affichés par StatusPresenter, reste dû par
 * InvoiceBalance, retard au-delà de la tolérance de restitution (`pricing.late_tolerance_minutes`).
 * Chiffre d'affaires : HT des factures validées, émises ou créditées sur 12 mois glissants
 * (date de validation), net des avoirs de la même période (comme D64).
 *
 * @phpstan-type Figures array{rentals: int, revenue: Money, unpaid: Money, late: int, damages: int, scoped: bool}
 * @phpstan-type Entry array{kind: 'reservation'|'contract'|'invoice', model: Reservation|Contract|Invoice, title: string, details: string, status: PresentsStatus, notes: list<string>, image: array{kind: string, color: string, alt: string}|null, at: CarbonImmutable}
 */
final class CustomerOverview
{
    /** Documents listés au plus, par type ; au-delà, la fiche indique le nombre total. */
    public const LIMIT = 30;

    public function __construct(private readonly PricingSettings $pricing) {}

    /**
     * @return Figures
     */
    public function figures(Customer $customer, User $viewer): array
    {
        $since = CarbonImmutable::now()->subMonths(12);

        $contracts = $this->scoped($viewer, Contract::query())->where('customer_id', $customer->id)
            ->where('status', '!=', ContractStatus::Cancelled)
            ->get(['id', 'status', 'ends_at', 'returned_at']);

        $revenue = Money::zero();
        $unpaid = Money::zero();

        $invoices = $this->scoped($viewer, Invoice::query())->where('customer_id', $customer->id)
            ->whereIn('status', [InvoiceStatus::Validated, InvoiceStatus::Issued, InvoiceStatus::Credited])
            ->get();

        foreach ($invoices as $invoice) {
            if ($invoice->validated_at !== null && $invoice->validated_at->greaterThanOrEqualTo($since)) {
                $revenue = $invoice->type === InvoiceType::CreditNote
                    ? $revenue->minus($invoice->total_excl_tax_amount)
                    : $revenue->plus($invoice->total_excl_tax_amount);
            }

            if (InvoiceBalance::canReceive($invoice)
                && in_array($invoice->payment_status, [PaymentStatus::Unpaid, PaymentStatus::PartiallyPaid], true)
                && InvoiceBalance::remaining($invoice)->isPositive()) {
                $unpaid = $unpaid->plus(InvoiceBalance::remaining($invoice));
            }
        }

        return [
            'rentals' => $contracts->count(),
            'revenue' => $revenue,
            'unpaid' => $unpaid,
            'late' => $contracts->filter(fn (Contract $contract): bool => $this->isLate($contract))->count(),
            'damages' => DamageFile::query()->whereIn('contract_id', $contracts->pluck('id'))->count(),
            'scoped' => ! $viewer->canActOnAllAgencies(),
        ];
    }

    /**
     * Réservations (hors celles transformées en contrat, montrées par leur contrat),
     * contrats et factures sans contrat, du plus récent au plus ancien.
     *
     * @return array{entries: list<Entry>, total: int}
     */
    public function documents(Customer $customer, User $viewer): array
    {
        $reservations = $this->scoped($viewer, Reservation::query())->where('customer_id', $customer->id)
            ->where('status', '!=', ReservationStatus::Converted)
            ->with(['vehicle.category', 'category', 'agency'])
            ->latest('starts_at')->latest('id');
        $contracts = $this->scoped($viewer, Contract::query())->where('customer_id', $customer->id)
            ->with(['vehicle.category', 'agency'])
            ->latest('starts_at')->latest('id');
        $invoices = $this->scoped($viewer, Invoice::query())->where('customer_id', $customer->id)
            ->where('status', '!=', InvoiceStatus::Draft);
        $deposits = $this->scoped($viewer, Deposit::query())->where('customer_id', $customer->id)->get();

        $total = (clone $reservations)->count() + (clone $contracts)->count() + (clone $invoices)->whereNull('contract_id')->count();

        $contractRows = $contracts->limit(self::LIMIT)->get();
        /** @var Collection<int, Collection<int, Invoice>> $invoicesByContract */
        $invoicesByContract = (clone $invoices)->whereIn('contract_id', $contractRows->pluck('id'))->orderBy('id')->get()->groupBy('contract_id');
        $damagesByContract = DamageFile::query()->whereIn('contract_id', $contractRows->pluck('id'))->get()->countBy('contract_id');

        $entries = [];

        foreach ($reservations->limit(self::LIMIT)->get() as $reservation) {
            $entries[] = [
                'kind' => 'reservation',
                'model' => $reservation,
                'title' => $reservation->number.' · '.($reservation->vehicle !== null
                    ? $reservation->vehicle->brand.' '.$reservation->vehicle->model
                    : ($reservation->category->name ?? 'Catégorie')),
                'details' => $this->period($reservation->starts_at, $reservation->ends_at)
                    .' · '.($reservation->agency->name ?? '—')
                    .' · '.Format::money($reservation->estimated_total_amount),
                'status' => $reservation->status,
                'notes' => [],
                'image' => $reservation->vehicle !== null
                    ? VehicleIllustration::for($reservation->vehicle)
                    : ['kind' => VehicleIllustration::kind($reservation->category->name ?? null), 'color' => VehicleIllustration::DEFAULT_COLOR, 'alt' => 'Catégorie '.($reservation->category->name ?? '')],
                'at' => $reservation->starts_at,
            ];
        }

        foreach ($contractRows as $contract) {
            $notes = $this->contractNotes(
                $invoicesByContract->get($contract->id) ?? collect(),
                $deposits->where('contract_id', $contract->id),
                (int) ($damagesByContract->get($contract->id) ?? 0),
            );

            $returned = $contract->returned_at !== null && ! $contract->returned_at->isSameDay($contract->ends_at)
                ? ' (retour le '.$contract->returned_at->timezone((string) config('app.timezone'))->format('d/m').')'
                : '';

            $entries[] = [
                'kind' => 'contract',
                'model' => $contract,
                'title' => $contract->number.' · '.$contract->vehicle->brand.' '.$contract->vehicle->model,
                'details' => $this->period($contract->starts_at, $contract->ends_at).$returned.' · '.($contract->agency->name ?? '—'),
                'status' => StatusPresenter::contract($contract),
                'notes' => $notes,
                'image' => VehicleIllustration::for($contract->vehicle),
                'at' => $contract->starts_at,
            ];
        }

        foreach ((clone $invoices)->whereNull('contract_id')->with('agency')->latest('validated_at')->latest('id')->limit(self::LIMIT)->get() as $invoice) {
            $entries[] = [
                'kind' => 'invoice',
                'model' => $invoice,
                'title' => ($invoice->number ?? '—').' · '.$invoice->type->label(),
                'details' => Format::date($invoice->validated_at).' · '.$invoice->agency->name.' · '.Format::money($invoice->total_due_amount),
                'status' => StatusPresenter::invoice($invoice),
                'notes' => [],
                'image' => null,
                'at' => $invoice->validated_at ?? $invoice->created_at ?? CarbonImmutable::now(),
            ];
        }

        usort($entries, fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return ['entries' => $entries, 'total' => $total];
    }

    /**
     * Factures du contrat et leur statut, cautions, nombre de dossiers de dommage.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, Deposit>  $deposits
     * @return list<string>
     */
    private function contractNotes(Collection $invoices, Collection $deposits, int $damages): array
    {
        $notes = $invoices
            ->map(fn (Invoice $invoice): string => ($invoice->number ?? $invoice->type->label()).' '.mb_strtolower(StatusPresenter::invoice($invoice)->label()))
            ->values()->all();

        foreach ($deposits as $deposit) {
            $notes[] = 'caution '.Format::money($deposit->amount_received).' '.mb_strtolower(StatusPresenter::deposit($deposit)->label());
        }

        if ($damages > 0) {
            $notes[] = $damages.' '.($damages > 1 ? 'sinistres' : 'sinistre');
        }

        return $notes;
    }

    /**
     * Retour en retard : rendu après l'heure prévue au-delà de la tolérance, ou contrat
     * en cours dont l'heure de retour prévue est dépassée de plus que la tolérance.
     */
    private function isLate(Contract $contract): bool
    {
        $limit = $contract->ends_at->addMinutes(max(0, $this->pricing->late_tolerance_minutes));

        if ($contract->returned_at !== null) {
            return $contract->returned_at->greaterThan($limit);
        }

        return $contract->status === ContractStatus::Active && CarbonImmutable::now()->greaterThan($limit);
    }

    private function period(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $timezone = (string) config('app.timezone');
        $from = $start->timezone($timezone);
        $to = $end->timezone($timezone);

        return ($from->year === $to->year ? $from->format('d/m') : $from->format('d/m/Y')).' → '.$to->format('d/m/Y');
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function scoped(User $viewer, Builder $query): Builder
    {
        $query->withoutGlobalScopes();

        return $viewer->canActOnAllAgencies()
            ? $query
            : $query->whereIn($query->getModel()->qualifyColumn('agency_id'), $viewer->authorizedAgencyIds());
    }
}
