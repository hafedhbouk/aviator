<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Photo du véhicule au départ ou à l'arrivée d'un transfert (lot E7), réencodée et rangée
 * sur le disque privé, servie après la policy du transfert.
 *
 * @property int $id
 * @property int $transfer_id
 * @property string $stage « departure » ou « arrival »
 * @property string $path
 * @property int $size_bytes
 * @property string $sha256
 * @property int $width
 * @property int $height
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['transfer_id', 'stage', 'path', 'size_bytes', 'sha256', 'width', 'height', 'created_by'])]
class TransferPhoto extends Model
{
    public const DEPARTURE = 'departure';

    public const ARRIVAL = 'arrival';

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Transfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }
}
