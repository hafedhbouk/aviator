<?php

declare(strict_types=1);

namespace App\Domain\AccountingExport\Journals;

use App\Enums\CustomerType;
use App\Models\Customer;

/**
 * Client dans les journaux (D13, D71) : code interne, nom, matricule fiscal et type
 * seulement, jamais de coordonnées. Pour une facture ou un avoir, ce qui figure sur le
 * document (instantané figé à la validation) ; sinon la fiche.
 */
final class Customers
{
    /**
     * Code interne stable : « CL-000123 » (identifiant de la fiche).
     */
    public static function code(int $customerId): string
    {
        return 'CL-'.str_pad((string) $customerId, 6, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     * @return array{name: string, tax_id: string|null, type: string}
     */
    public static function fromSnapshot(?array $snapshot, ?Customer $fallback): array
    {
        if ($snapshot === null && $fallback !== null) {
            return self::fromCustomer($fallback);
        }

        $type = CustomerType::tryFrom((string) ($snapshot['type'] ?? ''));

        return [
            'name' => (string) ($snapshot['name'] ?? ''),
            'tax_id' => isset($snapshot['tax_id']) && $snapshot['tax_id'] !== '' ? (string) $snapshot['tax_id'] : null,
            'type' => $type?->label() ?? '',
        ];
    }

    /**
     * @return array{name: string, tax_id: string|null, type: string}
     */
    public static function fromCustomer(?Customer $customer): array
    {
        return [
            'name' => $customer?->displayName() ?? '',
            'tax_id' => $customer?->tax_id,
            'type' => $customer?->type->label() ?? '',
        ];
    }
}
