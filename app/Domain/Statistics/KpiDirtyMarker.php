<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

use App\Enums\VehicleStatus;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\FinancingInstallment;
use App\Models\Invoice;
use App\Models\Vehicle;
use App\Models\VehicleDocument;
use App\Models\VehicleFinancing;
use App\Models\VehicleMileageLog;
use App\Models\VehicleStatusLog;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Marquage des lignes de l'agrégat à recalculer (D79) : chaque écriture d'un document qui
 * alimente un indicateur marque `is_dirty` les mois qu'elle touche, pour la tâche de
 * 02:30. Branché sur les événements des modèles, il couvre toutes les actions du domaine
 * (facture validée, annulée ou avoir ; dépense ; échéance ; contrat ; statut ; kilométrage),
 * y compris les reprises et les corrections. Le marquage seul ne calcule rien.
 */
final class KpiDirtyMarker
{
    /** Au plus dix ans de mois marqués par écriture. */
    private const MAX_MONTHS = 120;

    public static function register(): void
    {
        Invoice::saved(fn (Invoice $invoice) => app(self::class)->invoice($invoice));
        Expense::saved(fn (Expense $expense) => app(self::class)->expense($expense));
        VehicleDocument::saved(fn (VehicleDocument $document) => app(self::class)->document($document));
        FinancingInstallment::saved(fn (FinancingInstallment $installment) => app(self::class)->installment($installment));
        VehicleFinancing::saved(fn (VehicleFinancing $financing) => app(self::class)->financing($financing));
        Contract::saved(fn (Contract $contract) => app(self::class)->contract($contract));
        Vehicle::saved(fn (Vehicle $vehicle) => app(self::class)->vehicle($vehicle));
        VehicleStatusLog::created(fn (VehicleStatusLog $log) => app(self::class)->statusLog($log));
        VehicleMileageLog::created(fn (VehicleMileageLog $log) => app(self::class)->mileageLog($log));
    }

    public function invoice(Invoice $invoice): void
    {
        if (! $invoice->wasRecentlyCreated && ! $invoice->wasChanged(['status', 'number', 'validated_at', 'total_excl_tax_amount', 'contract_id', 'credited_invoice_id'])) {
            return;
        }

        $source = $invoice->credited_invoice_id !== null
            ? Invoice::query()->withoutGlobalScopes()->find($invoice->credited_invoice_id)
            : $invoice;
        $vehicleId = $source?->contract_id !== null
            ? Contract::query()->withoutGlobalScopes()->whereKey($source->contract_id)->value('vehicle_id')
            : null;

        foreach (array_filter([$invoice->validated_at, self::original($invoice, 'validated_at')]) as $date) {
            $this->mark($vehicleId, $date);
        }
    }

    public function expense(Expense $expense): void
    {
        foreach ([[$expense->vehicle_id, $expense->charge_month, $expense->vehicle_document_id], [self::originalInt($expense, 'vehicle_id'), self::original($expense, 'charge_month'), self::originalInt($expense, 'vehicle_document_id')]] as [$vehicleId, $month, $documentId]) {
            $this->mark($vehicleId, $month);

            $document = $documentId !== null ? VehicleDocument::query()->find($documentId) : null;
            if ($document?->valid_from !== null && $document->valid_until !== null) {
                $this->markRange($vehicleId, $document->valid_from, $document->valid_until);
            }
        }
    }

    public function document(VehicleDocument $document): void
    {
        if ($document->wasRecentlyCreated || ! $document->wasChanged(['valid_from', 'valid_until', 'vehicle_id'])) {
            return;
        }

        foreach ([[$document->valid_from, $document->valid_until], [self::original($document, 'valid_from'), self::original($document, 'valid_until')]] as [$from, $until]) {
            if ($from !== null && $until !== null) {
                $this->markRange($document->vehicle_id, $from, $until);
            }
        }
    }

    public function installment(FinancingInstallment $installment): void
    {
        $vehicleId = VehicleFinancing::query()->withoutGlobalScopes()->whereKey($installment->vehicle_financing_id)->value('vehicle_id');

        $this->mark($vehicleId, $installment->charge_month);
        $this->mark($vehicleId, self::original($installment, 'charge_month'));
    }

    public function financing(VehicleFinancing $financing): void
    {
        // Mois de l'apport réparti : de la première à la dernière mensualité.
        $this->markRange($financing->vehicle_id, $financing->first_due_on, $financing->first_due_on->addMonthsNoOverflow(max(0, (int) $financing->installments_count - 1)));
    }

    public function contract(Contract $contract): void
    {
        if (! $contract->wasChanged(['departed_at', 'returned_at', 'status', 'vehicle_id']) || ($contract->departed_at === null && self::original($contract, 'departed_at') === null)) {
            return;
        }

        foreach (array_unique(array_filter([$contract->vehicle_id, self::originalInt($contract, 'vehicle_id')])) as $vehicleId) {
            $start = $contract->departed_at ?? self::original($contract, 'departed_at');
            if ($start !== null) {
                $this->markRange($vehicleId, $start, $contract->returned_at ?? CarbonImmutable::now());
            }
        }
    }

