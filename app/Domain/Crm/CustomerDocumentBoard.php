<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\CustomerDocumentStatus;
use App\Models\Customer;
use App\Models\CustomerDocument;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Pièces envoyées en ligne (L-04, D118), côté back-office.
 *
 * - File de vérification : pièces « Envoyées » des clients dont l'utilisateur peut ouvrir la
 *   fiche (CustomerRecordAccess : super admin, recherche exacte récente, ou réservation,
 *   contrat, facture ou caution active dans son agence). Une agence voit donc les pièces de
 *   ses prochains départs ; le super admin, toutes.
 * - Fiche du client : pièces **vérifiées** seulement ; une pièce envoyée ou refusée n'y
 *   figure jamais (D118 : rien sur la fiche sans vérification).
 */
final class CustomerDocumentBoard
{
    /** Pièces lues au plus pour la file (quelques-unes en pratique). */
    public const SCAN_LIMIT = 200;

    public function __construct(private readonly CustomerRecordAccess $access) {}

    /**
     * @return Collection<int, CustomerDocument>
     */
    public function pending(User $user): Collection
    {
        return CustomerDocument::query()
            ->with('customer')
            ->where('status', CustomerDocumentStatus::Sent->value)
            ->orderBy('id')
            ->limit(self::SCAN_LIMIT)
            ->get()
            ->filter(fn (CustomerDocument $document): bool => $this->access->canOpen($user, $document->customer))
            ->values()
            ->toBase();
    }

    public function count(User $user): int
    {
        return $this->pending($user)->count();
    }

    /** Pièce en vérification de ce client : le départ attend la décision de l'agence. */
    public static function hasPending(int $customerId): bool
    {
        return CustomerDocument::query()
            ->where('customer_id', $customerId)
            ->where('status', CustomerDocumentStatus::Sent->value)
            ->exists();
    }

    /**
     * Pièces vérifiées de la fiche, la plus récente d'abord.
     *
     * @return Collection<int, CustomerDocument>
     */
    public function verified(Customer $customer): Collection
    {
        return CustomerDocument::query()
            ->where('customer_id', $customer->id)
            ->where('status', CustomerDocumentStatus::Verified->value)
            ->latest('id')
            ->get()
            ->toBase();
    }

    /** Pièce accessible à l'utilisateur (file ou fiche), par son ULID ; null sinon. */
    public function find(User $user, string $publicId): ?CustomerDocument
    {
        $document = CustomerDocument::query()->with('customer')->where('ulid', strtolower($publicId))->first();

        return $document !== null && $this->access->canOpen($user, $document->customer) ? $document : null;
    }
}
