<?php

declare(strict_types=1);

namespace App\Domain\CustomerPortal\Profile;

use App\Domain\CustomerPortal\CustomerPortal;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\Driver;
use App\Settings\ReservationSettings;
use App\Support\Privacy\BlindIndex;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Conducteurs supplémentaires de la fiche, gérés par le client (L-03, lot L4 de la phase 11).
 *
 * Contrôles du comptoir (D-03) avec les réglages généraux, au jour de Tunis : âge minimal
 * (`reservation.min_driver_age`), ancienneté du permis (`reservation.min_license_years`),
 * permis non expiré. Les seuils propres à une catégorie et les dates de la location sont
 * contrôlés de nouveau par l'agence quand elle ajoute le conducteur au contrat
 * (SaveContractDriver, DriverEligibility), comme la liste noire (Q48) : rien ici ne dit au
 * client qu'un permis est signalé.
 *
 * Un conducteur cité dans un contrat ne se modifie ni ne se retire en ligne : le contrat
 * garde le conducteur contrôlé ; l'agence fait la modification. Le titulaire de la fiche
 * (Q47) n'est pas un conducteur « supplémentaire » : ses pièces arrivent au lot L5.
 */
final class MyDrivers
{
    public const NAME_MAX = 100;

    public function __construct(
        private readonly CustomerPortal $portal,
        private readonly ReservationSettings $settings,
        private readonly BlindIndex $index,
    ) {}

    /**
     * @return list<DriverCard>
     */
    public function cards(Customer $customer): array
    {
        return $this->supplementary($customer)
            ->map(fn (Driver $driver): DriverCard => new DriverCard(
                publicId: $driver->ulid,
                name: trim($driver->first_name.' '.$driver->last_name),
                licenseExpiresOn: $driver->license_expires_on,
                editable: ! $this->onContract($driver),
            ))->values()->all();
    }

    /** Formulaire d'ajout, ou de modification d'un conducteur modifiable ; null sinon (404). */
    public function form(CustomerAccount $account, ?string $publicId = null): ?DriverForm
    {
        if (app(MyProfile::class)->customer($account) === null) {
            return null;
        }

        if ($publicId === null) {
            return new DriverForm(null, ['first_name' => '', 'last_name' => '', 'birth_date' => '', 'license_issued_on' => '', 'license_expires_on' => '', 'license_country' => 'TN']);
        }

        $driver = $this->editable($publicId);

        return $driver === null ? null : new DriverForm($driver->ulid, [
            'first_name' => $driver->first_name,
            'last_name' => $driver->last_name,
            'birth_date' => (string) $driver->birth_date?->toDateString(),
            'license_issued_on' => (string) $driver->license_issued_on?->toDateString(),
            'license_expires_on' => (string) $driver->license_expires_on?->toDateString(),
            'license_country' => (string) $driver->license_country,
        ]);
    }

    /**
     * Ajoute (`publicId` nul) ou modifie un conducteur supplémentaire.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(CustomerAccount $account, ?string $publicId, array $data): Driver
    {
        $customer = app(MyProfile::class)->customer($account) ?? throw ValidationException::withMessages(['first_name' => 'Votre fiche client n\'existe pas encore.']);
        $driver = $publicId === null ? null : ($this->editable($publicId) ?? throw ValidationException::withMessages(['first_name' => 'Ce conducteur ne se modifie plus en ligne : adressez-vous à l\'agence.']));
        $values = $this->validated($data, $driver === null);

        return DB::transaction(function () use ($customer, $driver, $values): Driver {
            Customer::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($customer->id);

            if ($values['license_number'] !== null) {
                $hash = $this->index->hash($values['license_number'], Driver::LICENSE_INDEX);
                $duplicate = Driver::query()->where('customer_id', $customer->id)->where('license_hash', $hash)
                    ->when($driver !== null, fn ($query) => $query->whereKeyNot($driver->id))->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages(['license_number' => 'Ce permis est déjà enregistré sur votre fiche.']);
                }
            }

            $attributes = array_filter($values, fn (mixed $value, string $key): bool => $key !== 'license_number' || $value !== null, ARRAY_FILTER_USE_BOTH);

            if ($driver === null) {
                return Driver::query()->create(['customer_id' => $customer->id, 'created_by' => null] + $attributes);
            }

            $driver->fill($attributes)->save();

            return $driver;
        });
    }

    public function remove(string $publicId): bool
    {
        $driver = $this->editable($publicId);

        if ($driver === null) {
            return false;
        }

        $driver->delete();

        return true;
    }

    /**
     * Conducteurs de la fiche, sans le titulaire.
     *
     * @return Collection<int, Driver>
     */
    private function supplementary(Customer $customer): Collection
    {
        return $this->portal->owned(Driver::class)->orderBy('id')->get()
            ->reject(fn (Driver $driver): bool => MyProfile::isHolder($driver, $customer))
            ->values();
    }

