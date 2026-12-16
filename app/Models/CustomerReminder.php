<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Rappel déjà envoyé à un compte client (L-20, D120) : veille du départ (réservation) ou
 * veille du retour (contrat). Index unique : la tâche planifiée repasse sans doublon.
 * Écrit uniquement par App\Domain\Notifications\CustomerRentalNotices.
 *
 * @property int $id
 * @property int $customer_account_id
 * @property string $kind
 * @property int $subject_id
 * @property CarbonImmutable $sent_at
 */
#[Fillable(['customer_account_id', 'kind', 'subject_id', 'sent_at'])]
class CustomerReminder extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sent_at' => 'immutable_datetime'];
    }
}
