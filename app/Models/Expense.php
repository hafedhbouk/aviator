<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Billing\ClosedPeriodGuard;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Enums\ExpenseNature;
use App\Enums\ExpenseStatus;
use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dépense (G-04, RG-17, E18) : source unique des charges d'un véhicule avec les échéances
 * de financement (D67). TVA recopiée de la pièce du fournisseur (D68). Un seul mois
 * d'imputation ; jamais supprimée, annulée avec motif. Document de l'agence (RG-13) ;
 * écrite uniquement par App\Domain\Expenses.
 *
 * @property int $id
 * @property int|null $vehicle_id
 * @property int $agency_id
 * @property int|null $supplier_id
 * @property ExpenseNature $nature
 * @property string|null $document_number
 * @property CarbonImmutable $spent_on
 * @property Money $amount_excl_tax
 * @property string $tax_rate pourcentage, 4 décimales (ex. « 19.0000 »)
 * @property Money $tax_amount
 * @property Money $amount_incl_tax
 * @property int|null $payment_method_id
 * @property CarbonImmutable $charge_month premier jour du mois d'imputation
 * @property string|null $file_path
 * @property string|null $description
 * @property int|null $maintenance_order_id
 * @property int|null $transfer_id
 * @property int|null $vehicle_document_id
 * @property ExpenseStatus $status
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'vehicle_id', 'agency_id', 'supplier_id', 'nature', 'document_number', 'spent_on', 'amount_excl_tax', 'tax_rate',
    'tax_amount', 'amount_incl_tax', 'payment_method_id', 'charge_month', 'file_path', 'description',
    'maintenance_order_id', 'transfer_id', 'vehicle_document_id', 'status', 'cancellation_reason', 'cancelled_at', 'cancelled_by', 'created_by',
])]
class Expense extends Model
{
    use AuditsChanges;
    use BelongsToAgency;

    /**
     * Filet de sécurité (RG-12, D73) : aucune écriture imputée à un mois clos, ni pour l'y
     * ajouter, ni pour l'en sortir ou la modifier, même hors des actions du domaine.
     */
    protected static function booted(): void
    {
        static::saving(function (Expense $expense): void {
            $guard = app(ClosedPeriodGuard::class);
            $months = array_filter([$expense->charge_month, $expense->exists ? $expense->getOriginal('charge_month') : null]);

            foreach ($months as $month) {
                if ($guard->isClosed($month)) {
                    throw ExpenseException::closedPeriod($month->format('m/Y'));
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nature' => ExpenseNature::class,
            'status' => ExpenseStatus::class,
            'spent_on' => 'immutable_date',
            'amount_excl_tax' => MoneyCast::class,
            'tax_amount' => MoneyCast::class,
            'amount_incl_tax' => MoneyCast::class,
            'charge_month' => 'immutable_date',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withoutGlobalScopes();
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * @return BelongsTo<MaintenanceOrder, $this>
     */
    public function maintenanceOrder(): BelongsTo
    {
        return $this->belongsTo(MaintenanceOrder::class)->withoutGlobalScopes();
    }

    /**
     * Transfert dont la dépense est un frais du trajet (C5e).
     *
     * @return BelongsTo<Transfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    /**
     * @return BelongsTo<VehicleDocument, $this>
     */
    public function vehicleDocument(): BelongsTo
    {
        return $this->belongsTo(VehicleDocument::class);
    }
}
