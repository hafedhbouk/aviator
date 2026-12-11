<?php

declare(strict_types=1);

namespace App\Domain\Migration\Types;

use App\Domain\Availability\BlockRegistry;
use App\Domain\Availability\Period;
use App\Domain\Availability\VehicleLock;
use App\Domain\Billing\Cash\CashRegister;
use App\Domain\Fleet\DepartureGuard;
use App\Domain\Fleet\VehicleStatusService;
use App\Domain\Migration\Cells;
use App\Domain\Migration\Lookups;
use App\Domain\Migration\MigrationException;
use App\Domain\Migration\MigrationHandler;
use App\Domain\Migration\ParsedRow;
use App\Domain\Pricing\BillableDurationCalculator;
use App\Domain\Pricing\Exceptions\QuoteUnavailable;
use App\Domain\Pricing\QuoteCalculator;
use App\Domain\Rental\Actions\OpenContract;
use App\Domain\Rental\DriverEligibility;
use App\Domain\Setup\CategoryRules;
use App\Enums\ContractStatus;
use App\Enums\CustomerType;
use App\Enums\InspectionType;
use App\Enums\MigrationType;
use App\Enums\VehicleStatus;
use App\Models\Contract;
use App\Models\ContractOption;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\MigrationRun;
use App\Models\Option;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\MigrationSettings;
use App\Settings\PricingSettings;
use App\Support\Money\Money;
use App\Support\Privacy\BlindIndex;
use App\Support\Sequences\SequenceAllocator;
use App\Support\Text\SearchNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Reprise des contrats en cours à la bascule (phase 10, lot L3, D97, D98), modèle
 * docs/reprise/modeles_fichiers.md §3 : véhicule parti et pas encore revenu.
 *
 * - Contrat au numéro `CTR-` de l'application, numéro d'origine conservé et affiché ;
 *   location convenue à l'origine (tarif journalier, montant, remise), options au tarif
 *   du paramétrage ; conditions de kilométrage, de carburant, de retard et de franchise
 *   figées comme à l'ouverture d'un contrat (OpenContract). **Aucune facture** : elle est
 *   émise au retour par le flux normal.
 * - « Départ repris » : état des lieux de départ validé, sans photos ni signature, avec la
 *   mention « Repris de l'ancien système le … » ; véhicule « Loué » par VehicleStatusService ;
 *   occupation du véhicule sur la période (RG-01 : un chevauchement rejette la ligne).
 *   Documents manquants à la date du départ : signalés, non bloquants (scénario 10).
 * - Somme déjà reçue (D98, Q109) : « encaissement repris » (réglage
 *   `migration.legacy_payments_mode`), à sa date et avec son reçu d'origine, jamais dans
 *   une caisse, imputable sur la facture de retour.
 * - Le kilométrage du départ reste sur l'état des lieux, sans relevé daté du passé : le
 *   relevé initial du véhicule, fait à la reprise du parc, est plus récent.
 */
final class ActiveContractMigration implements MigrationHandler
{
    use RefusesRow;

    /** Mode d'origine de la somme déjà reçue => code du mode de paiement. */
    private const PAYMENT_METHODS = [
        'especes' => 'cash', 'cheque' => 'cheque', 'carte' => 'card', 'virement' => 'transfer', 'traite' => 'bill_of_exchange',
    ];

    public const LEGACY_METHOD = 'legacy';

    private readonly Lookups $lookups;

    /** @var array<string, int>|null matricule fiscal normalisé => client entreprise */
    private ?array $companies = null;

    public function __construct(
        private readonly BlindIndex $index,
        private readonly QuoteCalculator $quotes,
        private readonly BillableDurationCalculator $duration,
        private readonly BlockRegistry $blocks,
        private readonly VehicleStatusService $statuses,
        private readonly DepartureGuard $departureGuard,
        private readonly DriverEligibility $eligibility,
        private readonly SequenceAllocator $sequences,
        private readonly PricingSettings $pricing,
        private readonly MigrationSettings $settings,
    ) {
        $this->lookups = new Lookups;
    }

