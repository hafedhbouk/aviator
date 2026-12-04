<?php

declare(strict_types=1);

namespace App\Domain\Crm;

use App\Domain\Crm\Actions\RecordConsent;
use App\Models\Customer;
use App\Models\CustomerConsent;
use App\Models\Driver;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Ui\Format;

/**
 * Contenu de la fiche client (BO-Client-Fiche, K-01, K-07, K-13), selon le profil :
 *
 * - super admin : identité complète, coordonnées, date de naissance ;
 * - admin et agence : informations nécessaires au contrat (K-04) ; date de naissance
 *   masquée, téléphone « visible pendant une location » (Q4), adresse et e-mail
 *   réservés au super admin (RG-14).
 *
 * Numéros de pièce et de permis : jamais en clair, même pour le super admin (fin du
 * numéro seulement). La vue n'affiche que ce que cette classe renvoie.
 */
final class CustomerProfile
{
    public const ID_DOCUMENT_TYPES = ['cin' => 'CIN', 'passport' => 'Passeport', 'residence_permit' => 'Titre de séjour'];

    public function __construct(
        private readonly Customer $customer,
        private readonly User $viewer,
    ) {}

    public function fullAccess(): bool
    {
        return $this->viewer->checkPermissionTo(Permission::CustomersAddressBook->value);
    }

    /**
     * « Particulière · cliente depuis le 05/06/2025 · agence d'origine Sfax · source : … ».
     */
    public function subtitle(): string
    {
        $parts = [$this->customer->type->label()];

        if ($this->customer->created_at !== null) {
            $parts[] = 'client depuis le '.Format::date($this->customer->created_at);
        }

        $parts[] = 'agence d\'origine '.($this->customer->originAgency->name ?? '—');

        if (filled($this->customer->acquisition_source)) {
            $parts[] = 'source : '.$this->customer->acquisition_source;
        }

        return implode(' · ', $parts);
    }

    /**
     * Lignes « Identité et permis » : libellé, valeur, masquée (glyphe ▣) ou non.
     *
     * @return list<array{label: string, value: string, masked: bool}>
     */
    public function identityRows(): array
    {
        $customer = $this->customer;
        $full = $this->fullAccess();
        $rows = [];
        $row = function (string $label, ?string $value, bool $masked = false) use (&$rows): void {
            $rows[] = ['label' => $label, 'value' => $value ?? '—', 'masked' => $masked];
        };

        $row('Type', $customer->type->label());

        if ($customer->company_name !== null && $customer->type->value === 'company') {
            $row('Matricule fiscal', $customer->tax_id);
            $row('RNE', $customer->trade_register);
        }

        $row('Pièce d\'identité', $customer->id_document_number !== null
            ? (self::ID_DOCUMENT_TYPES[$customer->id_document_type] ?? 'Pièce').' · se terminant par '.self::tail($customer->id_document_number)
                .($customer->id_document_expires_at !== null ? ' · valide jusqu\'au '.Format::date($customer->id_document_expires_at) : '')
            : 'non saisie');

        $drivers = $this->drivers();
        $own = $drivers[0] ?? null;
        $row('Permis', $own !== null
            ? 'se terminant par '.$own['tail'].($own['expires'] !== null ? ' · valide jusqu\'au '.$own['expires'] : '')
            : 'non saisi');

        if ($full) {
            $row('Date de naissance', Format::date($customer->birth_date));
            $row('Nationalité', $customer->nationality);
            $row('Téléphone', $customer->phone);
            $row('E-mail', $customer->email);
            $row('Adresse', collect([$customer->address, $customer->city, $customer->country])->filter()->implode(', ') ?: null);
            $row('Parrain', $customer->referrer?->displayName());
        } else {
            $row('Date de naissance', 'masquée', true);
            $row('Téléphone', 'visible pendant une location (Q4)', true);
            $row('Adresse, e-mail', 'réservés au super admin', true);
        }

        $consent = RecordConsent::current($customer);
        $row('Messages commerciaux', $consent?->granted
            ? 'consentis le '.Format::date($consent->recorded_at).' ('.(CustomerConsent::SOURCES[$consent->source] ?? $consent->source).')'
            : ($consent !== null ? 'retirés le '.Format::date($consent->recorded_at) : 'non consentis'));

        return $rows;
    }

    /**
     * Conducteurs associés (K-01) : nom, fin du permis, validité.
     *
     * @return list<array{name: string, tail: string, expires: string|null}>
     */
    public function drivers(): array
    {
        return $this->customer->drivers()->orderBy('id')->get()
            ->map(fn (Driver $driver): array => [
                'name' => trim($driver->first_name.' '.$driver->last_name),
                'tail' => self::tail($driver->license_number),
                'expires' => $driver->license_expires_on !== null ? Format::date($driver->license_expires_on) : null,
            ])->values()->all();
    }

    public function consentGranted(): bool
    {
        return RecordConsent::current($this->customer)->granted ?? false;
    }

    private static function tail(string $number): string
    {
        $compact = preg_replace('/[^A-Za-z0-9]/', '', $number) ?? '';

        return mb_substr($compact, -3);
    }
}
