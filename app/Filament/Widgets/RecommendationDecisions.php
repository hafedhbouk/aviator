<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Crm\CustomerCard;
use App\Domain\Crm\CustomerRiskGate;
use App\Domain\Crm\RecommendationBoard;
use App\Enums\ApprovalType;
use App\Enums\RecommendationLevel;
use App\Models\ApprovalRequest;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Ui\Format;
use Filament\Actions\Action;

/**
 * Demandes en attente de la page « Recommandations et liste noire » (BO-Recos, K-11,
 * RG-15) : propositions de liste noire et dérogations, super admin seul. Mêmes décisions
 * que la file du tableau de bord (ApprovalQueue, DecideApproval) ; libellés de la fiche UI
 * (« Valider la liste noire », « Accorder la dérogation ») et décisions de la session.
 */
class RecommendationDecisions extends ApprovalQueue
{
    protected string $view = 'filament.widgets.recommendation-decisions';

    /** @var list<string> décisions prises sur cette page (« Décisions de cette session ») */
    public array $decided = [];

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasPermissionTo(Permission::ApprovalsDecide->value);
    }

    /**
     * @return list<array{id: int, type: string, chip: string, name: string, initials: string, level: RecommendationLevel|null, text: string, meta: string}>
     */
    public function decisions(): array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        $risk = app(CustomerRiskGate::class);

        return app(RecommendationBoard::class)->pendingDecisions($user)
            ->with(['agency', 'subject'])->limit(20)->get()
            ->map(function (ApprovalRequest $request) use ($risk): array {
                $customer = self::customerOf($request);
                $name = $customer?->displayName() ?? '—';
                $proposal = $request->type === ApprovalType::Blacklist;

                return [
                    'id' => $request->id,
                    'type' => $request->type->value,
                    'chip' => $proposal ? 'Proposition de liste noire' : 'Demande de dérogation',
                    'name' => $name,
                    'initials' => CustomerCard::initials($name),
                    'level' => $customer !== null ? $risk->levelOf($customer) : null,
                    'text' => $request->reason,
                    'meta' => collect([
                        ($proposal ? 'Proposée' : 'Demandée').' par l\'agence de '.($request->agency->name ?? '—')
                            .' le '.Format::date($request->created_at).' à '.Format::time($request->created_at),
                        $request->payload['document_number'] ?? null,
                        $proposal ? null : 'RG-15',
                    ])->filter()->implode(' · '),
                ];
            })->values()->all();
    }

    public function approveAction(): Action
    {
        return parent::approveAction()
            ->label(fn (array $arguments): string => ($arguments['type'] ?? null) === ApprovalType::Blacklist->value ? 'Valider la liste noire' : 'Accorder la dérogation')
            ->modalHeading(fn (array $arguments): string => ($arguments['type'] ?? null) === ApprovalType::Blacklist->value ? 'Valider la liste noire ?' : 'Accorder la dérogation ?')
            ->modalDescription(fn (array $arguments): string => ($arguments['type'] ?? null) === ApprovalType::Blacklist->value
                ? 'Le client est aussitôt bloqué dans les 4 agences : réservation et contrat impossibles sans dérogation (RG-15). Décision tracée au journal d\'audit.'
                : 'L\'agence peut poursuivre la réservation ou le contrat de ce client. Décision tracée au journal d\'audit.')
            ->modalSubmitActionLabel(fn (array $arguments): string => ($arguments['type'] ?? null) === ApprovalType::Blacklist->value ? 'Valider la liste noire' : 'Accorder la dérogation');
    }

    public function rejectAction(): Action
    {
        return parent::rejectAction()->color('danger')->outlined();
    }

    protected function afterDecision(ApprovalRequest $request, string $outcome): void
    {
        $label = match ($request->type) {
            ApprovalType::Blacklist => $outcome === 'approuvée' ? 'Liste noire validée' : 'Proposition de liste noire refusée',
            default => $outcome === 'approuvée' ? 'Dérogation accordée' : 'Dérogation refusée',
        };

        $this->decided[] = $label.' · '.(self::customerOf($request)?->displayName() ?? '—');
    }

    private static function customerOf(ApprovalRequest $request): ?Customer
    {
        $subject = $request->subject;

        return match (true) {
            $subject instanceof Customer => $subject,
            $subject instanceof Reservation, $subject instanceof Contract => Customer::query()->find($subject->customer_id),
            default => null,
        };
    }
}
