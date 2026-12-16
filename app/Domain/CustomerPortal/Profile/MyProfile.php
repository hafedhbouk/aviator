<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Profile;

use App\Domain\Crm\Actions\RecordConsent;
use App\Domain\CustomerPortal\Accounts\PhoneNumber;
use App\Domain\CustomerPortal\CustomerPortal;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\Driver;
use App\Support\Text\SearchNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Profil du client connecté (C-Compte, L-03, lot L4 de la phase 11) : coordonnées de la
 * fiche, conducteurs supplémentaires (MyDrivers) et consentement aux messages commerciaux
 * (K-07, RecordConsent, ajout seul, daté, retirable).
 *
 * Tout ce qui se range sur la fiche client exige un compte rattaché (D110) : sans fiche, la
 * page montre les coordonnées du compte et explique que la fiche naît à la première
 * réservation (D125) ou au rattachement (L-02). L'adresse e-mail du compte, identifiant de
 * connexion vérifié, ne se change pas ici.
 */
final class MyProfile
{
    public function __construct(
        private readonly CustomerPortal $portal,
        private readonly RecordConsent $consents,
    ) {}

    public function overview(CustomerAccount $account): ProfileOverview
    {
        $customer = $this->customer($account);

        if ($customer === null) {
            return new ProfileOverview(
                name: $account->name,
                sinceYear: $account->created_at?->year,
                rentals: 0,
                email: $account->email,
                emailVerified: $account->email_verified_at !== null,
                phone: $account->phone,
                address: null,
                hasRecord: false,
                drivers: [],
                marketingConsent: false,
                consentRecordedAt: null,
            );
        }

        $consent = RecordConsent::current($customer);

        return new ProfileOverview(
            name: $customer->displayName() !== '' ? $customer->displayName() : $account->name,
            sinceYear: $customer->created_at?->year,
            rentals: $this->portal->owned(Contract::class)
                ->whereIn('status', [ContractStatus::Active->value, ContractStatus::Returned->value, ContractStatus::Closed->value])
                ->count(),
            email: $account->email ?? $customer->email,
            emailVerified: $account->email !== null && $account->email_verified_at !== null,
            phone: $customer->phone ?? $account->phone,
            address: collect([$customer->address, $customer->city])->filter(fn (?string $part): bool => filled($part))->implode(', ') ?: null,
            hasRecord: true,
            drivers: app(MyDrivers::class)->cards($customer),
            marketingConsent: $consent->granted ?? false,
            consentRecordedAt: $consent?->recorded_at,
        );
    }

    /**
     * Valeurs du formulaire « Coordonnées » ; null sans fiche rattachée.
     *
     * @return array{phone: string, address: string, city: string}|null
     */
    public function contactForm(CustomerAccount $account): ?array
    {
        $customer = $this->customer($account);

        return $customer === null ? null : [
            'phone' => (string) $customer->phone,
            'address' => (string) $customer->address,
            'city' => (string) $customer->city,
        ];
    }

    /**
     * Téléphone, adresse et ville de la fiche ; changement journalisé (AuditsChanges).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateContact(CustomerAccount $account, array $data): void
    {
        $customer = $this->customer($account) ?? throw ValidationException::withMessages(['phone' => 'Votre fiche client n\'existe pas encore.']);

        $text = fn (string $key): ?string => is_scalar($data[$key] ?? null) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;
        $values = ['phone' => $text('phone'), 'address' => $text('address'), 'city' => $text('city')];

        Validator::make($values, [
            'phone' => ['required', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
        ], attributes: ['phone' => 'téléphone', 'address' => 'adresse', 'city' => 'ville'])->validate();

        $phone = PhoneNumber::normalize((string) $values['phone'])
            ?? throw ValidationException::withMessages(['phone' => 'Saisissez un numéro de téléphone valide, par exemple 98 412 305.']);

        $customer->forceFill(['phone' => $phone, 'address' => $values['address'], 'city' => $values['city']])->save();
    }

    /** Donne ou retire le consentement aux messages commerciaux (K-07) ; faux sans fiche. */
    public function setMarketingConsent(CustomerAccount $account, bool $granted): bool
    {
        $customer = $this->customer($account);

        if ($customer === null) {
            return false;
        }

        $this->consents->fromPortal($customer, $granted);

        return true;
    }

    /** Fiche rattachée au compte connecté, par la portée de l'espace client. */
    public function customer(CustomerAccount $account): ?Customer
    {
        return $account->customer_id === null ? null
            : $this->portal->owned(Customer::class, 'id')->whereNull('anonymized_at')->first();
    }

    /** Le conducteur est le titulaire de la fiche (Q47) : même nom. */
    public static function isHolder(Driver $driver, Customer $customer): bool
    {
        return SearchNormalizer::nameKey(trim($driver->first_name.' '.$driver->last_name)) === $customer->name_key;
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('app.timezone'))->startOfDay();
    }
}