    public function type(): MigrationType
    {
        return MigrationType::ActiveContracts;
    }

    public function columns(): array
    {
        return [
            'reference_origine' => ['reference_origine', 'reference', 'numero_contrat'],
            'agence_depart' => ['agence_depart', 'agence'],
            'agence_retour' => ['agence_retour'],
            'immatriculation' => ['immatriculation', 'matricule', 'immat'],
            'client_numero_piece' => ['client_numero_piece', 'numero_piece', 'cin'],
            'client_matricule_fiscal' => ['client_matricule_fiscal', 'matricule_fiscal'],
            'conducteur_numero_permis' => ['conducteur_numero_permis', 'numero_permis', 'permis'],
            'date_heure_depart' => ['date_heure_depart', 'depart'],
            'date_heure_retour_prevu' => ['date_heure_retour_prevu', 'retour_prevu'],
            'kilometrage_depart' => ['kilometrage_depart', 'km_depart'],
            'carburant_depart' => ['carburant_depart'],
            'tarif_journalier_ht' => ['tarif_journalier_ht', 'tarif_journalier'],
            'montant_location_ht' => ['montant_location_ht', 'montant_location'],
            'remise_ht' => ['remise_ht', 'remise'],
            'options' => ['options'],
            'kilometrage_illimite' => ['kilometrage_illimite'],
            'km_inclus_par_jour' => ['km_inclus_par_jour'],
            'caution_prevue' => ['caution_prevue'],
            'deja_encaisse' => ['deja_encaisse'],
            'deja_encaisse_mode' => ['deja_encaisse_mode'],
            'deja_encaisse_reference' => ['deja_encaisse_reference'],
            'deja_encaisse_date' => ['deja_encaisse_date'],
        ];
    }

    public function requiredColumns(): array
    {
        return ['reference_origine', 'agence_depart', 'immatriculation', 'conducteur_numero_permis', 'date_heure_depart',
            'date_heure_retour_prevu', 'kilometrage_depart', 'carburant_depart', 'tarif_journalier_ht', 'montant_location_ht'];
    }

    public function missingPrerequisites(): array
    {
        $missing = [];

        if (! Vehicle::query()->withoutGlobalScopes()->exists()) {
            $missing[] = 'aucun véhicule : reprenez d\'abord les véhicules';
        }

        if (! Customer::query()->withoutGlobalScopes()->exists()) {
            $missing[] = 'aucun client : importez d\'abord les clients';
        }

        return $missing;
    }

