<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message d'un fil de l'espace client (L-18) : du client (`user_id` vide) ou de l'agence.
 * Le client ne voit jamais le nom de l'utilisateur, seulement « Agence de … ».
 *
 * @property int $id
 * @property int $customer_message_id
 * @property int|null $user_id
 * @property string $body
 * @property CarbonImmutable $created_at
 * @property-read User|null $author
 */
#[Fillable(['customer_message_id', 'user_id', 'body'])]
class CustomerMessageReply extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** Message du client (et non de l'agence). */
    public function fromCustomer(): bool
    {
        return $this->user_id === null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
