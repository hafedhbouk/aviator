<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\Crm\Actions\RecordConsent;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\CustomerAccountStatus;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountCode;
use App\Models\CustomerDocument;
use App\Models\CustomerMessage;
use App\Models\CustomerReminder;
use App\Models\Driver;
use App\Models\Invoice;
use App\Models\Review;
use App\Models\User;
use App\Settings\OnlineSettings;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Traitement des demandes de suppression de compte par le super admin (L-05, D119, lot L17).
 *
 * Effacé : le compte (identifiants, nom, préférences, appareils, notifications, codes), les
 * pièces envoyées et leurs fichiers, les messages en ligne, le commentaire des avis (la note
 * reste, anonyme), les coordonnées de la fiche (téléphone, e-mail, adresse, naissance,
 * nationalité), les conducteurs absents des contrats ; consentement commercial retiré.
 *
 * Conservé pendant la durée légale (Q118) : factures (identité figée sur la facture),
 * contrats et cautions, donc le nom, la pièce d'identité et les conducteurs imprimés sur le
 * contrat. Une fiche sans contrat ni facture est anonymisée entièrement (`anonymized_at`).
 *
 * Les valeurs effacées ne sont jamais copiées dans le journal : une seule entrée nomme les
 * données effacées.
 */
final readonly class AccountErasure
{
    /** Coordonnées effacées sur toute fiche. */
    private const CONTACT_FIELDS = ['phone', 'email', 'address', 'city', 'country', 'birth_date', 'nationality'];

    /** Identité effacée en plus sur une fiche sans contrat ni facture. */
    private const IDENTITY_FIELDS = ['company_name', 'tax_id', 'id_document_type', 'id_document_number', 'id_document_expires_at'];

    public function __construct(private OnlineSettings $settings, private RecordConsent $consents) {}

    public static function allowed(?User $user): bool
    {
        return $user !== null && $user->is_active && $user->profile() === Role::SuperAdmin;
    }

    /**
     * Demandes à traiter, la plus ancienne d'abord.
     *
     * @return Collection<int, CustomerAccount>
     */
    public function pending(): Collection
    {
        return CustomerAccount::query()
            ->whereNotNull('deletion_requested_at')
            ->whereNull('data_erased_at')
            ->orderBy('deletion_requested_at')
            ->get();
    }

    public function count(): int
    {
        return CustomerAccount::query()->whereNotNull('deletion_requested_at')->whereNull('data_erased_at')->count();
    }

    public function dueAt(CustomerAccount $account): CarbonImmutable
    {
        return CarbonImmutable::instance($account->deletion_requested_at ?? CarbonImmutable::now())->addDays($this->settings->deletion_due_days);
    }

    /**
     * La fiche garde-t-elle son identité (contrat ou facture à conserver) ?
     */
    public function keepsIdentity(CustomerAccount $account): bool
    {
        if ($account->customer_id === null) {
            return false;
        }

        return Contract::query()->withoutGlobalScopes()->where('customer_id', $account->customer_id)->exists()
            || Invoice::query()->withoutGlobalScopes()->where('customer_id', $account->customer_id)->exists();
    }

    /**
     * @throws CrmException utilisateur autre que le super admin, ou demande absente ou déjà traitée
     */
    public function erase(CustomerAccount $account, User $actor): void
    {
        if (! self::allowed($actor)) {
            throw CrmException::notAllowed('les demandes de suppression de compte');
        }

        if ($account->deletion_requested_at === null || $account->data_erased_at !== null) {
            throw CrmException::notAllowed('ce compte (aucune demande de suppression en attente)');
        }

        $customer = $account->customer_id === null ? null : Customer::query()->withoutGlobalScopes()->find($account->customer_id);
        $keepsIdentity = $this->keepsIdentity($account);
        $files = [];

        DB::transaction(function () use ($account, $actor, $customer, $keepsIdentity, &$files): void {
            $documents = CustomerDocument::query()->withoutGlobalScopes()
                ->where(fn (Builder $query) => $customer === null
                    ? $query->where('customer_account_id', $account->id)
                    : $query->where('customer_account_id', $account->id)->orWhere('customer_id', $customer->id))
                ->get();
            $files = $documents->pluck('file_path')->filter()->values()->all();

            // Écritures sans journal automatique : les valeurs effacées n'y sont pas recopiées.
            activity()->withoutLogs(function () use ($account, $customer, $keepsIdentity, $documents): void {
                $documents->each(fn (CustomerDocument $document): ?bool => $document->delete());

                CustomerMessage::query()->withoutGlobalScopes()
                    ->where(fn (Builder $query) => $customer === null
                        ? $query->where('customer_account_id', $account->id)
                        : $query->where('customer_account_id', $account->id)->orWhere('customer_id', $customer->id))
                    ->get()
                    ->each(fn (CustomerMessage $message): ?bool => $message->delete());

                Review::query()->withoutGlobalScopes()->where('customer_account_id', $account->id)->get()
                    ->each(fn (Review $review): bool => $review->forceFill(['comment' => null, 'customer_account_id' => null])->save());

                $account->pushSubscriptions()->delete();
                $account->notifications()->delete();
                CustomerAccountCode::query()->where('customer_account_id', $account->id)->delete();
                CustomerReminder::query()->where('customer_account_id', $account->id)->delete();

                if ($customer !== null) {
                    Driver::query()->where('customer_id', $customer->id)
                        ->whereDoesntHave('contracts', fn (Builder $query) => $query->withoutGlobalScopes())
                        ->get()
                        ->each(fn (Driver $driver): ?bool => $driver->delete());

                    $customer->forceFill(array_fill_keys(self::CONTACT_FIELDS, null));

                    if (! $keepsIdentity) {
                        $customer->forceFill(array_fill_keys(self::IDENTITY_FIELDS, null) + [
                            'first_name' => 'Client',
                            'last_name' => 'anonymisé',
                            'anonymized_at' => CarbonImmutable::now(),
                        ]);
                    }

                    $customer->save();
                }

                $account->forceFill([
                    'name' => 'Compte supprimé',
                    'email' => null,
                    'phone' => null,
                    'email_verified_at' => null,
                    'password' => Hash::make(Str::random(40)),
                    'remember_token' => null,
                    'link_document_hash' => null,
                    'notification_preferences' => null,
                    'marketing_consent_at' => null,
                    'status' => CustomerAccountStatus::Closed,
                    'data_erased_at' => CarbonImmutable::now(),
                ])->save();
            });

            if ($customer !== null) {
                $this->consents->fromPortal($customer, false);
            }

            activity('audit')
                ->performedOn($account)
                ->causedBy($actor)
                ->event('customer_data_erased')
                ->withProperties([
                    'customer_id' => $customer?->id,
                    'identity_kept' => $keepsIdentity,
                    'erased' => array_values(array_filter([
                        'compte', 'pièces envoyées', 'messages en ligne', 'commentaires des avis', 'appareils et notifications',
                        $customer === null ? null : 'coordonnées de la fiche',
                        $customer === null ? null : 'conducteurs absents des contrats',
                        $customer !== null && ! $keepsIdentity ? 'identité de la fiche' : null,
                    ])),
                ])
                ->log('Données du compte client effacées sur demande (L-05, D119)');
        });

        // Fichiers retirés après l'enregistrement : un échec de la base ne perd aucune pièce.
        $disk = Storage::disk(PrivateFiles::DISK);

        foreach ($files as $path) {
            $disk->delete($path);
        }
    }
}
