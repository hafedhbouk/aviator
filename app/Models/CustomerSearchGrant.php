<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Accès temporaire d'un utilisateur à la fiche d'un client (D11, D60, Q64), ouvert par
 * une recherche exacte ou une création au comptoir. Écrit uniquement par
 * App\Domain\Crm\CustomerRecordAccess.
 *
 * @property int $id
 * @property int $user_id
 * @property int $customer_id
 * @property CarbonImmutable $expires_at
 */
#[Fillable(['user_id', 'customer_id', 'expires_at'])]
class CustomerSearchGrant extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime'];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeValid(Builder $query): void
    {
        $query->where('expires_at', '>', CarbonImmutable::now());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
