<?php

declare(strict_types=1);

namespace App\Filament\Resources\Deposits\Pages;

use App\Domain\Approvals\Actions\DecideApproval;
use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Domain\Billing\Deposits\DepositDesk;
use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Filament\Concerns\DocumentHeading;
use App\Filament\Resources\Contracts\ContractBillingActions;
use App\Filament\Resources\Deposits\DepositResource;
use App\Models\ApprovalRequest;
use App\Models\Deposit;
use App\Models\DepositMovement;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\StatusPresenter;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Fiche d'une caution (BO-Caution-Detail) : montants reçu, retenu, restitué et reste (RG-08),
 * retenue en attente avec « Refuser » et « Approuver » pour le super admin (F-05), état
 * « en attente » pour l'agence, restitution du solde, mouvements. Aucune nouvelle règle :
 * décisions par DecideApproval, restitution et retenues par les actions existantes de la
 * fiche du contrat (ContractBillingActions, DepositDesk), rattachées au contrat de la caution.
 */
class ViewDeposit extends ViewRecord
{
    use DocumentHeading;

    protected static string $resource = DepositResource::class;

    protected string $view = 'filament.deposits.view';

    /**
     * Pas de formulaire sur cette fiche : les montants (Money) ne passent pas par Livewire.
     */
    protected function fillForm(): void {}

    public function deposit(): Deposit
    {
        /** @var Deposit $deposit */
        $deposit = $this->getRecord();

        return $deposit->loadMissing(['contract.customer', 'contract.vehicle', 'agency', 'paymentMethod']);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Caution · '.$this->deposit()->contract->number;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $deposit = $this->deposit();

        return self::headingLine(StatusPresenter::deposit($deposit), [
            $deposit->contract->customer->displayName(),
            $deposit->contract->vehicle->label(),
            'agence de '.($deposit->agency->name ?? '—'),
            trim($deposit->paymentMethod->name.' '.($deposit->reference ?? '')),
        ]);
    }

    /**
     * Demande de retenue en attente de décision (F-05), s'il y en a une.
     */
    public function pendingRetention(): ?ApprovalRequest
    {
        $deposit = $this->deposit();

        return ApprovalRequest::query()->withoutGlobalScopes()->with(['requester', 'agency'])
            ->where('type', ApprovalType::Retention)
            ->where('subject_type', $deposit->getMorphClass())
            ->where('subject_id', $deposit->id)
            ->where('status', ApprovalStatus::Pending)
            ->oldest('id')
            ->first();
    }

    /**
     * @return array{received: Money, retained: Money, refunded: Money, remaining: Money, available: Money, pending: Money}
     */
    public function amounts(): array
    {
        $deposit = $this->deposit();
        $desk = app(DepositDesk::class);

        return [
            'received' => $deposit->amount_received,
            'retained' => $deposit->retained_amount,
            'refunded' => $deposit->refunded_amount,
            'remaining' => $deposit->remaining(),
            'available' => $desk->available($deposit),
            'pending' => $desk->pendingRetention($deposit),
        ];
    }

    /**
     * Mouvements de la caution, du plus ancien au plus récent (x-av.timeline).
     *
     * @return list<array{title: string, meta: string, state: string}>
     */
    public function movements(): array
    {
        $deposit = $this->deposit();
        $items = [[
            'title' => 'Réception · +'.$deposit->amount_received->format(),
            'meta' => Format::dateTime($deposit->received_at).' · '.$deposit->paymentMethod->name.' · reçu '.$deposit->receipt_number,
            'state' => 'done',
        ]];

        foreach (DepositMovement::query()->where('deposit_id', $deposit->id)->orderBy('id')->get() as $movement) {
            $items[] = [
                'title' => ($movement->type === 'retention' ? 'Retenue · −' : 'Restitution · −').$movement->amount->format(),
                'meta' => Format::dateTime($movement->created_at).($movement->reason !== null ? ' · '.$movement->reason : ''),
                'state' => 'done',
            ];
        }

        $pending = $this->pendingRetention();
        if ($pending !== null) {
            $items[] = [
                'title' => 'Retenue demandée · '.Money::of((string) ($pending->payload['retention_amount'] ?? '0'))->format(),
                'meta' => Format::dateTime($pending->created_at).' · en attente du super admin',
                'state' => 'current',
            ];
        }

        return $items;
    }

    protected function getHeaderActions(): array
    {
        $contract = fn () => $this->deposit()->contract;
        $reused = array_values(array_filter(
            ContractBillingActions::make(),
            fn (Action $action): bool => in_array($action->getName(), ['depositReceipt', 'refundDeposit', 'requestRetention', 'applyRetention'], true),
        ));

        foreach ($reused as $action) {
            $action->record($contract);
        }

        return [
            $this->decisionAction('rejectRetention', 'Refuser la retenue', false),
            $this->decisionAction('approveRetention', 'Approuver la retenue', true),
            ...$reused,
        ];
    }

    private function decisionAction(string $name, string $label, bool $approve): Action
    {
        $action = Action::make($name)
            ->label(fn (): string => $approve && ($request = $this->pendingRetention()) !== null
                ? 'Approuver la retenue de '.Money::of((string) ($request->payload['retention_amount'] ?? '0'))->format()
                : $label)
            ->color($approve ? 'primary' : 'danger')
            ->visible(fn (): bool => ($request = $this->pendingRetention()) !== null && (auth()->user()?->can('decide', $request) ?? false))
            ->modalHeading($approve ? 'Approuver la retenue ?' : 'Refuser la retenue ?')
            ->schema([
                Textarea::make('comment')->label($approve ? 'Commentaire (facultatif)' : 'Motif du refus')
                    ->required(! $approve)->minLength($approve ? 0 : DecideApproval::MIN_COMMENT_LENGTH)->maxLength(1000),
            ])
            ->action(function (array $data) use ($approve): void {
                $request = $this->pendingRetention();
                $actor = auth()->user();

                if ($request === null || ! $actor instanceof User) {
                    Notification::make()->danger()->title('Cette demande a déjà été traitée.')->send();

                    return;
                }

                try {
                    $approve
                        ? app(DecideApproval::class)->approve($request, $actor, $data['comment'] ?? null)
                        : app(DecideApproval::class)->reject($request, $actor, $data['comment'] ?? null);
                } catch (ApprovalException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    throw new Halt;
                }

                Notification::make()->success()->title($approve ? 'Retenue approuvée' : 'Retenue refusée')
                    ->body('L’agence de '.($request->agency->name ?? '—').' a été prévenue.')->send();
            });

        return $approve ? $action : $action->outlined();
    }
}
