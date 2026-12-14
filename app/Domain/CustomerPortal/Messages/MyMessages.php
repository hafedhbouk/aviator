<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Messages;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Profile\MyProfile;
use App\Domain\Notifications\CustomerRequestAlert;
use App\Enums\ComplaintStatus;
use App\Enums\ContractStatus;
use App\Enums\CustomerMessageStatus;
use App\Enums\CustomerMessageType;
use App\Enums\ReservationStatus;
use App\Models\Agency;
use App\Models\Complaint;
use App\Models\Contract;
use App\Models\CustomerAccount;
use App\Models\CustomerInteraction;
use App\Models\CustomerMessage;
use App\Models\CustomerMessageReply;
use App\Models\Reservation;
use App\Settings\CrmSettings;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * « Messages » de l'espace client (C-Messages, L-18, lot L13 de la phase 11) : question,
 * réclamation ou demande de modification, liée ou non à une location, et réponses de l'agence.
 *
 * - Agence destinataire : celle de la location concernée, sinon l'agence d'origine du client.
 * - Chaque nouveau message est inscrit au journal des interactions du client (K-14, type
 *   « Message en ligne », ou « Réclamation ») ; une réclamation ouvre aussi une réclamation
 *   (K-15), sans responsable, avec l'échéance par défaut (Q99). Le client n'en voit rien.
 * - Les utilisateurs de l'agence sont prévenus par une notification générique (RG-20).
 * - Le client voit « Agence de … », jamais le nom de l'utilisateur qui a répondu.
 * - Compte sans fiche : pas de message (comme les pièces, lot L5).
 * - Pièce jointe (photo) de la maquette : non retenue (écart, contenus_et_ecarts.md §2).
 */
final class MyMessages
{
    public const FIELD_TYPE = 'type';

    public const FIELD_RENTAL = 'location';

    public const FIELD_SUBJECT = 'objet';

    public const FIELD_BODY = 'message';

    public const MAX_SUBJECT = 120;

    public const MAX_BODY = 2000;

    /** Fils affichés, du plus récent au plus ancien. */
    public const LIMIT = 30;

    /** Locations proposées dans le formulaire, des plus récentes aux plus anciennes. */
    public const RENTAL_CHOICES = 20;

    private const RESERVATION_PREFIX = 'r:';

    private const CONTRACT_PREFIX = 'c:';

    public function __construct(
        private readonly CustomerPortal $portal,
        private readonly MyProfile $profile,
        private readonly CustomerRequestAlert $alert,
        private readonly CrmSettings $settings,
    ) {}

    /** Le compte peut écrire : il a une fiche active. */
    public function canSend(CustomerAccount $account): bool
    {
        return $this->profile->customer($account) !== null;
    }

    /**
     * Fils du client connecté, le plus récent d'abord. Les réponses non lues restent
     * signalées ; markRead() les marque lues après l'affichage.
     *
     * @return list<MessageThread>
     */
    public function threads(): array
    {
        $agencies = [];

        return $this->portal->owned(CustomerMessage::class)
            ->with(['replies', 'contract', 'reservation'])
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(function (CustomerMessage $message) use (&$agencies): MessageThread {
                $agencies[$message->agency_id] ??= self::agencyLabel($message->agency_id);

                return $this->thread($message, $agencies[$message->agency_id]);
            })
            ->values()->all();
    }

    /** Réponses de l'agence pas encore lues : pastille de l'onglet « Messages ». */
    public function unreadCount(): int
    {
        return $this->unread()->count();
    }

    /** Marque lues les réponses de l'agence, une fois la page affichée. */
    public function markRead(): void
    {
        $this->unread()->update(['customer_read_at' => CarbonImmutable::now()]);
    }

    public function form(): MessageForm
    {
        $types = [];

        foreach (CustomerMessageType::cases() as $type) {
            $types[$type->value] = $type->label();
        }

        $rentals = [];

        foreach ($this->portal->owned(Reservation::class)
            ->whereIn('status', array_map(fn (ReservationStatus $s): string => $s->value, [ReservationStatus::Pending, ReservationStatus::Confirmed]))
            ->orderByDesc('starts_at')->limit(self::RENTAL_CHOICES)->get() as $reservation) {
            $rentals[self::RESERVATION_PREFIX.$reservation->ulid] = 'Réservation '.$reservation->number.' · '.Format::date($reservation->starts_at);
        }

        foreach ($this->portal->owned(Contract::class)
            ->where('status', '!=', ContractStatus::Draft->value)
            ->orderByDesc('starts_at')->limit(self::RENTAL_CHOICES)->get() as $contract) {
            $rentals[self::CONTRACT_PREFIX.$contract->ulid] = 'Contrat '.$contract->number.' · '.Format::date($contract->starts_at);
        }

        return new MessageForm($types, $rentals);
    }

