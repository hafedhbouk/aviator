<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ComplaintStatus;
use App\Support\Agency\BelongsToAgency;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Réclamation (K-15) : ouverte par une interaction « réclamation » ou « litige », suivie
 * par un responsable, avec un statut, une échéance et un délai de traitement. Document de
 * l'agence (RG-13). Écrite uniquement par App\Domain\Crm\Actions\RecordInteraction et
 * UpdateComplaint.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $agency_id
 * @property int|null $interaction_id
 * @property int|null $assigned_to
 * @property string $subject
 * @property string $body
 * @property ComplaintStatus $status
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $resolved_at
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['customer_id', 'agency_id', 'interaction_id', 'assigned_to', 'subject', 'body', 'status', 'due_on', 'resolved_at', 'created_by'])]
class Complaint extends Model
{
    use AuditsChanges;
    use BelongsToAgency;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ComplaintStatus::class,
            'due_on' => 'immutable_date',
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Textes libres jamais recopiés dans le journal d'audit (RG-20).
     *
     * @return list<string>
     */
    public function sensitiveAuditAttributes(): array
    {
        return ['subject', 'body'];
    }

    /** En retard : échéance passée, réclamation non traitée. */
    public function isOverdue(): bool
    {
        return $this->status !== ComplaintStatus::Resolved && $this->due_on !== null
            && $this->due_on->lt(CarbonImmutable::today());
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<CustomerInteraction, $this>
     */
    public function interaction(): BelongsTo
    {
        return $this->belongsTo(CustomerInteraction::class, 'interaction_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
