<?php

namespace App\Models;

use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Créance reprise de l'ancien système (phase 10, D100, Q110) : facture d'origine non soldée
 * à la bascule. Ce n'est **pas** une facture de l'application : ni numéro `AVI-`, ni journal
 * des ventes. Reste dû = montant dû à la bascule − encaissé (cumul tenu sous verrou par
 * App\Domain\Billing\LegacyReceivables\LegacyReceivableDesk). Portée par agence (RG-13).
 *
 * @property int $id
 * @property int $customer_id
 * @property int $agency_id
 * @property string $legacy_number
 * @property CarbonImmutable $legacy_date
 * @property CarbonImmutable|null $due_on
 * @property Money $invoice_amount
 * @property Money $amount_due
 * @property Money $amount_paid
 * @property string|null $comment
 * @property int|null $migration_run_id
 * @property int|null $created_by
 * @property-read Customer $customer
 * @property-read Agency $agency
 */
#[Fillable(['customer_id', 'agency_id', 'legacy_number', 'legacy_date', 'due_on', 'invoice_amount', 'amount_due', 'amount_paid', 'comment', 'migration_run_id', 'created_by'])]
class LegacyReceivable extends Model
{
    use AuditsChanges;
    use BelongsToAgency;

    /** Seul le cumul encaissé change après la reprise. */
    private const MUTABLE = ['amount_paid', 'updated_at'];

    protected static function booted(): void
    {
        static::updating(function (LegacyReceivable $receivable): void {
            if (array_diff(array_keys($receivable->getDirty()), self::MUTABLE) !== []) {
                throw new LogicException('Une créance reprise ne se modifie pas : seuls ses encaissements la soldent.');
            }
        });

        static::deleting(fn () => throw new LogicException('Une créance reprise ne se supprime pas.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'legacy_date' => 'immutable_date',
            'due_on' => 'immutable_date',
            'invoice_amount' => MoneyCast::class,
            'amount_due' => MoneyCast::class,
            'amount_paid' => MoneyCast::class,
        ];
    }

    public function remaining(): Money
    {
        return $this->amount_due->minus($this->amount_paid);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Agency, $this>
     */
    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    /**
     * @return HasMany<LegacyReceivableAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(LegacyReceivableAllocation::class);
    }

    /**
     * @return HasMany<LegacyReceivableReminder, $this>
     */
    public function reminders(): HasMany
    {
        return $this->hasMany(LegacyReceivableReminder::class);
    }
}
