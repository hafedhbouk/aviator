<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\Exceptions\CrmException;
use App\Models\SiteMessage;
use App\Models\User;
use App\Policies\ComplaintPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Marque « traité » le message d'un visiteur (D128). L'agence a répondu par téléphone ou depuis
 * sa messagerie : l'application n'envoie aucun e-mail. Même droit que les réclamations (D13),
 * dans l'agence du message (RG-13). Un message déjà traité garde son premier traitement.
 */
final readonly class HandleSiteMessage
{
    public function __construct(private ComplaintPolicy $complaints) {}

    public function canHandle(User $actor, SiteMessage $message): bool
    {
        return $this->complaints->viewAny($actor) && $actor->canActOnAgency($message->agency_id);
    }

    /**
     * @throws CrmException
     */
    public function handle(SiteMessage $message, User $actor): SiteMessage
    {
        if (! $this->canHandle($actor, $message)) {
            throw CrmException::notAllowed('ce message');
        }

        return DB::transaction(function () use ($message, $actor): SiteMessage {
            $locked = SiteMessage::query()->lockForUpdate()->findOrFail($message->id);

            if ($locked->handled_at === null) {
                $locked->fill(['handled_at' => CarbonImmutable::now(), 'handled_by' => $actor->id])->save();
            }

            return $locked;
        });
    }
}
