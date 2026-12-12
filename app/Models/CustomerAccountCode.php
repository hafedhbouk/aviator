<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CustomerCodePurpose;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Code à 6 chiffres d'un compte client (L-01), écrit et lu par
 * App\Domain\CustomerPortal\Accounts\AccountCodes seulement.
 *
 * @property int $id
 * @property int $customer_account_id
 * @property CustomerCodePurpose $purpose
 * @property string $code_hash
 * @property CarbonImmutable $expires_at
 * @property int $attempts
 * @property CarbonImmutable|null $used_at
 */
#[Fillable(['customer_account_id', 'purpose', 'code_hash', 'expires_at', 'attempts', 'used_at'])]
#[Hidden(['code_hash'])]
class CustomerAccountCode extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => CustomerCodePurpose::class,
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'attempts' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CustomerAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerAccount::class, 'customer_account_id');
    }
}
