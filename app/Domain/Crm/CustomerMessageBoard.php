<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Enums\CustomerMessageStatus;
use App\Models\CustomerMessage;
use App\Models\CustomerMessageReply;
use App\Support\Ui\Format;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Messages de l'espace client (L-18), côté back-office : fils de l'agence de l'utilisateur
 * (RG-13, AgencyScope), ceux qui attendent une réponse d'abord. Les fils clos sortent de la
 * liste ; ils restent au journal des interactions du client (K-14).
 */
final class CustomerMessageBoard
{
    /** Fils affichés au plus. */
    public const LIMIT = 50;

    /**
     * @return Collection<int, CustomerMessage>
     */
    public function open(): Collection
    {
        // En attente de réponse : le plus ancien d'abord ; puis répondus, le plus récent d'abord.
        $waiting = $this->query(CustomerMessageStatus::Sent)->orderBy('updated_at')->orderBy('id')->limit(self::LIMIT)->get();
        $answered = $this->query(CustomerMessageStatus::Answered)->orderByDesc('updated_at')->orderByDesc('id')
            ->limit(max(0, self::LIMIT - $waiting->count()))->get();

        return $waiting->concat($answered)->values()->toBase();
    }

    /**
     * @return Builder<CustomerMessage>
     */
    private function query(CustomerMessageStatus $status): Builder
    {
        return CustomerMessage::query()
            ->with(['customer', 'replies.author', 'contract', 'reservation'])
            ->where('status', $status->value);
    }

    /** Fils qui attendent une réponse de l'agence. */
    public function waitingCount(): int
    {
        return CustomerMessage::query()->where('status', CustomerMessageStatus::Sent->value)->count();
    }

    /** « Réclamation · Contrat CTR-… · 24/11/2026 » */
    public function details(CustomerMessage $message): string
    {
        $parts = [$message->type->label()];

        if ($message->contract !== null) {
            $parts[] = 'Contrat '.$message->contract->number;
        } elseif ($message->reservation !== null) {
            $parts[] = 'Réservation '.$message->reservation->number;
        }

        $parts[] = Format::date($message->updated_at);

        return implode(' · ', $parts);
    }

    /** Fil lisible dans la fenêtre « Répondre » : auteur (Client ou nom de l'agent), date, texte. */
    public function transcript(CustomerMessage $message): string
    {
        return $message->replies
            ->map(fn (CustomerMessageReply $reply): string => ($reply->fromCustomer() ? 'Client' : ($reply->author->name ?? 'Agence'))
                .' · '.Format::dateTime($reply->created_at)."\n".$reply->body)
            ->implode("\n\n");
    }
}
