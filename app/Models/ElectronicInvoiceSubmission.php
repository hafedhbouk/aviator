<?php

namespace App\Models;

use App\Enums\ElectronicInvoiceStatus;
use App\Support\Audit\AuditsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Envoi d'une facture à un opérateur de facturation électronique (E13) : fournisseur,
 * statut, référence unique, fichiers échangés, rejet. Structure seulement en phase 6 :
 * aucun envoi n'est créé tant que le fournisseur est désactivé. Jamais supprimé.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $provider
 * @property ElectronicInvoiceStatus $status
 * @property string|null $external_reference
 * @property string|null $request_file_path
 * @property string|null $request_file_sha256
 * @property string|null $response_file_path
 * @property string|null $rejection_reason
 * @property CarbonImmutable $attempted_at
 * @property CarbonImmutable|null $responded_at
 * @property int|null $created_by
 */
#[Fillable([
    'invoice_id', 'provider', 'status', 'external_reference', 'request_file_path', 'request_file_sha256',
    'response_file_path', 'rejection_reason', 'attempted_at', 'responded_at', 'created_by',
])]
class ElectronicInvoiceSubmission extends Model
{
    use AuditsChanges;

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Un envoi de facture électronique ne se supprime pas.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ElectronicInvoiceStatus::class,
            'attempted_at' => 'immutable_datetime',
            'responded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
