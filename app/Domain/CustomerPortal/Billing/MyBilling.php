<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Billing;

use App\Domain\Billing\Documents\InvoiceDocuments;
use App\Domain\Billing\Documents\ReceiptDocuments;
use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Rentals\RentalDocument;
use App\Enums\ContractStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Deposit;
use App\Models\DepositMovement;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Support\Ui\Format;
use App\Support\Ui\StatusDisplay;
use App\Support\Ui\Tone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * « Factures et cautions » (C-Factures, L-16, L-17) : factures émises et cautions de la
 * fiche rattachée au compte, et leurs documents.
 *
 * Toute lecture passe par CustomerPortal::owned (RG-19, D110) : sans compte rattaché, rien.
 * - Factures : seulement celles **émises** (émise, ou avoir émis sur elle) ; jamais un
 *   brouillon, une facture seulement validée ou annulée. PDF : l'exemplaire figé à
 *   l'émission s'il existe, sinon généré depuis la facture (rien n'est recalculé).
 *   Adresse : ULID de la facture.
 * - Cautions : montant, mode, statut (RG-08), chronologie, retenues avec motif et
 *   justificatif ; reçu de caution et justificatifs adressés par l'ULID du contrat.
 */
final class MyBilling
{
    private const ISSUED = [InvoiceStatus::Issued, InvoiceStatus::Credited];

    public function __construct(
        private readonly CustomerPortal $portal,
        private readonly InvoiceDocuments $invoiceDocuments,
        private readonly ReceiptDocuments $receipts,
    ) {}

    public function overview(): BillingOverview
    {
        $deposits = $this->portal->owned(Deposit::class)->orderByDesc('received_at')->get();
        $contracts = $this->portal->owned(Contract::class)
            ->with(['vehicle' => fn ($query) => $query->withoutGlobalScopes()])
            ->where(fn ($query) => $query
                ->whereIn('id', $deposits->pluck('contract_id')->all())
                ->orWhere('status', ContractStatus::Active->value))
            ->get()->keyBy('id');
        $methods = PaymentMethod::query()->whereIn('id', $deposits->pluck('payment_method_id')->all())->pluck('name', 'id');
        $cities = Agency::query()->pluck('city', 'id');
        $movements = DepositMovement::query()->whereIn('deposit_id', $deposits->modelKeys())->orderBy('created_at')->orderBy('id')->get()->groupBy('deposit_id');

        $depositCards = [];

        foreach ($deposits as $deposit) {
            $contract = $contracts->get($deposit->contract_id);

            if ($contract === null) {
                continue;
            }

            /** @var Collection<int, DepositMovement> $own */
            $own = $movements->get($deposit->id) ?? new Collection;
            $depositCards[] = $this->depositCard($deposit, $contract, (string) ($methods[$deposit->payment_method_id] ?? ''), (string) ($cities[$deposit->agency_id] ?? ''), $own);
        }

        return new BillingOverview($depositCards, [...$this->upcomingInvoices($contracts), ...$this->issuedInvoices($cities->all())]);
    }

    /** PDF d'une facture émise, pour son seul destinataire (L-16). */
    public function invoicePdf(string $publicId): ?RentalDocument
    {
        $invoice = $this->portal->owned(Invoice::class)
            ->where('ulid', strtolower($publicId))
            ->whereIn('status', array_map(fn (InvoiceStatus $s): string => $s->value, self::ISSUED))
            ->first();

        if ($invoice === null) {
            return null;
        }

        $name = str_replace('/', '-', (string) $invoice->number);

        return $invoice->issued_pdf_path !== null
            ? new RentalDocument($name, path: $invoice->issued_pdf_path)
            : new RentalDocument($name, bytes: $this->invoiceDocuments->invoicePdf($invoice));
    }

    /** Reçu de la caution d'un contrat du client (F-03). */
    public function depositReceipt(string $contractPublicId): ?RentalDocument
    {
        $deposit = $this->deposit($contractPublicId);

        return $deposit === null ? null : new RentalDocument($deposit->receipt_number, bytes: $this->receipts->depositPdf($deposit));
    }

    /** Justificatif d'une retenue sur la caution (L-17), servi au seul titulaire. */
    public function retentionFile(string $contractPublicId, int $movementId): ?RentalDocument
    {
        $deposit = $this->deposit($contractPublicId);

        if ($deposit === null) {
            return null;
        }

        $path = DepositMovement::query()
            ->where('deposit_id', $deposit->id)
            ->where('type', DepositMovement::RETENTION)
            ->whereKey($movementId)
            ->value('file_path');

        return is_string($path) ? new RentalDocument("justificatif-retenue-{$deposit->receipt_number}", path: $path) : null;
    }

    private function deposit(string $contractPublicId): ?Deposit
    {
        $contractId = $this->portal->owned(Contract::class)->where('ulid', strtolower($contractPublicId))->value('id');

        return $contractId === null ? null : $this->portal->owned(Deposit::class)->where('contract_id', $contractId)->first();
    }

    /**
     * @param  Collection<int, DepositMovement>  $movements
     */
    private function depositCard(Deposit $deposit, Contract $contract, string $method, string $city, Collection $movements): DepositCard
    {
        $timeline = [[
            'title' => 'Caution versée'.($city !== '' ? " à l'agence de {$city}" : ''),
            'meta' => Format::dateTime($deposit->received_at),
            'state' => 'done',
        ]];

        if ($contract->status === ContractStatus::Active) {
            $timeline[] = ['title' => 'Location en cours', 'meta' => 'retour prévu le '.Format::dateTime($contract->ends_at), 'state' => 'current'];
        } elseif ($contract->returned_at !== null) {
            $timeline[] = ['title' => 'Véhicule rendu', 'meta' => Format::dateTime($contract->returned_at), 'state' => 'done'];
        }

        $retentions = [];

        foreach ($movements as $movement) {
            $date = Format::date($movement->created_at === null ? null : CarbonImmutable::parse($movement->created_at));

            if ($movement->type === DepositMovement::RETENTION) {
                $timeline[] = ['title' => 'Retenue de '.Format::money($movement->amount), 'meta' => trim($date.' · '.($movement->reason ?? ''), ' ·'), 'state' => 'done'];
                $retentions[] = ['id' => $movement->id, 'amount' => $movement->amount, 'reason' => (string) $movement->reason, 'date' => $date, 'hasFile' => $movement->file_path !== null];
            } else {
                $timeline[] = ['title' => 'Restitution de '.Format::money($movement->amount), 'meta' => $date, 'state' => 'done'];
            }
        }

        $remaining = $deposit->remaining();

        if ($remaining->isPositive()) {
            $timeline[] = [
                'title' => 'Restitution de '.Format::money($remaining),
                'meta' => $contract->status === ContractStatus::Active ? 'au retour, si aucun frais' : 'à l\'agence',
                'state' => 'todo',
            ];
        } elseif ($retentions === [] && $movements->isNotEmpty()) {
            $timeline[array_key_last($timeline)]['title'] = 'Restituée en totalité';
            $timeline[array_key_last($timeline)]['meta'] .= ' · aucune retenue';
        }

        $vehicle = $contract->vehicle;

        return new DepositCard(
            publicId: $contract->ulid,
            amount: $deposit->amount_received,
            method: $method,
            contractNumber: $contract->number,
            vehicle: $vehicle === null ? '' : trim("{$vehicle->brand} {$vehicle->model}"),
            status: $deposit->status(),
            timeline: $timeline,
            retentions: $retentions,
        );
    }

    /**
     * Locations en cours : la facture est émise au retour.
     *
     * @param  Collection<int, Contract>  $contracts
     * @return list<InvoiceCard>
     */
    private function upcomingInvoices(Collection $contracts): array
    {
        return $contracts
            ->filter(fn (Contract $contract): bool => $contract->status === ContractStatus::Active)
            ->sortBy('starts_at')
            ->map(fn (Contract $contract): InvoiceCard => new InvoiceCard(
                title: 'Location en cours',
                meta: "{$contract->number} · facture émise au retour",
                status: new StatusDisplay('À venir', '◌', Tone::Neutral),
            ))->values()->all();
    }

    /**
     * @param  array<int, string>  $cities
     * @return list<InvoiceCard>
     */
    private function issuedInvoices(array $cities): array
    {
        $invoices = $this->portal->owned(Invoice::class)
            ->whereIn('status', array_map(fn (InvoiceStatus $s): string => $s->value, self::ISSUED))
            ->orderByDesc('issued_at')->orderByDesc('id')
            ->get();
        $numbers = Contract::query()->withoutGlobalScopes()->whereIn('id', $invoices->pluck('contract_id')->filter()->all())->pluck('number', 'id');

        return $invoices->map(fn (Invoice $invoice): InvoiceCard => new InvoiceCard(
            title: (string) $invoice->number,
            meta: implode(' · ', array_filter([
                $invoice->type === InvoiceType::Invoice ? null : $invoice->type->label(),
                Format::date($invoice->issued_at),
                $invoice->contract_id === null ? null : ($numbers[$invoice->contract_id] ?? null),
                $cities[$invoice->agency_id] ?? null,
            ])),
            status: match (true) {
                $invoice->type === InvoiceType::CreditNote => new StatusDisplay('Avoir', '↺', Tone::Info),
                $invoice->status === InvoiceStatus::Credited => $invoice->status,
                default => $invoice->payment_status,
            },
            amount: $invoice->total_due_amount,
            issuedAt: $invoice->issued_at,
            publicId: $invoice->ulid,
        ))->values()->all();
    }
}
