<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Enums\ApprovalStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\ApprovalRequest;
use App\Models\Contract;
use App\Models\ContractExtension;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\ApprovalDecidedNotification;
use App\Notifications\ApprovalRequestedNotification;
use App\Support\Authorization\Permission;
use App\Support\Notifications\UrgentNotificationDispatcher;

/**
 * Notifications des approbations (P5, scénario 19) : centre de notifications et push
 * (phase 9, D86), envoi urgent (D20). Textes génériques : **aucun montant, nom, motif ni
 * immatriculation** (RG-20, J-14) ; le détail se lit après connexion.
 */
final class ApprovalNotifier
{
    public const REQUESTED_TITLE = ApprovalRequestedNotification::TITLE;

    public function __construct(private readonly UrgentNotificationDispatcher $dispatcher) {}

    public function requested(ApprovalRequest $request): void
    {
        $deciders = User::query()->permission(Permission::ApprovalsDecide->value)->where('is_active', true)->get();

        if ($deciders->isNotEmpty()) {
            $this->dispatcher->send($deciders, new ApprovalRequestedNotification($request->id));
        }
    }

    public function decided(ApprovalRequest $request, ?string $warning = null): void
    {
        $requester = $request->requester;

        if ($requester === null || ! $requester->is_active) {
            return;
        }

        [$url, $label] = $this->document($request);

        $this->dispatcher->send($requester, new ApprovalDecidedNotification($request->status === ApprovalStatus::Approved, $warning, $url, $label));
    }

    /**
     * Document concerné par la demande et libellé du bouton.
     *
     * @return array{0: ?string, 1: string}
     */
    private function document(ApprovalRequest $request): array
    {
        return match ($request->subject_type) {
            (new Reservation)->getMorphClass() => [ReservationResource::getUrl('view', ['record' => $request->subject_id]), 'Ouvrir la réservation'],
            (new Contract)->getMorphClass() => [ContractResource::getUrl('view', ['record' => $request->subject_id]), 'Ouvrir le contrat'],
            (new Customer)->getMorphClass() => [CustomerResource::getUrl('view', ['record' => $request->subject_id]), 'Ouvrir la fiche'],
            (new ContractExtension)->getMorphClass() => [
                ContractResource::getUrl('view', ['record' => ContractExtension::query()->whereKey($request->subject_id)->value('contract_id')]),
                'Ouvrir le contrat',
            ],
            default => [null, 'Ouvrir'],
        };
    }
}
