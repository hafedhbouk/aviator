<?php

use App\Domain\Billing\Actions\ValidateInvoice;
use App\Domain\Fleet\VehicleStatusService;
use App\Domain\Statistics\ActivityReport;
use App\Domain\Statistics\MonthlyVehicleKpis;
use App\Domain\Statistics\StatisticsFilter;
use App\Enums\ContractStatus;
use App\Enums\InvoiceLineNature;
use App\Enums\InvoiceType;
use App\Enums\ReservationStatus;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Reservation;
use App\Models\TaxCode;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\StatisticsSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Database\Seeders\FiscalReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Phase 9, lot L5 : activité du parc et des agences (I-11 à I-17). Mars 2027, deux agences,
 * deux catégories ; agrégat posé à la main, contrats avec leur devis par jour et saison,
 * réservations de chaque issue, une facture impayée à Sousse.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-01 08:00');
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->city = VehicleCategory::factory()->create(['name' => 'Citadine']);
    $this->suv = VehicleCategory::factory()->create(['name' => 'SUV']);
    $this->customer = Customer::factory()->create(['origin_agency_id' => $this->sfax->id]);

    $vehicle = fn (Agency $agency, VehicleCategory $category, string $plate, array $extra = []) => Vehicle::factory()->create([
        'agency_id' => $agency->id, 'vehicle_category_id' => $category->id, 'plate_number' => $plate, 'acquired_on' => '2025-03-01', 'mileage' => 40000, ...$extra,
    ]);
    $this->a = $vehicle($this->sfax, $this->city, '500 TU 1');
    $this->b = $vehicle($this->sfax, $this->suv, '500 TU 2', ['acquired_on' => '2022-01-15', 'mileage' => 160000]);
    $this->c = $vehicle($this->sousse, $this->city, '500 TU 3', ['acquired_on' => '2026-09-01', 'mileage' => 12000]);

    DB::table(MonthlyVehicleKpis::TABLE)->delete();
    $kpi = fn (Vehicle $vehicle, array $values) => DB::table(MonthlyVehicleKpis::TABLE)->insert([
        'vehicle_id' => $vehicle->id, 'agency_id' => $vehicle->agency_id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
        'month' => '2027-03-01', 'is_dirty' => false, ...$values,
    ]);
    $kpi($this->a, ['revenue_excl_tax' => '1500.000', 'charge_leasing' => '900.000', 'rented_days' => 15, 'available_days' => 30, 'contracts_count' => 2]);
    $kpi($this->b, ['revenue_excl_tax' => '600.000', 'charge_leasing' => '1100.000', 'rented_days' => 4, 'available_days' => 20, 'immobilised_days' => 11, 'contracts_count' => 1]);
    $kpi($this->c, ['revenue_excl_tax' => '1200.000', 'charge_purchase' => '400.000', 'rented_days' => 12, 'available_days' => 31, 'contracts_count' => 2]);

    // Devis par jour : la saison de chaque jour vient de la grille.
    $contract = fn (Vehicle $vehicle, string $departed, array $days, ContractStatus $status = ContractStatus::Returned) => Contract::query()->create([
        'number' => 'CTR-'.$vehicle->id.'-'.str_replace([' ', ':', '-'], '', $departed), 'agency_id' => $vehicle->agency_id, 'return_agency_id' => $vehicle->agency_id,
        'vehicle_id' => $vehicle->id, 'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $this->customer->id,
        'starts_at' => $departed, 'ends_at' => $departed, 'departed_at' => $departed, 'returned_at' => $status === ContractStatus::Returned ? $departed : null,
        'status' => $status, 'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL, 'daily_rate_amount' => '100.000',
        'rental_amount' => '0.000', 'options_amount' => '0.000', 'total_amount' => '0.000', 'deposit_expected_amount' => '0.000',
        'quote' => ['days' => array_map(fn (array $day) => ['date' => null, 'season' => $day[0], 'daily_amount' => $day[1]], $days)],
    ]);
    $contract($this->a, '2027-03-02 09:00', [['Basse', '80.000'], ['Basse', '80.000'], ['Basse', '80.000']]);
    $contract($this->a, '2027-03-20 09:00', [['Basse', '90.000'], ['Haute', '120.000']]);
    $contract($this->b, '2027-03-05 09:00', [['Basse', '150.000'], ['Basse', '150.000'], ['Basse', '150.000'], ['Basse', '150.000']]);
    $contract($this->c, '2027-03-10 09:00', [[null, '70.000']]);
    $contract($this->c, '2027-02-25 09:00', [['Basse', '999.000']]); // parti en février : hors période

    $reservation = fn (ReservationStatus $status, string $created, string $starts) => tap(Reservation::query()->create([
        'number' => 'RES-'.uniqid(), 'agency_id' => $this->sfax->id, 'return_agency_id' => $this->sfax->id, 'customer_id' => $this->customer->id,
        'vehicle_category_id' => $this->city->id, 'starts_at' => $starts, 'ends_at' => CarbonImmutable::parse($starts)->addDays(2),
        'status' => $status, 'channel' => 'agency', 'quote' => [], 'estimated_total_amount' => '200.000', 'discount_amount' => '0.000',
    ]), fn (Reservation $created_) => $created_->forceFill(['created_at' => $created])->saveQuietly());
    $reservation(ReservationStatus::Converted, '2027-03-01 10:00', '2027-03-05 10:00');
    $reservation(ReservationStatus::Converted, '2027-03-02 10:00', '2027-03-04 10:00');
    $reservation(ReservationStatus::Cancelled, '2027-03-03 10:00', '2027-03-10 10:00');
    $reservation(ReservationStatus::Expired, '2027-03-04 10:00', '2027-03-06 10:00');
    $reservation(ReservationStatus::Confirmed, '2027-03-05 10:00', '2027-04-05 10:00');
    $reservation(ReservationStatus::Draft, '2027-03-06 10:00', '2027-03-07 10:00');
    $reservation(ReservationStatus::Converted, '2027-02-20 10:00', '2027-03-01 10:00'); // créée en février

    CarbonImmutable::setTestNow('2027-04-02 10:00');
    $this->march = new StatisticsFilter(CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-03-01'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('calcule l\'utilisation, le revenu par jour disponible, le prix moyen et la durée moyenne (I-11 à I-13)', function () {
    $summary = app(ActivityReport::class)->summary($this->march);

    expect($summary['rented_days'])->toBe(31)
        ->and($summary['available_days'])->toBe(81)
        ->and($summary['utilisation'])->toBe('38.3')                                 // 31 ÷ 81
        ->and($summary['revenue_per_available_day']?->toDecimalString())->toBe('40.741') // 3 300 ÷ 81
        ->and($summary['average_daily_price']?->toDecimalString())->toBe('112.000')   // 1 120 ÷ 10 jours
        ->and($summary['average_duration'])->toBe('2.5')                              // 10 jours ÷ 4 contrats
        ->and($summary['immobilised_days'])->toBe(11)
        ->and($summary['contracts'])->toBe(5);

    $categories = collect(app(ActivityReport::class)->byCategory($this->march))->keyBy(fn ($row) => $row['category']->name);
    expect($categories['Citadine']['average_daily_price']?->toDecimalString())->toBe('86.667')  // 520 ÷ 6
        ->and($categories['Citadine']['average_duration'])->toBe('2.0')
        ->and($categories['Citadine']['utilisation'])->toBe('44.3')                           // 27 ÷ 61
        ->and($categories['SUV']['average_daily_price']?->toDecimalString())->toBe('150.000')
        ->and($categories['SUV']['revenue_per_available_day']?->toDecimalString())->toBe('30.000');

    $seasons = collect(app(ActivityReport::class)->bySeason($this->march))->keyBy('season');
    expect($seasons->keys()->all())->toBe(['Basse', 'Haute', ActivityReport::NO_SEASON])
        ->and($seasons['Basse']['days'])->toBe(8)
        ->and($seasons['Basse']['average_daily_price']?->toDecimalString())->toBe('116.250')  // 930 ÷ 8
        ->and($seasons['Basse']['contracts'])->toBe(3)
        ->and($seasons['Basse']['average_duration'])->toBe('3.0')
        ->and($seasons['Haute']['average_daily_price']?->toDecimalString())->toBe('120.000')
        ->and($seasons['Haute']['contracts'])->toBe(0);
});

