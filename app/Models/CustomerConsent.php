<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Consentement aux messages commerciaux (K-07, D66) : un seul canal, la notification
 * push (lot 2). **Ajout seul** : la dernière entrée fait foi. Écrit uniquement par
 * App\Domain\Crm\Actions\RecordConsent.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $channel
 * @property bool $granted
 * @property CarbonImmutable $recorded_at
 * @property string $source
 * @property int|null $recorded_by
 */
#[Fillable(['customer_id', 'channel', 'granted', 'recorded_at', 'source', 'recorded_by'])]
class CustomerConsent extends Model
{
    public const UPDATED_AT = null;

    public const CHANNEL_PUSH = 'push';

    /** Sources (D66) : comptoir, import, espace client (lot 2). */
    public const SOURCES = ['counter' => 'au comptoir', 'import' => 'à l\'import', 'customer_portal' => 'dans l\'espace client'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Consentements en ajout seul (K-07) : aucune modification.'));
        static::deleting(fn () => throw new LogicException('Consentements en ajout seul (K-07) : aucune suppression.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'granted' => 'boolean',
            'recorded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
