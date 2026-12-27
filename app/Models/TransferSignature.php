<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Signature d'un transfert (complément « Évolutions du parc », C5c) : l'agent ou le convoyeur,
 * au départ ou à l'arrivée. Image réencodée sur le disque privé (servie après la policy du
 * transfert), ou motif de l'absence (Q152). Écrite uniquement par SignTransfer.
 *
 * @property int $id
 * @property int $transfer_id
 * @property string $stage « departure » ou « arrival »
 * @property string $role « agent » ou « driver »
 * @property string $signer_name
 * @property string|null $path
 * @property string|null $sha256
 * @property string|null $missing_reason
 * @property int|null $recorded_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['transfer_id', 'stage', 'role', 'signer_name', 'path', 'sha256', 'missing_reason', 'recorded_by'])]
class TransferSignature extends Model
{
    use AuditsChanges;

    public const DEPARTURE = TransferPhoto::DEPARTURE;

    public const ARRIVAL = TransferPhoto::ARRIVAL;

    public const AGENT = 'agent';

    public const DRIVER = 'driver';

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    public function isComplete(): bool
    {
        return $this->path !== null || $this->missing_reason !== null;
    }

    /**
     * @return BelongsTo<Transfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }
}