it('compare les agences : CA, marge, utilisation, contrats et impayés (I-14)', function () {
    $this->seed(FiscalReferenceSeeder::class);
    Company::query()->forceCreate(['id' => Company::SINGLETON_ID, 'legal_name' => 'Aviator SARL', 'invoice_legal_mentions' => 'Mentions de test']);
    $invoice = Invoice::query()->create(['agency_id' => $this->sousse->id, 'type' => InvoiceType::Invoice, 'customer_id' => $this->customer->id]);
    InvoiceLine::query()->create([
        'invoice_id' => $invoice->id, 'position' => 1, 'nature' => InvoiceLineNature::Rental, 'tax_code_id' => TaxCode::query()->where('code', 'RENTAL')->value('id'),
        'label' => 'Location', 'quantity' => '1.000', 'unit_amount_excl_tax' => '100.000', 'total_excl_tax_amount' => '100.000',
    ]);
    app(ValidateInvoice::class)->handle($invoice, $this->admin);

    $rows = collect(app(ActivityReport::class)->byAgency($this->march))->keyBy(fn ($row) => $row['agency']->code);

    expect($rows->keys()->all())->toBe(['SFX', 'SOU'])
        ->and($rows['SFX']['revenue']->toDecimalString())->toBe('2100.000')
        ->and($rows['SFX']['margin']->toDecimalString())->toBe('100.000')
        ->and($rows['SFX']['utilisation'])->toBe('38.0')    // 19 ÷ 50
        ->and($rows['SFX']['contracts'])->toBe(3)
        ->and($rows['SFX']['unpaid']->toDecimalString())->toBe('0.000')
        ->and($rows['SOU']['margin']->toDecimalString())->toBe('800.000')
        ->and($rows['SOU']['unpaid']->toDecimalString())->toBe('120.000'); // 100 HT + 19 TVA + 1 timbre

    // Utilisateur d'agence : sa seule agence.
    $this->actingAs(userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]));
    expect(collect(app(ActivityReport::class)->byAgency($this->march))->map(fn ($row) => $row['agency']->code)->all())->toBe(['SFX'])
        ->and(app(ActivityReport::class)->summary($this->march)['available_days'])->toBe(50);
});

