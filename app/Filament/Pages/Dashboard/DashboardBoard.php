<?php

declare(strict_types=1);

namespace App\Filament\Pages\Dashboard;

use App\Domain\Billing\Payments\UnpaidInvoices;
use App\Enums\ContractStatus;
use App\Enums\FinancingType;
use App\Enums\VehicleDocumentType;
use App\Enums\VehicleStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\VehicleFinancings\VehicleFinancingResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Contract;
use App\Models\FinancingInstallment;
use App\Models\VehicleDocument;
use App\Models\VehicleFinancing;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\StatusDisplay;
use App\Support\Ui\Tone;
use Carbon\CarbonImmutable;

/**
 * Cartes du tableau de bord du super admin et de l'admin du siège qui ne dépendent pas des
 * statistiques de la phase 9 (décision C5) : « Retards et échéances » (I-22, 30 jours),
 * « Loyers de leasing du mois » et « Impayés à relancer » (BO-Dashboard-Admin).
 * Lecture seule ; la portée par agence des requêtes s'applique.
 */
final class DashboardBoard
{
    public const WINDOW_DAYS = 30;

    private CarbonImmutable $today;

    public function __construct()
    {
        $this->today = CarbonImmutable::now((string) config('app.timezone'))->startOfDay();
    }

    public function period(): string
    {
        return $this->today->locale('fr')->isoFormat('MMMM YYYY');
    }

    /**
     * Retours en retard, puis échéances des 30 prochains jours (assurance, visite technique,
     * fin de leasing), les plus proches d'abord.
     *
     * @return list<array{label: string, detail: string, delay: StatusDisplay, url: string, sort: int}>
     */
    public function deadlines(): array
    {
        $now = CarbonImmutable::now();
        $limit = $this->today->addDays(self::WINDOW_DAYS);
        $items = [];

        foreach (Contract::query()->with(['customer', 'vehicle'])->where('status', ContractStatus::Active->value)->where('ends_at', '<', $now)->orderBy('ends_at')->limit(10)->get() as $contract) {
            $hours = (int) $contract->ends_at->diffInHours($now);
            $items[] = [
                'label' => 'Retour en retard · '.$contract->number,
                'detail' => $contract->vehicle->label().' · '.$contract->customer->displayName(),
                'delay' => new StatusDisplay($hours < 24 ? $hours.' h' : intdiv($hours, 24).' j', '!', Tone::Danger),
                'url' => ContractResource::getUrl('view', ['record' => $contract]),
                'sort' => -$hours,
            ];
        }

        $documents = VehicleDocument::query()->with('vehicle')
            ->whereIn('type', [VehicleDocumentType::Insurance->value, VehicleDocumentType::TechnicalInspection->value])
            ->whereNotNull('valid_until')
            ->whereHas('vehicle', fn ($query) => $query->where('status', '!=', VehicleStatus::Retired->value))
            ->get()
            ->groupBy(fn (VehicleDocument $document): string => $document->vehicle_id.'-'.$document->type->value)
            ->map(fn ($group) => $group->sortByDesc('valid_until')->first());

        foreach ($documents as $document) {
            $due = $document->valid_until;
            if ($due === null || $due->lessThan($this->today) || $due->greaterThan($limit)) {
                continue;
            }

            $items[] = $this->due($document->type->label().' · '.$document->vehicle->label(), 'Échéance le '.Format::date($due), $due, VehicleResource::getUrl('view', ['record' => $document->vehicle]));
        }

        foreach (VehicleFinancing::query()->with('vehicle')->where('type', FinancingType::Leasing->value)->whereNull('outcome')->whereBetween('ends_on', [$this->today, $limit])->get() as $financing) {
            $items[] = $this->due('Fin du leasing · '.$financing->vehicle->label(), 'Le '.Format::date($financing->ends_on), $financing->ends_on, VehicleFinancingResource::getUrl('view', ['record' => $financing]));
        }

        usort($items, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_slice($items, 0, 8);
    }

    /**
     * Loyers de leasing et mensualités du mois (B-12) : pointés, à pointer, total HT.
     *
     * @return array{count: int, paid: int, toPoint: int, total: string}
     */
    public function monthInstallments(): array
    {
        $installments = FinancingInstallment::query()
            ->whereBetween('due_date', [$this->today->startOfMonth(), $this->today->endOfMonth()])
            ->get();

        $total = $installments->reduce(fn (Money $sum, FinancingInstallment $installment): Money => $sum->plus($installment->amount_excl_tax), Money::zero());

        return [
            'count' => $installments->count(),
            'paid' => $installments->whereNotNull('paid_on')->count(),
            'toPoint' => $installments->whereNull('paid_on')->count(),
            'total' => $total->format(),
        ];
    }

    /**
     * Impayés par agence (E-07) : montant restant et nombre de factures échues depuis plus de 30 jours.
     *
     * @return list<array{agency: string, amount: string, overdue: int}>
     */
    public function unpaidByAgency(): array
    {
        $rows = [];

        foreach (app(UnpaidInvoices::class)->list() as $line) {
            $agency = $line['invoice']->agency->name ?? '—';
            $rows[$agency] ??= ['agency' => $agency, 'amount' => Money::zero(), 'overdue' => 0];
            $rows[$agency]['amount'] = $rows[$agency]['amount']->plus($line['remaining']);
            $rows[$agency]['overdue'] += $line['days_overdue'] > 30 ? 1 : 0;
        }

        ksort($rows);

        return array_values(array_map(fn (array $row): array => [...$row, 'amount' => $row['amount']->format()], $rows));
    }

    /**
     * @return array{label: string, detail: string, delay: StatusDisplay, url: string, sort: int}
     */
    private function due(string $label, string $detail, CarbonImmutable $due, string $url): array
    {
        $days = (int) $this->today->diffInDays($due->startOfDay());

        return [
            'label' => $label,
            'detail' => $detail,
            'delay' => new StatusDisplay($days === 0 ? 'aujourd’hui' : $days.' j', '▲', $days <= 7 ? Tone::Danger : Tone::Warning),
            'url' => $url,
            'sort' => $days,
        ];
    }
}