    public function parse(array $values): ParsedRow
    {
        $cells = new Cells($values);
        $now = CarbonImmutable::now();

        $agency = $cells->text('agence_depart', true, 16);
        $agencyId = $this->lookups->agency($agency);
        $returnAgency = $cells->text('agence_retour', false, 16);
        $returnAgencyId = $returnAgency === null ? $agencyId : $this->lookups->agency($returnAgency);
        $plate = $cells->text('immatriculation', true, 16);
        $vehicle = $this->lookups->vehicleByPlate($plate);
        $customer = $this->customer($cells);
        $driver = $this->driver($cells, $customer);
        $departedAt = $cells->dateTime('date_heure_depart', true);
        $endsAt = $cells->dateTime('date_heure_retour_prevu', true);
        $unlimited = $cells->choice('kilometrage_illimite', ['oui' => true, 'non' => false]) ?? true;
        $includedKm = $cells->integer('km_inclus_par_jour', ! $unlimited, 1, 10_000);
        $rental = $cells->amount('montant_location_ht', true);
        $discount = $cells->amount('remise_ht') ?? Money::zero();
        $paid = $cells->amount('deja_encaisse');

        $data = [
            'agency_id' => $agencyId,
            'return_agency_id' => $returnAgencyId,
            'vehicle_id' => $vehicle?->id,
            'customer_id' => $customer?->id,
            'driver_id' => $driver?->id,
            'departed_at' => $departedAt,
            'ends_at' => $endsAt,
            'mileage' => $cells->integer('kilometrage_depart', true, 0, 2_000_000),
            'fuel_eighths' => $cells->integer('carburant_depart', true, 0, 8),
            'daily_rate' => $cells->amount('tarif_journalier_ht', true),
            'rental' => $rental,
            'discount' => $discount,
            'unlimited' => $unlimited,
            'included_km' => $unlimited ? null : $includedKm,
            'deposit_expected' => $cells->amount('caution_prevue'),
            'options' => [],
            'options_amount' => Money::zero(),
            'days' => [],
            'payment' => null,
        ];

        if ($agency !== null && $agencyId === null) {
            $cells->fail('« agence_depart » : code d\'agence inconnu ou agence inactive');
        }

        if ($returnAgency !== null && $returnAgencyId === null) {
            $cells->fail('« agence_retour » : code d\'agence inconnu ou agence inactive');
        }

        if ($plate !== null && $vehicle === null) {
            $cells->fail('« immatriculation » : véhicule inconnu (reprenez-le d\'abord)');
        }

        if ($departedAt !== null && ! $departedAt->lessThan($now)) {
            $cells->fail('« date_heure_depart » : le départ doit précéder la reprise (contrat en cours)');
        }

        if ($departedAt !== null && $endsAt !== null) {
            if (! $endsAt->greaterThan($departedAt)) {
                $cells->fail('« date_heure_retour_prevu » : le retour prévu doit suivre le départ');
            } else {
                $data['days'] = $this->duration->days(new Period($departedAt, $endsAt));
                [$data['options'], $data['options_amount']] = $this->options($cells, count($data['days']));
            }
        }

        if ($rental !== null && $discount->isGreaterThan($rental->plus($data['options_amount']))) {
            $cells->fail('« remise_ht » : supérieure au montant de la location et des options');
        }

        if ($paid !== null && $paid->isPositive()) {
            $data['payment'] = [
                'amount' => $paid,
                'method' => $cells->choice('deja_encaisse_mode', self::PAYMENT_METHODS, true),
                'reference' => $cells->text('deja_encaisse_reference', true, 64),
                'received_at' => $cells->date('deja_encaisse_date', true),
            ];

            if ($data['payment']['received_at'] !== null && $data['payment']['received_at']->greaterThan($now)) {
                $cells->fail('« deja_encaisse_date » : date dans le futur');
            }
        }

        $label = $vehicle === null ? null : $vehicle->plate_number.($customer === null ? '' : ' · '.$customer->displayName());

        return new ParsedRow($cells->text('reference_origine', true, 64), $label, $cells->anomalies(), $data);
    }

    public function alreadyPresent(ParsedRow $row): ?string
    {
        $active = $row->data['vehicle_id'] !== null && Contract::query()->withoutGlobalScopes()
            ->where('vehicle_id', $row->data['vehicle_id'])->where('status', ContractStatus::Active->value)->exists();

        return $active ? 'Un contrat en cours est déjà enregistré pour ce véhicule : conservé' : null;
    }

