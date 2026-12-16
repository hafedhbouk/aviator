<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Reviews;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\CustomerAccount;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Avis après location (L-19, D117, lot L14 de la phase 11).
 *
 * - Un avis par contrat **clôturé** de la fiche du compte (CustomerPortal::owned, RG-19) ;
 *   contrat d'un autre client, en cours ou déjà noté : refusé (404 ou message).
 * - Note de 1 à 5, commentaire facultatif ; ni modifié ni supprimé par le client.
 * - Lu par le super admin et l'admin seulement (App\Domain\Crm\ReviewBoard) ; jamais publié,
 *   jamais mêlé aux recommandations internes (K-08) : aucune recommandation n'est créée.
 * - Carte de C-Messages : dernière location clôturée, tant qu'elle n'est pas notée.
 */
final class MyReviews
{
    public const FIELD_RATING = 'note';

    public const FIELD_COMMENT = 'commentaire';

    public const MAX_COMMENT = 1000;

    public function __construct(private readonly CustomerPortal $portal) {}

    /** Dernière location clôturée du client, si elle n'est pas encore notée (carte de C-Messages). */
    public function latestToReview(): ?ReviewCard
    {
        $contract = $this->closed()->orderByDesc('ends_at')->orderByDesc('id')->first();

        return $contract === null || $this->isReviewed($contract) ? null : $this->card($contract);
    }

    /**
     * Identifiants des contrats déjà notés parmi ceux donnés (C-Locations).
     *
     * @param  list<int>  $contractIds
     * @return list<int>
     */
    public function reviewedContractIds(array $contractIds): array
    {
        if ($contractIds === []) {
            return [];
        }

        return $this->portal->owned(Review::class)->whereIn('contract_id', $contractIds)
            ->pluck('contract_id')->map(fn (mixed $id): int => (int) $id)->values()->all();
    }

    /** Location clôturée du client, pas encore notée, par l'ULID du contrat ; null sinon (404). */
    public function form(string $publicId): ?ReviewCard
    {
        $contract = $this->find($publicId);

        return $contract === null || $this->isReviewed($contract) ? null : $this->card($contract);
    }

    /**
     * Enregistre l'avis. null : contrat inconnu, d'un autre client ou non clôturé (404).
     *
     * @param  array<string, mixed>  $input  note, commentaire
     *
     * @throws ValidationException note invalide ou location déjà notée
     */
    public function submit(CustomerAccount $account, string $publicId, array $input): ?Review
    {
        $contract = $this->find($publicId);

        if ($contract === null) {
            return null;
        }

        /** @var array{note: int|string, commentaire?: string|null} $values */
        $values = Validator::make($input, [
            self::FIELD_RATING => ['required', 'integer', 'between:'.ReviewRating::MIN.','.ReviewRating::MAX],
            self::FIELD_COMMENT => ['nullable', 'string', 'max:'.self::MAX_COMMENT],
        ], [
            self::FIELD_RATING.'.required' => 'Choisissez une note de 1 à 5 étoiles.',
            self::FIELD_RATING.'.integer' => 'Choisissez une note de 1 à 5 étoiles.',
            self::FIELD_RATING.'.between' => 'Choisissez une note de 1 à 5 étoiles.',
        ], [self::FIELD_COMMENT => 'commentaire'])->validate();

        $comment = trim((string) ($values[self::FIELD_COMMENT] ?? ''));

        try {
            return DB::transaction(function () use ($contract, $account, $values, $comment): Review {
                // Verrou du contrat : deux envois simultanés ne créent qu'un avis.
                Contract::query()->withoutGlobalScopes()->whereKey($contract->id)->lockForUpdate()->first();

                if ($this->isReviewed($contract)) {
                    throw self::alreadyReviewed();
                }

                return Review::query()->create([
                    'contract_id' => $contract->id,
                    'customer_id' => $contract->customer_id,
                    'customer_account_id' => $account->id,
                    'agency_id' => $contract->agency_id,
                    'rating' => (int) $values[self::FIELD_RATING],
                    'comment' => $comment === '' ? null : $comment,
                ]);
            });
        } catch (QueryException $exception) {
            // Index unique sur contract_id : un envoi concurrent est arrivé avant.
            if ($this->isReviewed($contract)) {
                throw self::alreadyReviewed();
            }

            throw $exception;
        }
    }

    private function find(string $publicId): ?Contract
    {
        return $this->closed()->where('ulid', strtolower($publicId))->first();
    }

    /**
     * @return Builder<Contract>
     */
    private function closed(): Builder
    {
        return $this->portal->owned(Contract::class)
            ->with(['category', 'vehicle' => fn ($query) => $query->withoutGlobalScopes()])
            ->where('status', ContractStatus::Closed->value);
    }

    private function isReviewed(Contract $contract): bool
    {
        return Review::query()->withoutGlobalScopes()->where('contract_id', $contract->id)->exists();
    }

    private function card(Contract $contract): ReviewCard
    {
        $vehicle = $contract->vehicle;

        return new ReviewCard(
            publicId: $contract->ulid,
            vehicle: $vehicle === null ? ($contract->category->name ?? 'Véhicule') : trim("{$vehicle->brand} {$vehicle->model}"),
            number: $contract->number,
            startsAt: $contract->departed_at ?? $contract->starts_at,
            endsAt: $contract->returned_at ?? $contract->ends_at,
        );
    }

    private static function alreadyReviewed(): ValidationException
    {
        return ValidationException::withMessages([self::FIELD_RATING => 'Vous avez déjà donné votre avis sur cette location. Merci !']);
    }
}