    /**
     * Nouveau fil : interaction (K-14), réclamation (K-15) le cas échéant, alerte de l'agence.
     *
     * @param  array<string, mixed>  $input  type, location, objet, message
     *
     * @throws ValidationException
     */
    public function send(CustomerAccount $account, array $input): CustomerMessage
    {
        $customer = $this->profile->customer($account);

        if ($customer === null) {
            throw ValidationException::withMessages([self::FIELD_BODY => 'Votre fiche client n\'existe pas encore : écrivez-nous après votre première réservation.']);
        }

        $values = $this->validate($input);
        $type = CustomerMessageType::from($values[self::FIELD_TYPE]);
        [$contract, $reservation] = $this->rental($values[self::FIELD_RENTAL] ?? null);

        if ($type === CustomerMessageType::Change && $reservation === null) {
            throw ValidationException::withMessages([self::FIELD_RENTAL => 'Choisissez la réservation à modifier.']);
        }

        $agencyId = $contract->agency_id ?? $reservation->agency_id ?? $customer->origin_agency_id;
        $subject = trim($values[self::FIELD_SUBJECT]);
        $body = trim($values[self::FIELD_BODY]);

        $message = DB::transaction(function () use ($customer, $account, $agencyId, $type, $contract, $reservation, $subject, $body): CustomerMessage {
            $interaction = CustomerInteraction::query()->create([
                'customer_id' => $customer->id,
                'agency_id' => $agencyId,
                'user_id' => null,
                'type' => $type->interactionType(),
                'subject' => $subject,
                'body' => $body,
                'occurred_at' => CarbonImmutable::now(),
            ]);

            $complaint = $type === CustomerMessageType::Complaint
                ? Complaint::query()->create([
                    'customer_id' => $customer->id,
                    'agency_id' => $agencyId,
                    'interaction_id' => $interaction->id,
                    'assigned_to' => null,
                    'subject' => $subject,
                    'body' => $body,
                    'status' => ComplaintStatus::Open,
                    'due_on' => CarbonImmutable::today()->addDays(max(1, $this->settings->complaint_due_days))->toDateString(),
                    'created_by' => null,
                ])
                : null;

            $message = CustomerMessage::query()->create([
                'customer_id' => $customer->id,
                'customer_account_id' => $account->id,
                'agency_id' => $agencyId,
                'type' => $type,
                'contract_id' => $contract?->id,
                'reservation_id' => $reservation?->id,
                'subject' => $subject,
                'status' => CustomerMessageStatus::Sent,
                'interaction_id' => $interaction->id,
                'complaint_id' => $complaint?->id,
            ]);

            $message->replies()->create(['user_id' => null, 'body' => $body]);

            return $message;
        });

        $this->alert->messageReceived($message);

        return $message;
    }

    /**
     * Réponse du client dans un fil ouvert : le fil repasse « Envoyée ».
     *
     * @param  array<string, mixed>  $input  message
     *
     * @throws ValidationException fil clos ou texte invalide
     */
    public function reply(string $publicId, array $input): ?CustomerMessage
    {
        $message = $this->find($publicId);

        if ($message === null) {
            return null;
        }

        if ($message->status === CustomerMessageStatus::Resolved) {
            throw ValidationException::withMessages([self::FIELD_BODY => 'Cette demande est close : écrivez un nouveau message.']);
        }

        $body = trim((string) Validator::make($input, [
            self::FIELD_BODY => ['required', 'string', 'max:'.self::MAX_BODY],
        ], attributes: [self::FIELD_BODY => 'message'])->validate()[self::FIELD_BODY]);

        DB::transaction(function () use ($message, $body): void {
            $message->replies()->create(['user_id' => null, 'body' => $body]);
            $message->fill(['status' => CustomerMessageStatus::Sent])->touch();
        });

        $this->alert->messageReceived($message);

        return $message;
    }