    public function import(ParsedRow $row, MigrationRun $run, User $actor): Model
    {
        return $this->refusing(function () use ($row, $actor): Contract {
            $data = $row->data;
            $category = app(VehicleLock::class)->category(Vehicle::query()->withoutGlobalScopes()->findOrFail($data['vehicle_id'])->vehicle_category_id);
            $vehicle = app(VehicleLock::class)->vehicle($data['vehicle_id']);

            if (! in_array($vehicle->status, [VehicleStatus::Available, VehicleStatus::Reserved], true)) {
                throw MigrationException::rowRefused("véhicule au statut « {$vehicle->status->label()} » à la reprise : "
                    .'mettez à jour ses documents ou levez sa mise à l\'écart, puis reprenez la ligne');
            }

            $this->sequences->prepare(OpenContract::sequence());
            $contract = $this->contract($row, $vehicle, $category, $actor);
            $rules = CategoryRules::for($category);
            $this->blocks->occupy($vehicle->id, new Period($data['departed_at'], $data['ends_at']), $contract, $contract->agency_id, $rules->preparationBufferMinutes);
            $this->driverOf($contract, $data['driver_id'], $category);
            $this->departure($contract, $data, $actor);

            $missing = $this->departureGuard->missingOn($vehicle, $data['departed_at']);
            $this->statuses->transition($vehicle, VehicleStatus::Rented, cause: $contract, actor: $actor,
                reason: "Départ repris du contrat {$contract->number} ({$row->legacyReference})", departureAt: $data['departed_at'], checkDocuments: false);

            if ($data['payment'] !== null) {
                $this->payment($contract, $data['payment'], $row->legacyReference, $actor);
            }

            activity('audit')->causedBy($actor)->performedOn($contract)->event('contract_migrated')
                ->withProperties(['legacy_reference' => $row->legacyReference, 'missing_documents_at_departure' => array_map(fn ($type) => $type->value, $missing)])
                ->log('Contrat en cours repris de l\'ancien système');

            return $contract->refresh();
        });
    }

    /**
     * Contrat « En cours », conditions figées comme à l'ouverture (OpenContract).
     */
    private function contract(ParsedRow $row, Vehicle $vehicle, VehicleCategory $category, User $actor): Contract
    {
        $data = $row->data;
        $rules = CategoryRules::for($category);
        $unlimited = $data['unlimited'];
        /** @var Money $rental */
        $rental = $data['rental'];
        /** @var Money $optionsAmount */
        $optionsAmount = $data['options_amount'];
        /** @var Money $discount */
        $discount = $data['discount'];
        $total = $rental->plus($optionsAmount)->minus($discount);

        $quote = [
            'version' => 1,
            'legacy' => true,
            'vehicle_category_id' => $category->id,
            'agency_id' => $data['agency_id'],
            'starts_at' => $data['departed_at']->toIso8601String(),
            'ends_at' => $data['ends_at']->toIso8601String(),
            'billable_days' => count($data['days']),
            'days' => array_map(fn (CarbonImmutable $day): array => [
                'date' => $day->toDateString(), 'season' => null, 'daily_amount' => $data['daily_rate']->toDecimalString(),
            ], $data['days']),
            'rental_amount' => $rental->toDecimalString(),
            'options' => array_map(fn (array $option): array => [
                'option_id' => $option['option_id'], 'code' => $option['code'], 'label' => $option['label'], 'unit' => $option['unit'],
                'quantity' => $option['quantity'], 'unit_amount' => $option['unit_amount']->toDecimalString(),
                'amount' => $option['amount']->toDecimalString(), 'tax_code' => $option['tax_code'],
            ], $data['options']),
            'options_amount' => $optionsAmount->toDecimalString(),
            'discount_amount' => $discount->toDecimalString(),
            'discount_requires_approval' => false,
            'total_excluding_tax' => $total->toDecimalString(),
            'taxes' => null,
        ];

        $contract = new Contract;
        $contract->forceFill([
            'legacy_reference' => $row->legacyReference,
            'number' => $this->sequences->next(OpenContract::sequence()),
            'agency_id' => $data['agency_id'],
            'return_agency_id' => $data['return_agency_id'],
            'reservation_id' => null,
            'vehicle_id' => $vehicle->id,
            'vehicle_category_id' => $category->id,
            'customer_id' => $data['customer_id'],
            'starts_at' => $data['departed_at'],
            'ends_at' => $data['ends_at'],
            'departed_at' => $data['departed_at'],
            'status' => ContractStatus::Active,
            'mileage_policy' => $unlimited ? Contract::MILEAGE_UNLIMITED : Contract::MILEAGE_DAILY_ALLOWANCE,
            'included_km_per_day' => $unlimited ? null : $data['included_km'],
            'extra_km_amount' => $unlimited ? null : $rules->extraKmAmount,
            'fuel_policy' => Contract::FUEL_SAME_LEVEL,
            'fuel_eighths_required' => $data['fuel_eighths'],
            'fuel_tank_liters' => $vehicle->fuel_tank_liters,
            'fuel_liter_amount' => $this->pricing->fuel_liter_amount === null ? null : Money::of($this->pricing->fuel_liter_amount),
            'fuel_service_amount' => $this->pricing->fuel_service_amount === null ? null : Money::of($this->pricing->fuel_service_amount),
            'late_hour_amount' => $rules->lateHourAmount,
            'insurance_excess_amount' => $rules->insuranceExcessAmount,
            'daily_rate_amount' => $data['daily_rate'],
            'rental_amount' => $rental,
            'options_amount' => $optionsAmount,
            'discount_amount' => $discount,
            'total_amount' => $total,
            'quote' => $quote,
            'deposit_expected_amount' => $data['deposit_expected'],
            'created_by' => $actor->id,
        ])->save();

        foreach ($data['options'] as $option) {
            ContractOption::query()->create([
                'contract_id' => $contract->id, 'option_id' => $option['option_id'], 'quantity' => $option['quantity'],
                'unit_amount' => $option['unit_amount'], 'total_amount' => $option['amount'],
            ]);
        }

        return $contract;
    }

