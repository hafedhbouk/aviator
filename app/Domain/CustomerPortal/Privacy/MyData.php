<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Privacy;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Domain\CustomerPortal\Rentals\MyRentals;
use App\Enums\CustomerAccountStatus;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerConsent;
use App\Models\CustomerDocument;
use App\Models\CustomerMessage;
use App\Models\CustomerMessageReply;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\VehicleCategory;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * « Mes données personnelles » (L-05, D119, lot L17), pour le titulaire connecté seulement :
 *
 * - export de ses données en JSON ou en PDF, après une nouvelle saisie du mot de passe,
 *   téléchargé tout de suite (aucun lien par e-mail) et inscrit au journal ;
 * - demande de suppression du compte, après une nouvelle saisie du mot de passe : le compte
 *   est fermé tout de suite, le super admin efface ensuite les données (App\Domain\Crm\AccountErasure).
 *
 * Les données internes de l'agence (recommandations, vigilance, interactions) ne figurent
 * pas dans l'export (L-12) ; point soumis au conseil juridique (Q123).
 */
final readonly class MyData
{
    public const FORMAT_JSON = 'json';

    public const FORMAT_PDF = 'pdf';

    public function __construct(private CustomerPortal $portal, private MyRentals $rentals) {}

    /**
     * @throws ValidationException mot de passe incorrect
     */
    public function confirmPassword(CustomerAccount $account, string $password): void
    {
        if (! Hash::check($password, $account->password)) {
            throw ValidationException::withMessages(['password' => 'Mot de passe incorrect.']);
        }
    }

    /**
     * Données du titulaire connecté, inscrites au journal (format demandé, jamais le contenu).
     *
     * @return array<string, mixed>
     */
    public function export(CustomerAccount $account, string $format): array
    {
        $customer = $account->customer_id === null ? null : $this->portal->owned(Customer::class, 'id')->first();
        $categories = VehicleCategory::query()->pluck('name', 'id');

        $data = [
            'export' => ['date' => self::at(CarbonImmutable::now()), 'titulaire' => $account->name],
            'compte' => [
                'nom' => $account->name,
                'email' => $account->email,
                'telephone' => $account->phone,
                'email_verifie_le' => self::at($account->email_verified_at),
                'cree_le' => self::at($account->created_at),
                'conditions_acceptees_le' => self::at($account->getAttribute('terms_accepted_at')),
                'consentement_commercial_le' => self::at($account->getAttribute('marketing_consent_at')),
                'derniere_connexion_le' => self::at($account->last_login_at),
                'notifications_coupees' => $account->notification_preferences ?? [],
            ],
            'fiche_client' => $customer === null ? null : [
                'prenom' => $customer->first_name,
                'nom' => $customer->last_name,
                'raison_sociale' => $customer->company_name,
                'matricule_fiscal' => $customer->getAttribute('tax_id'),
                'date_de_naissance' => $customer->birth_date?->toDateString(),
                'nationalite' => $customer->nationality,
                'telephone' => $customer->getAttribute('phone'),
                'email' => $customer->getAttribute('email'),
                'adresse' => $customer->address,
                'ville' => $customer->city,
                'pays' => $customer->country,
                'piece_identite' => $customer->id_document_type,
                'piece_numero' => $customer->id_document_number,
                'piece_expire_le' => $customer->id_document_expires_at?->toDateString(),
            ],
            'conducteurs' => $customer === null ? [] : $this->portal->owned(Driver::class)->orderBy('id')->get()
                ->map(fn (Driver $driver): array => [
                    'prenom' => $driver->first_name,
                    'nom' => $driver->last_name,
                    'date_de_naissance' => $driver->getAttribute('birth_date')?->toDateString(),
                    'permis_numero' => $driver->getAttribute('license_number'),
                    'permis_obtenu_le' => $driver->getAttribute('license_issued_on')?->toDateString(),
                    'permis_expire_le' => $driver->getAttribute('license_expires_on')?->toDateString(),
                    'permis_pays' => $driver->getAttribute('license_country'),
                ])->values()->all(),
            'consentements' => $customer === null ? [] : $this->portal->owned(CustomerConsent::class)->orderBy('recorded_at')->get()
                ->map(fn (CustomerConsent $consent): array => [
                    'date' => self::at($consent->recorded_at),
                    'accorde' => $consent->granted,
                    'source' => CustomerConsent::SOURCES[$consent->source] ?? $consent->source,
                ])->values()->all(),
            'pieces_envoyees' => $customer === null ? [] : $this->portal->owned(CustomerDocument::class)->orderBy('created_at')->get()
                ->map(fn (CustomerDocument $document): array => [
                    'type' => $document->type->label(),
                    'statut' => $document->status->label(),
                    'valable_jusqu_au' => $document->valid_until?->toDateString(),
                    'envoyee_le' => self::at($document->created_at),
                ])->values()->all(),
            'reservations' => $customer === null ? [] : $this->portal->owned(Reservation::class)->orderBy('starts_at')->get()
                ->map(fn (Reservation $reservation): array => [
                    'numero' => $reservation->number,
                    'categorie' => $categories[$reservation->vehicle_category_id] ?? null,
                    'depart' => self::at($reservation->starts_at),
                    'retour' => self::at($reservation->ends_at),
                    'statut' => $reservation->status->label(),
                ])->values()->all(),
            'contrats' => $customer === null ? [] : $this->portal->owned(Contract::class)->orderBy('starts_at')->get()
                ->map(fn (Contract $contract): array => [
                    'numero' => $contract->number,
                    'categorie' => $categories[$contract->vehicle_category_id] ?? null,
                    'depart' => self::at($contract->starts_at),
                    'retour_prevu' => self::at($contract->ends_at),
                    'retour' => self::at($contract->returned_at),
                    'statut' => $contract->status->label(),
                ])->values()->all(),
            'factures' => $customer === null ? [] : $this->portal->owned(Invoice::class)->whereNotNull('number')->orderBy('issued_at')->get()
                ->map(fn (Invoice $invoice): array => [
                    'numero' => $invoice->number,
                    'type' => $invoice->type->label(),
                    'date' => self::at($invoice->issued_at),
                    'statut' => $invoice->status->label(),
                    'total_ttc' => $invoice->total_incl_tax_amount->toDecimalString(),
                ])->values()->all(),
            'cautions' => $customer === null ? [] : $this->portal->owned(Deposit::class)->orderBy('received_at')->get()
                ->map(fn (Deposit $deposit): array => [
                    'recue_le' => self::at($deposit->received_at),
                    'montant' => $deposit->amount_received->toDecimalString(),
                    'rendu' => $deposit->refunded_amount->toDecimalString(),
                    'retenu' => $deposit->retained_amount->toDecimalString(),
                ])->values()->all(),
            'messages' => $customer === null ? [] : $this->portal->owned(CustomerMessage::class)->with('replies')->orderBy('created_at')->get()
                ->map(fn (CustomerMessage $message): array => [
                    'type' => $message->type->label(),
                    'objet' => $message->subject,
                    'statut' => $message->status->label(),
                    'date' => self::at($message->created_at),
                    // Signature « Agence », jamais le nom de l'agent (L13).
                    'echanges' => $message->replies->sortBy('id')->map(fn (CustomerMessageReply $reply): array => [
                        'de' => $reply->user_id === null ? 'Vous' : 'Agence',
                        'date' => self::at($reply->created_at),
                        'texte' => $reply->body,
                    ])->values()->all(),
                ])->values()->all(),
            'avis' => Review::query()->where('customer_account_id', $account->id)->orderBy('created_at')->get()
                ->map(fn (Review $review): array => [
                    'date' => self::at($review->created_at),
                    'note' => $review->rating,
                    'commentaire' => $review->comment,
                ])->values()->all(),
            'notifications' => $account->notifications()->get()
                ->map(fn ($notification): array => [
                    'date' => self::at($notification->created_at),
                    'titre' => (string) ($notification->data['title'] ?? ''),
                    'texte' => (string) ($notification->data['body'] ?? ''),
                ])->values()->all(),
        ];

        activity('audit')
            ->performedOn($account)
            ->causedBy($account)
            ->event('customer_data_exported')
            ->withProperties(['format' => $format])
            ->log('Données personnelles exportées par le client (L-05)');

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pdf(array $data): string
    {
        return Pdf::loadView('pdf.customer-data', ['data' => $data])
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'isFontSubsettingEnabled' => true])
            ->output();
    }

    /**
     * Raison qui empêche de demander la suppression en ligne : réservation à venir ou location
     * en cours (à annuler ou à terminer d'abord) ; null si la demande est possible.
     */
    public function deletionBlocker(): ?string
    {
        $overview = $this->rentals->overview();

        if ($overview->current !== []) {
            return 'Votre location en cours doit être terminée avant la suppression de votre compte.';
        }

        if ($overview->upcoming !== []) {
            return 'Annulez d\'abord vos réservations à venir, ou demandez-le à l\'agence, avant de supprimer votre compte.';
        }

        return null;
    }

    /**
     * Demande de suppression : compte fermé tout de suite (plus de connexion), données effacées
     * ensuite par le super admin dans le délai paramétré (online.deletion_due_days, Q118).
     *
     * @throws ValidationException mot de passe incorrect ou demande impossible en ligne
     */
    public function requestDeletion(CustomerAccount $account, string $password): void
    {
        $this->confirmPassword($account, $password);

        $blocker = $this->deletionBlocker();

        if ($blocker !== null) {
            throw ValidationException::withMessages(['password' => $blocker]);
        }

        DB::transaction(function () use ($account): void {
            $account->forceFill([
                'status' => CustomerAccountStatus::Closed,
                'deletion_requested_at' => CarbonImmutable::now(),
            ])->save();

            activity('audit')
                ->performedOn($account)
                ->causedBy($account)
                ->event('customer_deletion_requested')
                ->log('Suppression du compte demandée par le client (L-05)');
        });
    }

    private static function at(?DateTimeInterface $date): ?string
    {
        return $date === null ? null : CarbonImmutable::instance($date)->setTimezone((string) config('app.timezone'))->format('Y-m-d H:i');
    }
}
