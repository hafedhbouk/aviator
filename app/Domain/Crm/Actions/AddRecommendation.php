<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Approvals\Actions\RequestApproval;
use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\CustomerRiskGate;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\RecommendationReasons;
use App\Enums\ApprovalType;
use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Models\User;
use App\Support\Agency\CurrentAgency;
use App\Support\Authorization\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Recommandation sur un client (K-08 à K-11, RG-15, RG-16, D61, D62), en ajout seul.
 *
 * - Tout utilisateur qui peut ouvrir la fiche (D60) saisit une recommandation ; elle est
 *   effective aussitôt et vaut dans les 4 agences (K-10).
 * - **Liste noire** saisie par l'admin ou une agence : **proposition** au super admin
 *   (demande d'approbation `blacklist`, D61). Pendant l'attente, le client est en
 *   « vigilance » (Q65, CustomerRiskGate) ; validée, la liste noire devient effective
 *   (ApprovalEffects) ; refusée, rien ne change. Une seule proposition en attente par client.
 * - Le super admin inscrit directement sur liste noire, et lui seul en fait sortir un
 *   client, par une nouvelle recommandation (Q66).
 * - Motif de la liste fermée (D62) ; commentaire factuel obligatoire pour « autre motif » ;
 *   contrat concerné facultatif, parmi les contrats du client visibles de l'utilisateur.
 */
final class AddRecommendation
{
    public const MIN_COMMENT_LENGTH = 5;

    public function __construct(
        private readonly CurrentAgency $currentAgency,
        private readonly CustomerRecordAccess $records,
        private readonly CustomerRiskGate $risk,
        private readonly RecommendationReasons $reasons,
        private readonly RequestApproval $requestApproval,
    ) {}

    /**
     * @param  array<string, mixed>  $data  level, reason_code, comment, contract_id
     *
     * @throws CrmException|ValidationException
     */
    public function handle(Customer $customer, array $data, User $actor): CustomerRecommendation
    {
        if (! $actor->is_active || $actor->profile() === null || ! $this->records->allows($actor, $customer)) {
            throw CrmException::notAllowed('les recommandations de ce client');
        }

        $values = $this->validate($data, $actor, $customer);
        $level = RecommendationLevel::from($values['level']);
        $superAdmin = $actor->hasProfile(Role::SuperAdmin);

        return DB::transaction(function () use ($customer, $values, $level, $superAdmin, $actor): CustomerRecommendation {
            // Une décision à la fois par client : deux saisies simultanées s'attendent.
            Customer::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($customer->id);

            $pending = $this->risk->pendingProposal($customer);

            if (! $superAdmin && $this->risk->isBlacklisted($customer)) {
                throw new CrmException('Client sur liste noire : seul le super admin peut changer son niveau (Q66).');
            }

            if ($superAdmin && $pending !== null) {
                throw new CrmException('Une proposition de liste noire attend votre décision : validez-la ou refusez-la depuis « Recommandations ».');
            }

            $attributes = [
                'customer_id' => $customer->id,
                'author_id' => $actor->id,
                'agency_id' => $this->agencyOf($actor, $customer),
                'contract_id' => $values['contract_id'] ?? null,
                'level' => $level,
                'reason_code' => $values['reason_code'],
                'comment' => $this->comment($values),
            ];

            if ($level !== RecommendationLevel::Blacklist || $superAdmin) {
                return CustomerRecommendation::query()->create($attributes + ['status' => RecommendationStatus::Effective]);
            }

            if ($pending !== null) {
                throw new CrmException('Une proposition de liste noire attend déjà la décision du super admin pour ce client.');
            }

            $request = $this->requestApproval->handle(
                ApprovalType::Blacklist,
                $customer,
                $attributes['agency_id'],
                [
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->displayName(),
                    'reason_code' => $values['reason_code'],
                    'contract_id' => $attributes['contract_id'],
                    'document_number' => $this->contractNumber($attributes['contract_id']),
                ],
                $this->reasons->describe($values['reason_code'], $attributes['comment']),
                $actor,
            );

            return CustomerRecommendation::query()->create($attributes + [
                'status' => RecommendationStatus::Proposed,
                'approval_request_id' => $request->id,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{level: string, reason_code: string, comment?: string|null, contract_id?: int|null}
     */
    private function validate(array $data, User $actor, Customer $customer): array
    {
        /** @var array{level: string, reason_code: string, comment?: string|null, contract_id?: int|null} */
        return Validator::make($data, [
            'level' => ['required', Rule::enum(RecommendationLevel::class)],
            'reason_code' => ['required', 'string', Rule::in(array_keys($this->reasons->options()))],
            'comment' => [
                Rule::requiredIf(($data['reason_code'] ?? null) === RecommendationReasons::OTHER),
                'nullable', 'string', 'min:'.self::MIN_COMMENT_LENGTH, 'max:2000',
            ],
            'contract_id' => [
                'nullable', 'integer',
                Rule::in($this->visibleContracts($actor, $customer)->pluck('id')->all()),
            ],
        ], attributes: [
            'level' => 'niveau', 'reason_code' => 'motif', 'comment' => 'commentaire', 'contract_id' => 'contrat concerné',
        ])->validate();
    }

    /**
     * Contrats du client que l'utilisateur peut voir (RG-13) : choix du « contrat concerné ».
     *
     * @return Builder<Contract>
     */
    public function visibleContracts(User $actor, Customer $customer): Builder
    {
        return Contract::query()->withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->when(! $actor->canActOnAllAgencies(), fn ($query) => $query->whereIn('agency_id', $actor->authorizedAgencyIds()))
            ->latest('id');
    }

    /**
     * @param  array{comment?: string|null}  $values
     */
    private function comment(array $values): ?string
    {
        $comment = trim((string) ($values['comment'] ?? ''));

        return $comment === '' ? null : $comment;
    }

    /**
     * Agence de saisie : l'agence courante de l'utilisateur ; pour un profil de toutes les
     * agences, l'agence d'origine du client.
     */
    private function agencyOf(User $actor, Customer $customer): int
    {
        return $this->currentAgency->id($actor) ?? $actor->agency_id ?? $customer->origin_agency_id;
    }

    private function contractNumber(?int $contractId): ?string
    {
        return $contractId === null ? null : Contract::query()->withoutGlobalScopes()->whereKey($contractId)->value('number');
    }
}
