<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\ComplaintAssignees;
use App\Domain\Crm\Exceptions\CrmException;
use App\Models\CustomerInteraction;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Suite donnée à une interaction (K-14), saisie ou corrigée après coup, dans l'agence de
 * l'interaction (RG-13). Pour une réclamation, la suite donnée se saisit en la traitant
 * (UpdateComplaint), qui la date. Texte jamais recopié dans les journaux (RG-20).
 */
final class RecordFollowUp
{
    public function __construct(private readonly ComplaintAssignees $assignees) {}

    /**
     * @throws CrmException|ValidationException
     */
    public function handle(CustomerInteraction $interaction, string $followUp, User $actor): CustomerInteraction
    {
        if (! $actor->is_active || ! $this->assignees->canHandle($actor, $interaction->agency_id)) {
            throw CrmException::notAllowed('cette interaction');
        }

        if ($interaction->type->opensComplaint()) {
            throw new CrmException('Pour une réclamation, la suite donnée se saisit en la traitant, depuis « Suivi clients ».');
        }

        /** @var array{follow_up: string} $values */
        $values = Validator::make(['follow_up' => trim($followUp)], [
            'follow_up' => ['required', 'string', 'max:'.RecordInteraction::MAX_FOLLOW_UP],
        ], attributes: ['follow_up' => 'suite donnée'])->validate();

        $interaction->fill(['follow_up' => $values['follow_up']])->save();

        return $interaction;
    }
}
