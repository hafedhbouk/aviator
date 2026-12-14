<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\ComplaintAssignees;
use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\ComplaintStatus;
use App\Enums\InteractionType;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\CustomerInteraction;
use App\Models\User;
use App\Settings\CrmSettings;
use App\Support\Agency\CurrentAgency;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Interaction avec un client (K-14) : appel entrant ou sortant, e-mail, visite,
 * réclamation, litige, avec la suite donnée.
 *
 * - Saisie par tout utilisateur qui peut ouvrir la fiche du client (D60), refus journalisé.
 * - Agence de l'interaction : l'agence courante de l'utilisateur ; pour un profil de toutes
 *   les agences, l'agence d'origine du client. L'interaction n'est lue que dans cette agence
 *   et par les profils de toutes les agences (RG-13).
 * - Une réclamation ou un litige ouvre une réclamation (K-15) dans la même agence :
 *   responsable parmi les utilisateurs actifs de l'agence (par défaut l'auteur), échéance
 *   proposée par le réglage `crm.complaint_due_days` (Q99).
 * - Objet, texte et suite donnée ne sont jamais recopiés dans les journaux ni dans une
 *   notification (RG-20) : l'audit ne garde que les identifiants.
 */
final class RecordInteraction
{
    public const MAX_BODY = 5000;

    public const MAX_FOLLOW_UP = 2000;

    public function __construct(
        private readonly CurrentAgency $currentAgency,
        private readonly CustomerRecordAccess $records,
        private readonly ComplaintAssignees $assignees,
        private readonly CrmSettings $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $data  type, subject, body, follow_up, occurred_at, assigned_to, due_on
     *
     * @throws CrmException|ValidationException
     */
    public function handle(Customer $customer, array $data, User $actor): CustomerInteraction
    {
        if (! $actor->is_active || $actor->profile() === null || ! $this->records->allows($actor, $customer)) {
            throw CrmException::notAllowed('les interactions de ce client');
        }

        $agencyId = $this->agencyOf($actor, $customer);
        $values = $this->validate($data, $agencyId);
        $type = InteractionType::from($values['type']);

        return DB::transaction(function () use ($customer, $actor, $agencyId, $values, $type): CustomerInteraction {
            $interaction = CustomerInteraction::query()->create([
                'customer_id' => $customer->id,
                'agency_id' => $agencyId,
                'user_id' => $actor->id,
                'type' => $type,
                'subject' => trim($values['subject']),
                'body' => trim($values['body']),
                'follow_up' => self::text($values['follow_up'] ?? null),
                'occurred_at' => isset($values['occurred_at']) ? CarbonImmutable::parse($values['occurred_at']) : CarbonImmutable::now(),
            ]);

            if ($type->opensComplaint()) {
                Complaint::query()->create([
                    'customer_id' => $customer->id,
                    'agency_id' => $agencyId,
                    'interaction_id' => $interaction->id,
                    'assigned_to' => $values['assigned_to'] ?? $this->defaultAssignee($actor, $agencyId),
                    'subject' => $interaction->subject,
                    'body' => $interaction->body,
                    'status' => ComplaintStatus::Open,
                    'due_on' => $values['due_on'] ?? $this->defaultDueOn()->toDateString(),
                    'created_by' => $actor->id,
                ]);
            }

            return $interaction;
        });
    }

    /** Échéance proposée à l'ouverture d'une réclamation (Q99). */
    public function defaultDueOn(): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays(max(1, $this->settings->complaint_due_days));
    }

    /**
     * Agence de saisie : l'agence courante de l'utilisateur ; pour un profil de toutes les
     * agences, l'agence d'origine du client.
     */
    public function agencyOf(User $actor, Customer $customer): int
    {
        return $this->currentAgency->id($actor) ?? $actor->agency_id ?? $customer->origin_agency_id;
    }

    private function defaultAssignee(User $actor, int $agencyId): ?int
    {
        return $this->assignees->canHandle($actor, $agencyId) ? $actor->id : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, subject: string, body: string, follow_up?: string|null, occurred_at?: string|null, assigned_to?: int|null, due_on?: string|null}
     */
    private function validate(array $data, int $agencyId): array
    {
        $complaint = InteractionType::tryFrom((string) ($data['type'] ?? ''))?->opensComplaint() ?? false;

        /** @var array{type: string, subject: string, body: string, follow_up?: string|null, occurred_at?: string|null, assigned_to?: int|null, due_on?: string|null} */
        return Validator::make($data, [
            'type' => ['required', Rule::enum(InteractionType::class)->except([InteractionType::Online])],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:'.self::MAX_BODY],
            'follow_up' => ['nullable', 'string', 'max:'.self::MAX_FOLLOW_UP],
            'occurred_at' => ['nullable', 'date', 'before_or_equal:now'],
            'assigned_to' => $complaint
                ? ['nullable', 'integer', Rule::in($this->assignees->for($agencyId)->modelKeys())]
                : ['prohibited'],
            'due_on' => $complaint ? ['nullable', 'date', 'after_or_equal:today'] : ['prohibited'],
        ], attributes: [
            'type' => 'type', 'subject' => 'objet', 'body' => 'compte rendu', 'follow_up' => 'suite donnée',
            'occurred_at' => 'date', 'assigned_to' => 'responsable', 'due_on' => 'échéance',
        ])->validate();
    }

    private static function text(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
