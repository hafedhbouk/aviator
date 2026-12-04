<?php

declare(strict_types=1);

namespace App\Domain\Crm\Actions;

use App\Domain\Crm\CustomerRecordAccess;
use App\Domain\Crm\Exceptions\CrmException;
use App\Enums\CustomerType;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Locking\DatabaseLock;
use App\Support\Privacy\BlindIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modification de la fiche d'un client (K-01, K-13, phase 7, lot L3).
 *
 * - Fiche accessible à l'auteur (CustomerRecordAccess, D60), sinon refus.
 * - **Identité, pièce et permis** : tout profil ayant accès à la fiche (compléter un
 *   client « à compléter » au comptoir, D63). **Coordonnées** (téléphone, e-mail,
 *   adresse) et **parrain** : super admin seulement, comme le carnet d'adresses (RG-14).
 * - Numéros de pièce et de permis jamais préremplis ni relus : une valeur vide conserve
 *   le numéro enregistré.
 * - Doublons (K-05) : une pièce ou un permis déjà connu sur une autre fiche est refusé,
 *   comparé par empreinte, sous le même verrou que la création au comptoir.
 * - Un particulier qui donne son permis devient conducteur (Q47). La mention « à
 *   compléter » tombe dès qu'une pièce ou un permis est enregistré.
 * - Journal : audit du modèle (avant, après ; numéro de pièce signalé sans valeur).
 */
final class UpdateCustomer
{
    public const CONTACT_FIELDS = ['phone', 'email', 'address', 'city', 'country', 'referrer_customer_id'];

