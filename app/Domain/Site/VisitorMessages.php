<?php

declare(strict_types=1);

namespace App\Domain\Site;

use App\Domain\CustomerPortal\Accounts\PhoneNumber;
use App\Domain\CustomerPortal\Catalogue\PublicCatalogue;
use App\Domain\Notifications\CustomerRequestAlert;
use App\Enums\ContactSubject;
use App\Models\SiteMessage;
use App\Settings\OnlineSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Formulaire de contact des visiteurs (D128, lot S5).
 *
 * - Ouvert si le site l'est et si le super admin l'a ouvert (online.site_contact_enabled),
 *   fermé par défaut tant que la déclaration à l'INPDP n'est pas faite (Q67).
 * - Le message est enregistré à part pour l'agence choisie : ni fiche client, ni interaction,
 *   ni e-mail envoyé. Un téléphone ou une adresse e-mail est exigé, pour pouvoir répondre.
 * - Sujet obligatoire (lot R5), dans la liste fixe ContactSubject ; le lien « Demander un
 *   devis » d'un service le propose d'avance (paramètre FIELD_SUBJECT de l'adresse).
 * - Les utilisateurs de l'agence sont prévenus, sans donnée personnelle dans le texte (RG-20).
 */
final readonly class VisitorMessages
{
    public const FIELD_AGENCY = 'agence';

    public const FIELD_SUBJECT = 'sujet';

    public const FIELD_NAME = 'nom';

    public const FIELD_PHONE = 'telephone';

    public const FIELD_EMAIL = 'email';

    public const FIELD_BODY = 'message';

    public const FIELDS = [self::FIELD_AGENCY, self::FIELD_SUBJECT, self::FIELD_NAME, self::FIELD_PHONE, self::FIELD_EMAIL, self::FIELD_BODY];

    public const MAX_BODY = 2000;

    public function __construct(
        private OnlineSettings $settings,
        private PublicCatalogue $catalogue,
        private CustomerRequestAlert $alert,
    ) {}

    public function isOpen(): bool
    {
        return $this->settings->site_enabled && $this->settings->site_contact_enabled;
    }

    /** Durée de conservation annoncée au visiteur, en mois (Q124). */
    public function retentionMonths(): int
    {
        return $this->settings->site_message_months;
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws SiteException|ValidationException
     */
    public function send(array $input): SiteMessage
    {
        if (! $this->isOpen()) {
            throw SiteException::contactClosed();
        }

        $data = Validator::make($input, [
            self::FIELD_AGENCY => ['required', 'string', 'max:8'],
            self::FIELD_SUBJECT => ['required', 'string', Rule::enum(ContactSubject::class)],
            self::FIELD_NAME => ['required', 'string', 'min:2', 'max:120'],
            self::FIELD_PHONE => ['nullable', 'required_without:'.self::FIELD_EMAIL, 'string', 'max:32'],
            self::FIELD_EMAIL => ['nullable', 'string', 'email:rfc', 'max:190'],
            self::FIELD_BODY => ['required', 'string', 'min:5', 'max:'.self::MAX_BODY],
        ], [
            self::FIELD_AGENCY.'.required' => 'Choisissez une agence.',
            self::FIELD_SUBJECT.'.required' => 'Choisissez le sujet de votre message.',
            self::FIELD_SUBJECT.'.enum' => 'Choisissez un sujet de la liste.',
            self::FIELD_PHONE.'.required_without' => 'Indiquez un téléphone ou une adresse e-mail pour recevoir une réponse.',
        ], [
            self::FIELD_NAME => 'nom', self::FIELD_PHONE => 'téléphone', self::FIELD_EMAIL => 'adresse e-mail', self::FIELD_BODY => 'message',
        ])->validate();

        $agency = $this->catalogue->findAgency((string) $data[self::FIELD_AGENCY]);
        $agencyId = $agency === null ? null : $this->catalogue->agencyId($agency);

        if ($agencyId === null) {
            throw ValidationException::withMessages([self::FIELD_AGENCY => 'Choisissez une agence de la liste.']);
        }

        $typed = trim((string) ($data[self::FIELD_PHONE] ?? ''));
        $phone = $typed === '' ? null : PhoneNumber::normalize($typed);

        if ($typed !== '' && $phone === null) {
            throw ValidationException::withMessages([self::FIELD_PHONE => 'Saisissez un numéro de téléphone valide, par exemple 98 412 305.']);
        }

        $message = DB::transaction(fn (): SiteMessage => SiteMessage::query()->create([
            'agency_id' => $agencyId,
            'subject' => ContactSubject::from((string) $data[self::FIELD_SUBJECT]),
            'name' => trim((string) $data[self::FIELD_NAME]),
            'phone' => $phone,
            'email' => ($data[self::FIELD_EMAIL] ?? '') ?: null,
            'body' => trim((string) $data[self::FIELD_BODY]),
        ]));

        $this->alert->siteMessageReceived($message);

        return $message;
    }
}
