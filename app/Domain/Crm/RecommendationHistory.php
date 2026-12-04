<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\ApprovalStatus;
use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Models\ApprovalRequest;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Support\Ui\Format;

/**
 * Historique des recommandations d'un client (BO-Client-Fiche, carte « Recommandations »,
 * K-08 à K-11, RG-16) : du plus récent au plus ancien, valable dans toutes les agences
 * (K-10). Une proposition de liste noire apparaît tant qu'elle attend, puis si elle est
 * refusée ; validée, c'est la recommandation effective qui la remplace. En dernier, le
 * niveau par défaut à la création de la fiche (K-08). Jamais visible par le client.
 *
 * @phpstan-type Entry array{level: RecommendationLevel, meta: string, text: string, state: string|null}
 */
final class RecommendationHistory
{
    public function __construct(private readonly RecommendationReasons $reasons) {}

    /**
     * @return list<Entry>
     */
    public function of(Customer $customer): array
    {
        $recommendations = CustomerRecommendation::query()->with('agency')
            ->where('customer_id', $customer->id)
            ->latest('created_at')->latest('id')
            ->get();

        $requests = ApprovalRequest::query()->withoutGlobalScopes()
            ->whereIn('id', $recommendations->pluck('approval_request_id')->filter()->all())
            ->get()->keyBy('id');

        $contracts = Contract::query()->withoutGlobalScopes()
            ->whereIn('id', $recommendations->pluck('contract_id')->filter()->all())
            ->pluck('number', 'id');

        $entries = [];

        foreach ($recommendations as $recommendation) {
            $state = null;

            if ($recommendation->status === RecommendationStatus::Proposed) {
                $request = $requests->get($recommendation->approval_request_id);

                // Validée : la recommandation effective qui en découle figure déjà dans l'historique.
                if ($request?->status === ApprovalStatus::Approved) {
                    continue;
                }

                $state = match ($request?->status) {
                    ApprovalStatus::Pending => 'Proposition en attente du super admin · niveau affiché : vigilance (Q65)',
                    ApprovalStatus::Rejected => 'Proposition refusée par le super admin le '.Format::date($request->decided_at),
                    default => 'Proposition annulée',
                };
            }

            $entries[] = [
                'level' => $recommendation->level,
                'meta' => collect([
                    Format::date($recommendation->created_at),
                    $recommendation->agency !== null ? 'agence de '.$recommendation->agency->name : null,
                    $contracts[$recommendation->contract_id] ?? null,
                ])->filter()->implode(' · '),
                'text' => $this->reasons->describe($recommendation->reason_code, $recommendation->comment),
                'state' => $state,
            ];
        }

        $createdAt = $customer->created_at;

        $entries[] = [
            'level' => RecommendationLevel::Standard,
            'meta' => trim(($createdAt !== null ? Format::date($createdAt).' · ' : '').'création de la fiche'),
            'text' => 'Niveau par défaut.',
            'state' => null,
        ];

        return $entries;
    }
}
