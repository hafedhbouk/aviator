<?php

declare(strict_types=1);

namespace App\Domain\Migration;

use App\Domain\Fleet\PlateNumber;
use App\Enums\CustomerType;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Privacy\BlindIndex;
use App\Support\Text\SearchNormalizer;

/**
 * Correspondances des fichiers de reprise (D95) : agences par code (`DJE`, `SFX`, `SOU`,
 * `TUN`), catégories par code, fournisseurs par nom (sans accents ni casse), véhicules
 * par immatriculation (forme canonique). Lues une fois par fichier, sans portée d'agence :
 * la reprise est faite par le super admin, sur tout le parc.
 */
final class Lookups
{
    /** @var array<string, int>|null */
    private ?array $agencies = null;

    /** @var array<string, int>|null */
    private ?array $categories = null;

    /** @var array<string, list<int>>|null */
    private ?array $suppliers = null;

    /** @var array<string, int>|null matricule fiscal normalisé => client entreprise */
    private ?array $companies = null;

    public function agency(?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        $this->agencies ??= Agency::query()->where('is_active', true)->pluck('id', 'code')
            ->mapWithKeys(fn (int $id, string $code): array => [mb_strtoupper($code) => $id])->all();

        return $this->agencies[mb_strtoupper(trim($code))] ?? null;
    }

    public function category(?string $code): ?int
    {
        if ($code === null) {
            return null;
        }

        $this->categories ??= VehicleCategory::query()->where('is_active', true)->pluck('id', 'code')
            ->mapWithKeys(fn (int $id, string $code): array => [mb_strtoupper($code) => $id])->all();

        return $this->categories[mb_strtoupper(trim($code))] ?? null;
    }

    /**
     * Fournisseur actif de ce nom ; null s'il n'existe pas ou si plusieurs portent le
     * même nom (ambigu : à corriger dans les fournisseurs avant la reprise).
     */
    public function supplier(?string $name): ?int
    {
        if ($name === null) {
            return null;
        }

        if ($this->suppliers === null) {
            $this->suppliers = [];

            foreach (Supplier::query()->where('is_active', true)->get(['id', 'name']) as $supplier) {
                $this->suppliers[Cells::key($supplier->name)][] = $supplier->id;
            }
        }

        $ids = $this->suppliers[Cells::key($name)] ?? [];

        return count($ids) === 1 ? $ids[0] : null;
    }

    public function vehicleByPlate(?string $plate): ?Vehicle
    {
        if ($plate === null) {
            return null;
        }

        return Vehicle::query()->withoutGlobalScopes()->where('plate_number', PlateNumber::canonical($plate))->first();
    }

    /**
     * Client particulier par son numéro de pièce (empreinte HMAC, D8 : la valeur n'est
     * jamais recherchée en clair ni recopiée).
     */
    public function customerByDocument(?string $document): ?Customer
    {
        if ($document === null) {
            return null;
        }

        return Customer::query()->withoutGlobalScopes()
            ->where('id_document_hash', app(BlindIndex::class)->hash($document, Customer::ID_DOCUMENT_INDEX))->orderBy('id')->first();
    }

    /**
     * Client entreprise par son matricule fiscal, comparé sans espaces, barres ni casse.
     */
    public function companyByTaxId(?string $taxId): ?Customer
    {
        if ($taxId === null) {
            return null;
        }

        if ($this->companies === null) {
            $this->companies = [];

            foreach (Customer::query()->withoutGlobalScopes()->where('type', CustomerType::Company->value)->whereNotNull('tax_id')->get(['id', 'tax_id']) as $company) {
                $this->companies[SearchNormalizer::identifier((string) $company->tax_id)] = $company->id;
            }
        }

        $id = $this->companies[SearchNormalizer::identifier($taxId)] ?? null;

        return $id === null ? null : Customer::query()->withoutGlobalScopes()->find($id);
    }

    /**
     * Client d'une ligne : `client_numero_piece` (particulier) ou `client_matricule_fiscal`
     * (entreprise) ; anomalie si absent ou inconnu, sans recopier la valeur.
     */
    public function customer(Cells $cells): ?Customer
    {
        $document = $cells->text('client_numero_piece', false, 64);
        $taxId = $cells->text('client_matricule_fiscal', false, 32);

        if ($document === null && $taxId === null) {
            $cells->fail('client absent : « client_numero_piece » (particulier) ou « client_matricule_fiscal » (entreprise)');

            return null;
        }

        $customer = $taxId !== null ? $this->companyByTaxId($taxId) : $this->customerByDocument($document);

        if ($customer === null) {
            $cells->fail($taxId !== null
                ? '« client_matricule_fiscal » : client entreprise inconnu (importez-le d\'abord)'
                : '« client_numero_piece » : client inconnu (importez-le d\'abord)');
        }

        return $customer;
    }
}