it('compte les jours d\'immobilisation par motif (I-15)', function () {
    $status = app(VehicleStatusService::class);
    CarbonImmutable::setTestNow('2027-03-10 10:00');
    $status->transition($this->b, VehicleStatus::Maintenance, actor: $this->admin, reason: 'Vidange');
    CarbonImmutable::setTestNow('2027-03-12 08:00');
    $status->transition($this->b, VehicleStatus::Available, actor: $this->admin);
    CarbonImmutable::setTestNow('2027-03-28 10:00');
    $status->transition($this->a, VehicleStatus::Unavailable, actor: $this->admin, reason: 'Mise à l\'écart');
    CarbonImmutable::setTestNow('2027-04-02 10:00');

    $days = app(ActivityReport::class)->immobilisationsByReason($this->march);

    expect($days)->toBe(['maintenance' => 3, 'incident' => 0, 'administrative' => 0, 'other' => 4]); // 10-12 ; 28-31
});

it('présente l\'âge et le kilométrage du parc, sans véhicule à renouveler tant que les seuils sont vides (I-16, Q62)', function () {
    // Seuils vidés par le super admin (valeurs de Q137 posées par défaut depuis le lot E8).
    $empty = app(StatisticsSettings::class);
    $empty->renewal_age_months = null;
    $empty->renewal_mileage = null;
    $empty->save();

    $fleet = app(ActivityReport::class)->fleet($this->march, CarbonImmutable::parse('2027-04-02'));

    expect($fleet['vehicles'])->toBe(3)
        ->and($fleet['average_age_months'])->toBe('31.3')       // (25 + 62 + 7) ÷ 3
        ->and($fleet['average_mileage'])->toBe(70667)
        ->and($fleet['renewal'])->toBe([])
        ->and($fleet['thresholds_set'])->toBeFalse();

    $settings = app(StatisticsSettings::class);
    $settings->renewal_mileage = 150000;
    $settings->renewal_age_months = 60;
    $settings->save();

    $renewal = app(ActivityReport::class)->fleet($this->march, CarbonImmutable::parse('2027-04-02'))['renewal'];
    expect($renewal)->toHaveCount(1)
        ->and($renewal[0]['vehicle']->plate_number)->toBe('500 TU 2')
        ->and($renewal[0]['reasons'])->toBe(['âge', 'kilométrage']);
});

it('mesure la conversion, l\'annulation, l\'expiration et le délai des réservations (I-17)', function () {
    $stats = app(ActivityReport::class)->reservations($this->march);

    expect($stats['total'])->toBe(5)
        ->and([$stats['converted'], $stats['cancelled'], $stats['expired'], $stats['upcoming']])->toBe([2, 1, 1, 1])
        ->and($stats['conversion'])->toBe('40.0')
        ->and($stats['cancellation'])->toBe('20.0')
        ->and($stats['expiration'])->toBe('20.0')
        ->and($stats['average_lead_days'])->toBe('9.2'); // (4 + 2 + 7 + 2 + 31) ÷ 5
});
