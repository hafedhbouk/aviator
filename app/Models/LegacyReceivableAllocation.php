<?php

namespace App\Models;

use App\Support\Audit\AuditsChanges;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Imputation d'un encaissement sur une créance reprise (phase 10, D100). Ajout seul, écrite
 * sous verrou par App\Domain\Billing\LegacyReceivables\LegacyReceivableDesk ; ne compte plus
 * quand l'encaissement est annulé.
 *
 * @property int $id
 * @property int $payment_id
 * @property int $legacy_receivable_id
 * @property Money $amount
 * @property int|null $created_by
 * @property-read Payment $payment
 * @property-read LegacyReceivable $receivable
 */
#[Fillable(['payment_id', 'legacy_receivable_id', 'amount', 'created_by'])]
class LegacyReceivableAllocation extends Model
{
    use AuditsChanges;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Une imputation ne se modifie pas : l\'encaissement s\'annule avec un motif.'));
        static::deleting(fn () => throw new LogicException('Une imputation ne se supprime pas : l\'encaissement s\'annule avec un motif.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount' => MoneyCast::class];
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<LegacyReceivable, $this>
     */
    public function receivable(): BelongsTo
    {
        return $this->belongsTo(LegacyReceivable::class, 'legacy_receivable_id');
    }
}