    /** Fil du client connecté ; null pour toute autre adresse (404). */
    public function find(string $publicId): ?CustomerMessage
    {
        return $this->portal->owned(CustomerMessage::class)->where('ulid', strtolower($publicId))->first();
    }

    private function thread(CustomerMessage $message, string $agency): MessageThread
    {
        $entries = $message->replies->map(fn (CustomerMessageReply $reply): MessageEntry => new MessageEntry(
            fromCustomer: $reply->fromCustomer(),
            author: $reply->fromCustomer() ? 'Vous' : $agency,
            at: $reply->created_at,
            body: $reply->body,
        ))->values()->all();

        $rental = $message->contract !== null
            ? 'Contrat '.$message->contract->number
            : ($message->reservation !== null ? 'Réservation '.$message->reservation->number : null);

        $lastActivity = $message->last_reply_at !== null
            ? 'Réponse de l\''.lcfirst($agency).' · '.Format::date($message->last_reply_at)
            : 'Envoyée le '.Format::date($message->created_at);

        return new MessageThread(
            publicId: $message->ulid,
            type: $message->type->label(),
            rental: $rental,
            status: $message->status,
            subject: $message->subject,
            lastActivity: $lastActivity,
            unread: self::isUnread($message),
            canReply: $message->status !== CustomerMessageStatus::Resolved,
            entries: $entries,
        );
    }

    /**
     * @return Builder<CustomerMessage>
     */
    private function unread(): Builder
    {
        return $this->portal->owned(CustomerMessage::class)
            ->whereNotNull('last_reply_at')
            ->where(fn ($query) => $query->whereNull('customer_read_at')->orWhereColumn('customer_read_at', '<', 'last_reply_at'));
    }

    private static function isUnread(CustomerMessage $message): bool
    {
        return $message->last_reply_at !== null
            && ($message->customer_read_at === null || $message->customer_read_at->lessThan($message->last_reply_at));
    }

    /** « Agence de Sousse » : le client ne voit jamais le nom de l'utilisateur. */
    private static function agencyLabel(int $agencyId): string
    {
        $city = Agency::query()->whereKey($agencyId)->value('city');

        return 'Agence de '.(is_string($city) && $city !== '' ? $city : 'location');
    }

    /**
     * Location choisie, parmi celles du client connecté seulement.
     *
     * @return array{0: Contract|null, 1: Reservation|null}
     *
     * @throws ValidationException
     */
    private function rental(?string $choice): array
    {
        if ($choice === null || $choice === '') {
            return [null, null];
        }

        if (str_starts_with($choice, self::CONTRACT_PREFIX)) {
            $contract = $this->portal->owned(Contract::class)
                ->where('ulid', strtolower(substr($choice, strlen(self::CONTRACT_PREFIX))))
                ->where('status', '!=', ContractStatus::Draft->value)
                ->first();

            if ($contract !== null) {
                return [$contract, null];
            }
        }

        if (str_starts_with($choice, self::RESERVATION_PREFIX)) {
            $reservation = $this->portal->owned(Reservation::class)
                ->where('ulid', strtolower(substr($choice, strlen(self::RESERVATION_PREFIX))))
                ->whereIn('status', array_map(fn (ReservationStatus $s): string => $s->value, [ReservationStatus::Pending, ReservationStatus::Confirmed]))
                ->first();

            if ($reservation !== null) {
                return [null, $reservation];
            }
        }

        throw ValidationException::withMessages([self::FIELD_RENTAL => 'Location inconnue : choisissez-la dans la liste.']);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{type: string, location?: string|null, objet: string, message: string}
     */
    private function validate(array $input): array
    {
        /** @var array{type: string, location?: string|null, objet: string, message: string} */
        return Validator::make($input, [
            self::FIELD_TYPE => ['required', Rule::enum(CustomerMessageType::class)],
            self::FIELD_RENTAL => ['nullable', 'string', 'max:40'],
            self::FIELD_SUBJECT => ['required', 'string', 'max:'.self::MAX_SUBJECT],
            self::FIELD_BODY => ['required', 'string', 'max:'.self::MAX_BODY],
        ], attributes: [
            self::FIELD_TYPE => 'type de demande', self::FIELD_RENTAL => 'location', self::FIELD_SUBJECT => 'objet', self::FIELD_BODY => 'message',
        ])->validate();
    }
}