    private function editable(string $publicId): ?Driver
    {
        $customer = Customer::query()->withoutGlobalScopes()->find($this->portal->account()?->customer_id);
        $driver = $this->portal->owned(Driver::class)->where('ulid', strtolower($publicId))->first();

        if ($driver === null || $customer === null || MyProfile::isHolder($driver, $customer) || $this->onContract($driver)) {
            return null;
        }

        return $driver;
    }

    private function onContract(Driver $driver): bool
    {
        return Contract::query()->withoutGlobalScopes()
            ->whereHas('drivers', fn ($query) => $query->whereKey($driver->id))
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{first_name: string, last_name: string, license_number: string|null, birth_date: string, license_issued_on: string, license_expires_on: string|null, license_country: string|null}
     */
    private function validated(array $data, bool $creating): array
    {
        $text = fn (string $key): ?string => is_scalar($data[$key] ?? null) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;
        $values = [
            'first_name' => $text('first_name'),
            'last_name' => $text('last_name'),
            'license_number' => $text('license_number'),
            'birth_date' => $text('birth_date'),
            'license_issued_on' => $text('license_issued_on'),
            'license_expires_on' => $text('license_expires_on'),
            'license_country' => ($country = $text('license_country')) === null ? null : mb_strtoupper($country),
        ];
        $today = MyProfile::today();
        $minAge = $this->settings->min_driver_age;
        $minYears = $this->settings->min_license_years;

        Validator::make($values, [
            'first_name' => ['required', 'string', 'max:'.self::NAME_MAX],
            'last_name' => ['required', 'string', 'max:'.self::NAME_MAX],
            'license_number' => [$creating ? 'required' : 'nullable', 'string', 'min:4', 'max:64'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->subYears($minAge)->toDateString()],
            'license_issued_on' => ['required', 'date_format:Y-m-d', 'after:birth_date', 'before_or_equal:'.$today->subYears($minYears)->toDateString()],
            'license_expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString()],
            'license_country' => ['nullable', 'regex:/^[A-Z]{2}$/'],
        ], [
            'birth_date.before_or_equal' => "Le conducteur doit avoir au moins {$minAge} ans.",
            'license_issued_on.before_or_equal' => "Le permis doit avoir au moins {$minYears} an(s).",
            'license_issued_on.after' => 'La date d\'obtention du permis doit suivre la date de naissance.',
            'license_expires_on.after_or_equal' => 'Ce permis est expiré.',
            'license_country.regex' => 'Indiquez le pays du permis en deux lettres, par exemple TN.',
        ], [
            'first_name' => 'prénom', 'last_name' => 'nom', 'license_number' => 'numéro de permis',
            'birth_date' => 'date de naissance', 'license_issued_on' => 'date d\'obtention du permis',
            'license_expires_on' => 'fin de validité du permis', 'license_country' => 'pays du permis',
        ])->validate();

        /** @var array{first_name: string, last_name: string, license_number: string|null, birth_date: string, license_issued_on: string, license_expires_on: string|null, license_country: string|null} $values */
        return $values;
    }
}
