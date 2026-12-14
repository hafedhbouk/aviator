<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\ComplaintStatus;
use App\Enums\CustomerMessageStatus;
use App\Models\Complaint;
use App\Models\CustomerAccount;
use App\Models\CustomerInteraction;
use App\Models\CustomerMessage;
use App\Models\User;
use App\Notifications\Client\CustomerMessageNotification;
use App\Policies\ComplaintPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Réponse de l'agence à un message de l'espace client (L-18).
 *
 * - Par tout utilisateur actif qui voit les réclamations (D13) dans l'agence du fil (RG-13).
 * - Le fil passe « Répondue », ou « Résolue » si l'agent clôt la demande ; le client ne peut
 *   plus y répondre (il écrit un nouveau message).
 * - Clore une réclamation la traite aussi (K-15) : date de traitement, et la dernière réponse
 *   devient la suite donnée de l'interaction d'origine (K-14). Une réclamation déjà traitée
 *   n'est pas modifiée.
 * - Le client est prévenu par un texte générique (RG-20) ; il voit « Agence de … », jamais
 *   le nom de l'agent.
 */
final class ReplyToCustomerMessage
{
    public const MIN_BODY = 2;

    public const MAX_BODY = 2000;

    public function __construct(private readonly ComplaintPolicy $complaints) {}

    public function canReply(User $actor, CustomerMessage $message): bool
    {
        return $this->complaints->viewAny($actor) && $actor->canActOnAgency($message->agency_id);
    }

    /**
     * @throws CrmException|ValidationException
     */
    public function handle(CustomerMessage $message, string $body, bool $resolve, User $actor): CustomerMessage
    {
        if (! $this->canReply($actor, $message)) {
            throw CrmException::notAllowed('ce message');
        }

        $body = trim($body);

        if (mb_strlen($body) < self::MIN_BODY || mb_strlen($body) > self::MAX_BODY) {
            throw ValidationException::withMessages(['body' => 'Réponse de '.self::MIN_BODY.' à '.self::MAX_BODY.' caractères.']);
        }

        $answered = DB::transaction(function () use ($message, $body, $resolve, $actor): CustomerMessage {
            /** @var CustomerMessage $locked */
            $locked = CustomerMessage::query()->lockForUpdate()->findOrFail($message->id);

            if ($locked->status === CustomerMessageStatus::Resolved) {
                throw ValidationException::withMessages(['body' => 'Cette demande est déjà close.']);
            }

            $now = CarbonImmutable::now();
            $locked->replies()->create(['user_id' => $actor->id, 'body' => $body]);
            $locked->fill([
                'status' => $resolve ? CustomerMessageStatus::Resolved : CustomerMessageStatus::Answered,
                'last_reply_at' => $now,
            ])->save();

            if ($resolve) {
                $this->resolveComplaint($locked, $body, $now);
            }

            return $locked;
        });

        if ($answered->customer_account_id !== null) {
            CustomerAccount::query()->find($answered->customer_account_id)?->notify(new CustomerMessageNotification(
                $resolve ? CustomerMessageNotification::RESOLVED : CustomerMessageNotification::ANSWERED,
            ));
        }

        return $answered;
    }

    private function resolveComplaint(CustomerMessage $message, string $body, CarbonImmutable $now): void
    {
        if ($message->complaint_id === null) {
            return;
        }

        $complaint = Complaint::query()->withoutGlobalScopes()->lockForUpdate()->find($message->complaint_id);

        if ($complaint === null || $complaint->status === ComplaintStatus::Resolved) {
            return;
        }

        $complaint->fill(['status' => ComplaintStatus::Resolved, 'resolved_at' => $now])->save();

        if ($complaint->interaction_id !== null) {
            CustomerInteraction::query()->withoutGlobalScopes()->whereKey($complaint->interaction_id)->first()
                ?->fill(['follow_up' => mb_substr($body, 0, RecordInteraction::MAX_FOLLOW_UP)])->save();
        }
    }
}