    /**
     * Conducteur principal, contrôlé aux dates du contrat ; un refus (permis expiré…) est
     * gardé dans le résultat, sans bloquer : le véhicule est déjà parti avec lui.
     */
    private function driverOf(Contract $contract, int $driverId, VehicleCategory $category): void
    {
        $driver = Driver::query()->findOrFail($driverId);
        $checks = $this->eligibility->check($driver, $category, $contract->starts_at, $contract->ends_at);

        $contract->drivers()->attach($driver->id, [
            'is_primary' => true,
            'checks' => json_encode($checks + ['checked_at' => CarbonImmutable::now()->toIso8601String(), 'legacy' => true], JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function departure(Contract $contract, array $data, User $actor): void
    {
        $timezone = (string) config('app.timezone');

        $inspection = new Inspection;
        $inspection->forceFill([
            'contract_id' => $contract->id,
            'type' => InspectionType::Departure->value,
            'mileage' => $data['mileage'],
            'fuel_eighths' => $data['fuel_eighths'],
            'notes' => 'Repris de l\'ancien système le '.CarbonImmutable::now()->timezone($timezone)->format('d/m/Y')
                .' (départ du '.$data['departed_at']->timezone($timezone)->format('d/m/Y H:i').', contrat d\'origine '
                .$contract->legacy_reference.') : état des lieux sans photos ni signature.',
            'validated_at' => CarbonImmutable::now(),
            'validated_by' => $actor->id,
            'created_by' => $actor->id,
        ])->save();
    }

    /**
     * @param  array{amount: Money, method: string|null, reference: string|null, received_at: CarbonImmutable|null}  $payment
     */
    private function payment(Contract $contract, array $payment, ?string $legacyReference, User $actor): void
    {
        $original = PaymentMethod::query()->where('code', $payment['method'])->firstOrFail();
        $method = $this->settings->legacy_payments_mode === 'original_method' ? $original : PaymentMethod::query()->firstOrCreate(
            ['code' => self::LEGACY_METHOD],
            ['name' => 'Reprise de l\'ancien système', 'requires_reference' => false, 'is_active' => false],
        );

        $record = new Payment;
        $record->forceFill([
            'legacy_reference' => $payment['reference'],
            'agency_id' => $contract->agency_id,
            'customer_id' => $contract->customer_id,
            'payment_method_id' => $method->id,
            'reference' => mb_substr($payment['reference'].' · '.$original->name.' · '.$legacyReference, 0, 64),
            'amount' => $payment['amount'],
            'received_at' => $payment['received_at'] ?? CarbonImmutable::now(),
            // Jamais dans une caisse (D98) : la somme a été reçue dans l'ancien système.
            'cash_session_id' => null,
            'status' => Payment::RECORDED,
            'created_by' => $actor->id,
        ])->save();

        activity('audit')->causedBy($actor)->performedOn($record)->event('payment_migrated')
            ->withProperties(['contract_id' => $contract->id, 'original_method' => $original->code, 'cash' => $original->code === CashRegister::CASH_METHOD])
            ->log('Encaissement repris de l\'ancien système');
    }

    private function customer(Cells $cells): ?Customer
    {
        $document = $cells->text('client_numero_piece', false, 64);
        $taxId = $cells->text('client_matricule_fiscal', false, 32);

        if ($document === null && $taxId === null) {
            $cells->fail('client absent : « client_numero_piece » (particulier) ou « client_matricule_fiscal » (entreprise)');

            return null;
        }

        if ($taxId !== null) {
            if ($this->companies === null) {
                $this->companies = [];

                foreach (Customer::query()->withoutGlobalScopes()->where('type', CustomerType::Company->value)->whereNotNull('tax_id')->get(['id', 'tax_id']) as $company) {
                    $this->companies[SearchNormalizer::identifier((string) $company->tax_id)] = $company->id;
                }
            }

            $id = $this->companies[SearchNormalizer::identifier($taxId)] ?? null;

            if ($id === null) {
                $cells->fail('« client_matricule_fiscal » : client entreprise inconnu (importez-le d\'abord)');

                return null;
            }

            return Customer::query()->withoutGlobalScopes()->find($id);
        }

        $customer = Customer::query()->withoutGlobalScopes()
            ->where('id_document_hash', $this->index->hash((string) $document, Customer::ID_DOCUMENT_INDEX))->orderBy('id')->first();

        if ($customer === null) {
            // La valeur n'est jamais recopiée dans le rapport (donnée personnelle).
            $cells->fail('« client_numero_piece » : client inconnu (importez-le d\'abord)');
        }

        return $customer;
    }

    private function driver(Cells $cells, ?Customer $customer): ?Driver
    {
        $license = $cells->text('conducteur_numero_permis', true, 64);

        if ($license === null || $customer === null) {
            return null;
        }

        $driver = Driver::query()->where('customer_id', $customer->id)
            ->where('license_hash', $this->index->hash($license, Driver::LICENSE_INDEX))->orderBy('id')->first();

        if ($driver === null) {
            $cells->fail('« conducteur_numero_permis » : conducteur inconnu pour ce client (saisissez-le sur la fiche du client)');
        }

        return $driver;
    }

    /**
     * Options « CODE:quantité » séparées par des virgules, au tarif du paramétrage.
     *
     * @return array{0: list<array{option_id: int, code: string, label: string, unit: string, quantity: int, unit_amount: Money, amount: Money, tax_code: string}>, 1: Money}
     */
    private function options(Cells $cells, int $days): array
    {
        $text = $cells->text('options', false, 500);

        if ($text === null) {
            return [[], Money::zero()];
        }

        $requested = [];

        foreach (array_filter(array_map('trim', explode(',', $text))) as $item) {
            [$code, $quantity] = array_pad(array_map('trim', explode(':', $item, 2)), 2, '1');
            $option = Option::query()->where('code', mb_strtoupper($code))->first();

            if ($option === null || ! ctype_digit($quantity)) {
                $cells->fail('« options » : option inconnue ou quantité non valide (codes du paramétrage, « CODE:1 »)');

                return [[], Money::zero()];
            }

            $requested[$option->id] = (int) $quantity;
        }

        try {
            return $this->quotes->optionLines($requested, $days);
        } catch (QuoteUnavailable $exception) {
            $cells->fail('« options » : '.$exception->getMessage());

            return [[], Money::zero()];
        }
    }
}