    public function __construct(
        private readonly BlindIndex $index,
        private readonly CustomerRecordAccess $records,
        private readonly DatabaseLock $lock,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Customer $customer, array $data, User $actor): Customer
    {
        if (! $this->records->allows($actor, $customer)) {
            throw CrmException::notAllowed('cette fiche client');
        }

        $values = $this->validated($customer, $data, $actor);

        return $this->lock->run(CreateCounterCustomer::LOCK, function () use ($customer, $values, $actor): Customer {
            $this->assertNoDuplicate($customer, $values['id_document_number'], $values['license_number']);

            return DB::transaction(function () use ($customer, $values, $actor): Customer {
                $license = $values['license_number'];
                $licenseExpires = $values['license_expires_on'];
                unset($values['license_number'], $values['license_expires_on']);

                if ($values['id_document_number'] === null) {
                    unset($values['id_document_number']);
                }

                $customer->fill($values);

                if ($license !== null && $customer->type === CustomerType::Individual) {
                    Driver::query()->create([
                        'customer_id' => $customer->id,
                        'first_name' => $customer->first_name,
                        'last_name' => $customer->last_name,
                        'license_number' => $license,
                        'license_expires_on' => $licenseExpires,
                        'created_by' => $actor->id,
                    ]);
                }

                if ($customer->needs_completion && ($customer->id_document_number !== null || $customer->drivers()->exists())) {
                    $customer->needs_completion = false;
                }

                $customer->save();

                return $customer->refresh();
            });
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(Customer $customer, array $data, User $actor): array
    {
        $fullAccess = $actor->checkPermissionTo(Permission::CustomersAddressBook->value);
        $text = function (string $key) use ($data): ?string {
            $value = $data[$key] ?? null;
            $value = $value instanceof \BackedEnum ? $value->value : $value;

            return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
        };

        $keys = ['type', 'first_name', 'last_name', 'company_name', 'tax_id', 'trade_register', 'birth_date', 'nationality',
            'id_document_type', 'id_document_number', 'id_document_expires_at', 'license_number', 'license_expires_on', 'acquisition_source'];

        if ($fullAccess) {
            $keys = [...$keys, ...self::CONTACT_FIELDS];
        } else {
            foreach (self::CONTACT_FIELDS as $field) {
                if (array_key_exists($field, $data) && $text($field) !== self::current($customer, $field)) {
                    throw CrmException::notAllowed('les coordonnées du client (réservées au super admin)');
                }
            }
        }

        $values = [];
        foreach ($keys as $key) {
            $values[$key] = array_key_exists($key, $data) ? $text($key) : self::current($customer, $key);
        }
        // Numéros chiffrés : jamais relus ; vide = inchangé.
        $values['id_document_number'] = $text('id_document_number');
        $values['license_number'] = $text('license_number');

        $individual = $values['type'] === CustomerType::Individual->value;
        $hasDocument = $values['id_document_number'] !== null || $customer->id_document_number !== null;

        $validated = Validator::make($values, [
            'type' => ['required', Rule::enum(CustomerType::class)],
            'first_name' => [$individual ? 'required' : 'nullable', 'string', 'max:100'],
            'last_name' => [$individual ? 'required' : 'nullable', 'string', 'max:100'],
            'company_name' => [$individual ? 'nullable' : 'required', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:32'],
            'trade_register' => ['nullable', 'string', 'max:64'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'nationality' => ['nullable', 'string', 'size:2', 'alpha'],
            'id_document_type' => [$hasDocument ? 'required' : 'nullable', Rule::in(['cin', 'passport', 'residence_permit'])],
            'id_document_number' => ['nullable', 'string', 'max:64'],
            'id_document_expires_at' => ['nullable', 'date'],
            'license_number' => ['nullable', 'string', 'max:64'],
            'license_expires_on' => ['nullable', 'date'],
            'acquisition_source' => ['nullable', 'string', 'max:32'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[+0-9 ().\-]{8,32}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'size:2', 'alpha'],
            'referrer_customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id'), Rule::notIn([$customer->id])],
        ], attributes: [
            'first_name' => 'prénom', 'last_name' => 'nom', 'company_name' => 'raison sociale', 'tax_id' => 'matricule fiscal',
            'trade_register' => 'RNE', 'birth_date' => 'date de naissance', 'nationality' => 'nationalité',
            'id_document_type' => 'type de pièce', 'id_document_number' => 'numéro de pièce', 'id_document_expires_at' => 'validité de la pièce',
            'license_number' => 'numéro de permis', 'license_expires_on' => 'validité du permis', 'acquisition_source' => 'source d\'acquisition',
            'phone' => 'téléphone', 'email' => 'e-mail', 'address' => 'adresse', 'city' => 'ville', 'country' => 'pays', 'referrer_customer_id' => 'parrain',
        ])->validate();

        foreach (['nationality', 'country'] as $key) {
            if (isset($validated[$key])) {
                $validated[$key] = mb_strtoupper((string) $validated[$key]);
            }
        }

        return $validated;
    }

    private static function current(Customer $customer, string $key): ?string
    {
        $value = $customer->getAttribute($key);
        $value = $value instanceof \BackedEnum ? $value->value : $value;
        $value = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    private function assertNoDuplicate(Customer $customer, ?string $idDocument, ?string $license): void
    {
        if ($idDocument !== null) {
            $hash = $this->index->hash($idDocument, Customer::ID_DOCUMENT_INDEX);
            $taken = Customer::query()->where('id_document_hash', $hash)->whereKeyNot($customer->id)->exists()
                || Driver::query()->where('id_document_hash', $hash)->where('customer_id', '!=', $customer->id)->exists();

            if ($taken) {
                throw ValidationException::withMessages(['id_document_number' => 'Cette pièce d\'identité figure déjà sur une autre fiche : aucun doublon (K-05). Recherchez le client par sa pièce.']);
            }
        }

        if ($license !== null) {
            $driver = Driver::query()->where('license_hash', $this->index->hash($license, Driver::LICENSE_INDEX))->first();

            if ($driver !== null) {
                throw ValidationException::withMessages(['license_number' => $driver->customer_id === $customer->id
                    ? 'Ce permis est déjà enregistré pour ce client.'
                    : 'Ce permis figure déjà sur une autre fiche : aucun doublon (K-05). Recherchez le client par son permis.']);
            }
        }
    }
}
