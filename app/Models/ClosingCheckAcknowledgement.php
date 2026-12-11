<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Contrôle « À vérifier » de la clôture mensuelle coché par un utilisateur (E26, D89) ;
 * effacé à la réouverture de la période. Cochage et effacement journalisés (audit).
 *
 * @property int $id
 * @property int $export_period_id
 * @property string $check
 * @property int $acknowledged_by
 * @property CarbonImmutable $acknowledged_at
 * @property string|null $note
 */
class ClosingCheckAcknowledgement extends Model
{
    use AuditsChanges;

    public $timestamps = false;

    protected $fillable = ['export_period_id', 'check', 'acknowledged_by', 'acknowledged_at', 'note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['acknowledged_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }
}
