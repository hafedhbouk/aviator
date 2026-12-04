<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CustomerImportOutcome;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne traitée d'un import (D63), unique par numéro de ligne : une reprise après
 * interruption saute les lignes déjà traitées et n'importe jamais deux fois la même.
 * Le message ne contient aucune valeur du fichier.
 *
 * @property int $id
 * @property int $customer_import_id
 * @property int $row_number ligne du fichier (en-têtes en ligne 1)
 * @property CustomerImportOutcome $outcome
 * @property string|null $message
 * @property int|null $customer_id client créé
 */
#[Fillable(['customer_import_id', 'row_number', 'outcome', 'message', 'customer_id'])]
class CustomerImportRow extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'outcome' => CustomerImportOutcome::class,
            'row_number' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CustomerImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(CustomerImport::class, 'customer_import_id');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