    public function vehicle(Vehicle $vehicle): void
    {
        if (! $vehicle->wasRecentlyCreated && ! $vehicle->wasChanged(['agency_id', 'vehicle_category_id', 'acquired_on', 'retired_on', 'purchase_amount', 'financing_mode', 'initial_contribution_amount', 'planned_holding_months'])) {
            return;
        }

        // Agence ou catégorie : reportées sur les lignes existantes dès maintenant.
        DB::table(MonthlyVehicleKpis::TABLE)->where('vehicle_id', $vehicle->id)->update([
            'agency_id' => $vehicle->agency_id,
            'vehicle_category_id' => $vehicle->vehicle_category_id,
            'is_dirty' => true,
        ]);

        // Mois déjà calculés depuis l'entrée au parc (y compris une date d'acquisition avancée).
        $in = collect([$vehicle->acquired_on, self::original($vehicle, 'acquired_on'), $vehicle->created_at])->filter()->min();
        if ($in !== null) {
            $months = DB::table(MonthlyVehicleKpis::TABLE)
                ->where('month', '>=', MonthlyVehicleKpis::monthStart($in)->toDateString())
                ->distinct()->pluck('month')
                ->push(MonthlyVehicleKpis::monthStart(CarbonImmutable::now())->toDateString());

            foreach ($months->unique() as $month) {
                $this->mark($vehicle->id, CarbonImmutable::parse((string) $month));
            }
        }
    }

    public function statusLog(VehicleStatusLog $log): void
    {
        // Une immobilisation précédente se termine ici : ses mois changent aussi.
        $previous = VehicleStatusLog::query()
            ->where('vehicle_id', $log->vehicle_id)
            ->where('id', '<>', $log->id)
            ->where('occurred_at', '<=', $log->occurred_at)
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->first(['occurred_at', 'to_status']);

        $immobilised = [VehicleStatus::Maintenance, VehicleStatus::Unavailable];
        $from = $previous !== null && in_array($previous->to_status, $immobilised, true) ? $previous->occurred_at : $log->occurred_at;

        $this->markRange($log->vehicle_id, $from, CarbonImmutable::now()->max($log->occurred_at));
    }

    public function mileageLog(VehicleMileageLog $log): void
    {
        $this->mark($log->vehicle_id, $log->recorded_at);
    }

    /** Marque les mois de `$from` à `$to` inclus (jamais au-delà du mois en cours). */
    public function markRange(?int $vehicleId, CarbonInterface $from, CarbonInterface $to): void
    {
        $current = MonthlyVehicleKpis::monthStart(CarbonImmutable::now());
        $month = MonthlyVehicleKpis::monthStart($from);
        $last = MonthlyVehicleKpis::monthStart($to)->min($current);

        for ($i = 0; $i < self::MAX_MONTHS && $month->lessThanOrEqualTo($last); $i++, $month = $month->addMonthNoOverflow()) {
            $this->mark($vehicleId, $month);
        }
    }

    public function mark(?int $vehicleId, ?CarbonInterface $date): void
    {
        if ($vehicleId === null || $date === null) {
            return;
        }

        $month = MonthlyVehicleKpis::monthStart($date);
        if ($month->greaterThan(MonthlyVehicleKpis::monthStart(CarbonImmutable::now()))) {
            return;
        }

        $vehicle = Vehicle::query()->withoutGlobalScopes()->whereKey($vehicleId)->first(['id', 'agency_id', 'vehicle_category_id']);
        if ($vehicle === null) {
            return;
        }

        $now = CarbonImmutable::now()->toDateTimeString();
        DB::table(MonthlyVehicleKpis::TABLE)->upsert([[
            'vehicle_id' => $vehicle->id,
            'month' => $month->toDateString(),
            'agency_id' => $vehicle->agency_id,
            'vehicle_category_id' => $vehicle->vehicle_category_id,
            'is_dirty' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['vehicle_id', 'month'], ['is_dirty', 'updated_at']);
    }

    private static function original(Model $model, string $attribute): ?CarbonImmutable
    {
        if ($model->wasRecentlyCreated || ! $model->wasChanged($attribute)) {
            return null;
        }

        $value = $model->getRawOriginal($attribute);

        return $value !== null ? CarbonImmutable::parse((string) $value) : null;
    }

    private static function originalInt(Model $model, string $attribute): ?int
    {
        if ($model->wasRecentlyCreated || ! $model->wasChanged($attribute)) {
            return null;
        }

        $value = $model->getRawOriginal($attribute);

        return $value !== null ? (int) $value : null;
    }
}
