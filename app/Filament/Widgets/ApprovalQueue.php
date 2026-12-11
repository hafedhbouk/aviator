<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Approvals\Actions\DecideApproval;
use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Filament\Resources\ApprovalRequests\ApprovalRequestResource;
use App\Models\ApprovalRequest;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;

/**
 * File d'approbations du tableau de bord du super admin (BO-Dashboard-SA, zone 2, J-09) :
 * une carte par demande en attente, « Refuser » (motif obligatoire) et « Approuver ».
 * Le droit et l'état sont contrôlés par le domaine (DecideApproval) ; une demande déjà
 * traitée ailleurs est refusée par lui, la file est relue après chaque décision.
 */
class ApprovalQueue extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected string $view = 'filament.widgets.approval-queue';

    protected int|string|array $columnSpan = 'full';

    /** Requête légère : la file s'affiche dès l'arrivée sur la page, sans chargement différé. */
    protected static bool $isLazy = false;

    /** Demande tranchée ailleurs entre-temps (état « Conflit » de BO-Dashboard-SA). */
    public const ALREADY_DECIDED = 'Cette demande a déjà été traitée';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('viewAny', ApprovalRequest::class);
    }

    /**
     * @return list<array{id: int, type: string, subject: string, agency: string, requester: string, at: string, reason: ?string, amount: ?string, url: string}>
     */
    public function requests(): array
    {
        return ApprovalRequest::query()->with(['agency', 'requester'])
            ->where('status', ApprovalStatus::Pending->value)
            ->oldest('created_at')->limit(10)->get()
            ->map(fn (ApprovalRequest $request): array => [
                'id' => $request->id,
                'type' => $request->type->shortLabel(),
                'subject' => trim(($request->type === ApprovalType::Blacklist ? ($request->payload['customer_name'] ?? '') : ($request->payload['document_number'] ?? '')).' · '.$request->type->label(), ' ·'),
                'agency' => 'Agence de '.($request->agency->name ?? '—'),
                'requester' => $request->requester->name ?? '—',
                'at' => Format::shortDay($request->created_at).' à '.Format::time($request->created_at),
                'reason' => $request->reason,
                'amount' => self::amount($request),
                'url' => ApprovalRequestResource::getUrl('view', ['record' => $request]),
            ])->values()->all();
    }

    public function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Approuver')
            ->modalHeading('Approuver la demande ?')
            ->modalSubmitActionLabel('Approuver')
            ->schema([Textarea::make('comment')->label('Commentaire (facultatif)')->maxLength(1000)])
            ->action(fn (array $arguments, array $data) => $this->decide(
                (int) $arguments['request'],
                fn (ApprovalRequest $request, User $actor) => app(DecideApproval::class)->approve($request, $actor, $data['comment'] ?? null),
                'approuvée',
            ));
    }

    public function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Refuser')
            ->color('gray')
            ->modalHeading('Refuser la demande ?')
            ->modalSubmitActionLabel('Refuser')
            ->schema([
                Textarea::make('comment')->label('Motif du refus')->required()
                    ->minLength(DecideApproval::MIN_COMMENT_LENGTH)->maxLength(1000),
            ])
            ->action(fn (array $arguments, array $data) => $this->decide(
                (int) $arguments['request'],
                fn (ApprovalRequest $request, User $actor) => app(DecideApproval::class)->reject($request, $actor, $data['comment'] ?? null),
                'refusée',
            ));
    }

    /**
     * @param  callable(ApprovalRequest, User): mixed  $decision
     */
    protected function decide(int $id, callable $decision, string $outcome): void
    {
        $actor = auth()->user();
        $request = ApprovalRequest::query()->with('agency')->find($id);

        if (! $actor instanceof User || $request === null) {
            Notification::make()->danger()->title('Cette demande n’existe plus.')->send();

            return;
        }

        try {
            $decision($request, $actor);
        } catch (ApprovalException $exception) {
            // Conflit (BO-Dashboard-SA, état « Conflit ») : tranchée ailleurs entre-temps ; la
            // file se recalcule au rendu suivant et ne la montre plus.
            $conflict = ! $request->refresh()->isPending();
            Notification::make()->danger()
                ->title($conflict ? self::ALREADY_DECIDED : $exception->getMessage())
                ->body($conflict ? $exception->getMessage() : null)
                ->send();

            return;
        }

        $this->afterDecision($request, $outcome);

        Notification::make()->success()
            ->title($request->type->shortLabel().' '.$outcome)
            ->body('L’agence de '.($request->agency->name ?? '—').' a été prévenue.')
            ->send();
    }

    /**
     * Après une décision acceptée par le domaine (file de la page BO-Recos : « Décisions de
     * cette session »).
     */
    protected function afterDecision(ApprovalRequest $request, string $outcome): void {}

    private static function amount(ApprovalRequest $request): ?string
    {
        $value = $request->payload['discount_amount'] ?? $request->payload['retention_amount'] ?? null;

        return is_string($value) ? Money::of($value)->format() : null;
    }
}
