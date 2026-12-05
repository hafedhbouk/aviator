<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\ComplaintStatus;
use App\Models\Customer;
use App\Models\CustomerInteraction;
use App\Models\User;
use App\Support\Ui\Format;

/**
 * Journal des interactions d'un client (BO-Client-Fiche, carte « Interactions (K-14) ») :
 * du plus récent au plus ancien, dans la portée de l'utilisateur (RG-13, AgencyScope :
 * l'agence ne lit que les interactions de ses agences). Pour une réclamation ou un litige,
 * l'état de la réclamation (K-15) tient lieu de suite donnée tant qu'elle n'est pas traitée.
 *
 * @phpstan-type Entry array{id: int, type: string, meta: string, subject: string, body: string, follow_up: string|null, follow_up_done: bool, complaint: ComplaintStatus|null, can_follow_up: bool}
 */
final class InteractionHistory
{
    public const SHOWN = 20;

    public function __construct(private readonly ComplaintAssignees $assignees) {}

    /**
     * @return array{entries: list<Entry>, total: int, scoped: bool}
     */
    public function of(Customer $customer, User $user): array
    {
        $query = CustomerInteraction::query()->where('customer_id', $customer->id);
        $total = (clone $query)->count();

        $interactions = $query->with(['agency', 'author', 'complaint'])
            ->latest('occurred_at')->latest('id')
            ->limit(self::SHOWN)
            ->get();

        $entries = [];

        foreach ($interactions as $interaction) {
            $complaint = $interaction->complaint;
            $followUp = $interaction->follow_up;
            $done = $followUp !== null;

            if ($complaint !== null) {
                $done = $complaint->status === ComplaintStatus::Resolved;
                $followUp = $done
                    ? 'Traitée le '.Format::date($complaint->resolved_at).($followUp !== null ? ' : '.$followUp : '')
                    // Le statut est affiché par son badge : seule l'échéance s'y ajoute.
                    : ($complaint->due_on !== null ? 'échéance le '.Format::date($complaint->due_on) : 'sans échéance');
            }

            $entries[] = [
                'id' => $interaction->id,
                'type' => $interaction->type->label(),
                'meta' => collect([
                    Format::date($interaction->occurred_at),
                    $interaction->agency !== null ? 'agence de '.$interaction->agency->name : null,
                    $interaction->author?->name,
                ])->filter()->implode(' · '),
                'subject' => $interaction->subject,
                'body' => $interaction->body,
                'follow_up' => $followUp,
                'follow_up_done' => $done,
                'complaint' => $complaint?->status,
                'can_follow_up' => $complaint === null && $this->assignees->canHandle($user, $interaction->agency_id),
            ];
        }

        return ['entries' => $entries, 'total' => $total, 'scoped' => ! $user->canActOnAllAgencies()];
    }
}
