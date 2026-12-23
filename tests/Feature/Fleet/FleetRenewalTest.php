<?php

use App\Domain\Fleet\Actions\RetireVehicle;
use App\Domain\Fleet\Exceptions\FleetException;
use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Domain\Fleet\Renewal\Actions\RecordResaleEstimate;
use App\Domain\Fleet\Renewal\FleetRenewal;
use App\Domain\Fleet\Renewal\RenewalDecision;
use App\Domain\Fleet\Renewal\ThresholdState;
use App\Enums\FinancingMode;
use App\Enums\LeaseEndRecommendation;
use App\Enums\RenewalRecommendation;
use App\Enums\ReservationStatus;
use App\Filament\Pages\FleetRenewalPage;
use App\Filament\Resources\Vehicles\Pages\VehicleRenewal;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Agency;
use App\Models\Customer;
use App\Models\KpiMonthlyVehicle;
use App\Models\Reservation;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleResaleEstimate;
use App\Settings\StatisticsSettings;
use App\Support\Authorization\Role;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Avenant « Évolutions du parc », lot E8 (Quand céder) : liste « Renouvellement du parc »,
 * fiche de décision, garder ou céder, fin de leasing, droits. Jeu de la vidéo du scénario 6
 * au 15/12/2026 : agrégat mensuel posé ligne par ligne (son calcul est couvert par les tests
 * des statistiques et de E1), seuils par défaut de Q137 (5 ans, 100 000 km, 1 000 DT) et
 * de Q142 (5 %).
 */

/**
 * Lignes de l'agrégat d'un véhicule, mois par mois.
 *
 * @param  array<string, mixed>  $values  colonnes de chaque mois
 */
function renewalKpis(Vehicle $vehicle, string $from, string $to, array $values): void
{
    for ($month = CarbonImmutable::parse($from); $month->lessThanOrEqualTo(CarbonImmutable::parse($to)); $month = $month->addMonthNoOverflow()) {
        // La création du véhicule a déjà marqué son mois « à recalculer » (KpiDirtyMarker).
        KpiMonthlyVehicle::query()->updateOrCreate(['vehicle_id' => $vehicle->id, 'month' => $month->toDateString()], [
            'agency_id' => $vehicle->current_agency_id, 'vehicle_category_id' => $vehicle->vehicle_category_id,
            'is_dirty' => false, 'computed_at' => '2026-12-15 02:00:00', ...$values,
        ]);
    }
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-15 09:00');

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agent = withTwoFactor(userWithProfile(Role::AgencyUser, ['agency_id' => $this->djerba->id]));
    $this->citadine = VehicleCategory::factory()->create(['name' => 'Citadines']);
    $this->suv = VehicleCategory::factory()->create(['name' => 'SUV']);

    $vehicle = fn (array $attributes): Vehicle => Vehicle::factory()->create([
        'agency_id' => $this->djerba->id, 'vehicle_category_id' => $this->citadine->id, ...$attributes,
    ])->refresh();

    // Trois seuils sur trois : 5 ans 9 mois, 1 880 km avant le seuil, marge de 300 DT sur 12 mois.
    $this->logan = $vehicle(['brand' => 'Dacia', 'model' => 'Logan', 'plate_number' => '210 TU 7745', 'acquired_on' => '2021-03-15', 'mileage' => 98120]);
    renewalKpis($this->logan, '2025-01-01', '2025-12-01', [
        'revenue_excl_tax' => '1000.000', 'charge_repair' => '400.000', 'km_driven' => 1000, 'immobilised_days' => 2, 'rented_days' => 20, 'available_days' => 30,
    ]);
    renewalKpis($this->logan, '2026-01-01', '2026-12-01', [
        'revenue_excl_tax' => '1000.000', 'charge_repair' => '975.000', 'km_driven' => 1000, 'immobilised_days' => 3, 'rented_days' => 15, 'available_days' => 30,
    ]);

    // Marge négative seulement.
    $this->tucson = $vehicle(['brand' => 'Hyundai', 'model' => 'Tucson', 'plate_number' => '218 TU 9921', 'vehicle_category_id' => $this->suv->id,
        'acquired_on' => '2022-10-15', 'mileage' => 76480]);
    renewalKpis($this->tucson, '2026-03-01', '2026-12-01', ['revenue_excl_tax' => '500.000', 'charge_repair' => '615.000', 'km_driven' => 800]);

    // Leasing : fin le 24/01/2027 (dans 40 jours), valeur résiduelle 9 800 DT.
    $this->peugeot = $vehicle(['brand' => 'Peugeot', 'model' => '208', 'plate_number' => '214 TU 5873', 'financing_mode' => FinancingMode::Leasing,
        'agency_id' => $this->sousse->id, 'acquired_on' => '2024-01-24', 'mileage' => 49350]);
    $lessor = Supplier::query()->create(['type' => 'leasing_company', 'name' => 'Leasing fictif', 'is_active' => true]);
    app(SaveFinancing::class)->handle($this->peugeot, null, [
        'type' => 'leasing', 'supplier_id' => $lessor->id, 'reference' => 'LS-208', 'starts_on' => '2024-01-24', 'first_due_on' => '2024-02-24',
        'ends_on' => '2027-01-24', 'monthly_amount_excl_tax' => '1 000,000', 'monthly_amount_incl_tax' => '1 190,000', 'residual_value_amount' => '9 800,000',
    ], $this->admin);
    renewalKpis($this->peugeot, '2026-01-01', '2026-12-01', [
        'revenue_excl_tax' => '2000.000', 'charge_leasing' => '1000.000', 'charge_maintenance' => '500.000', 'km_driven' => 1500, 'rented_days' => 22, 'available_days' => 30,
    ]);
    // Une autre citadine à Sousse, louée moins souvent.
    $other = $vehicle(['plate_number' => '230 TU 0001', 'agency_id' => $this->sousse->id, 'acquired_on' => '2025-06-01', 'mileage' => 20000]);
    renewalKpis($other, '2026-01-01', '2026-12-01', ['revenue_excl_tax' => '1500.000', 'charge_maintenance' => '200.000', 'rented_days' => 14, 'available_days' => 30]);

    // Rien d'atteint ni de proche.
    $this->clio = $vehicle(['brand' => 'Renault', 'model' => 'Clio', 'plate_number' => '221 TU 1408', 'acquired_on' => '2023-11-15', 'mileage' => 61300]);
    renewalKpis($this->clio, '2026-01-01', '2026-12-01', ['revenue_excl_tax' => '900.000', 'charge_maintenance' => '491.667']);

    $this->retired = app(RetireVehicle::class)->handle(
        $vehicle(['plate_number' => '199 TU 0001', 'acquired_on' => '2015-01-01', 'mileage' => 300000]),
        ['retired_on' => '2026-06-30', 'retirement_reason' => 'sale', 'disposal_amount' => '4 000,000'],
        $this->admin,
    );
});

it('pose les seuils de Q137 et Q142 par défaut', function () {
    $settings = app(StatisticsSettings::class);

    expect($settings->renewal_age_months)->toBe(60)
        ->and($settings->renewal_mileage)->toBe(100000)
        ->and($settings->renewal_margin_12_months)->toBe('1000.000')
        ->and($settings->renewal_near_percent)->toBe(5);
});

it('classe le parc comme la vidéo : céder, à examiner, option à décider, garder ; sans véhicule sorti', function () {
    $reports = app(FleetRenewal::class)->fleet();

    expect(array_map(fn ($report) => $report->vehicle->plate_number, $reports))
        ->toBe(['210 TU 7745', '218 TU 9921', '214 TU 5873', '221 TU 1408', '230 TU 0001'])   // « Garder » : marge croissante
        ->and(array_map(fn ($report) => $report->recommendation, $reports))->toBe([
            RenewalRecommendation::Dispose, RenewalRecommendation::Review, RenewalRecommendation::OptionDecision,
            RenewalRecommendation::Keep, RenewalRecommendation::Keep,
        ])
        ->and(array_map(fn ($report) => $report->reason(), $reports))->toBe(['3 seuils sur 3', 'marge', '40 j', '', '']);

    [$logan, $tucson] = $reports;
    expect($logan->ageMonths)->toBe(69)
        ->and($logan->margin12Months->toDecimalString())->toBe('300.000')       // 12 × (1 000 − 975)
        ->and($logan->threshold('age')->state)->toBe(ThresholdState::Reached)
        ->and($logan->threshold('age')->sentence)->toBe('seuil de 5 ans dépassé')
        ->and($logan->threshold('mileage')->state)->toBe(ThresholdState::Near)  // 1 880 km ≤ 5 % de 100 000
        ->and($logan->threshold('mileage')->sentence)->toBe("seuil de 100\u{202F}000 km dans 1\u{202F}880 km")
        ->and($logan->threshold('margin')->state)->toBe(ThresholdState::Reached)
        ->and($tucson->margin12Months->toDecimalString())->toBe('-1150.000')    // 10 × (500 − 615)
        ->and($tucson->threshold('age')->sentence)->toBe('seuil de 5 ans dans 10 mois');
});

it('ne recommande jamais de céder un véhicule en leasing, et n\'évalue pas un seuil vide ou sans chiffre', function () {
    $settings = app(StatisticsSettings::class);
    $settings->renewal_margin_12_months = null;
    $settings->save();

    $leased = Vehicle::factory()->create([
        'agency_id' => $this->djerba->id, 'vehicle_category_id' => $this->citadine->id, 'financing_mode' => FinancingMode::Leasing,
        'acquired_on' => '2019-01-01', 'mileage' => 150000,
    ])->refresh();
    $report = app(FleetRenewal::class)->for($leased);

    expect($report->recommendation)->toBe(RenewalRecommendation::Review)   // 2 seuils atteints, mais pas à Aviator
        ->and($report->reason())->toBe('âge et kilométrage')
        ->and($report->threshold('margin')->state)->toBe(ThresholdState::Unknown)
        ->and($report->evaluated())->toBe(2)
        ->and(app(FleetRenewal::class)->for($this->clio)->threshold('margin')->sentence)->toBe('seuil de marge non réglé');
});

it('montre la tendance : marge qui baisse, coût au kilomètre et immobilisation par année', function () {
    $trend = app(RenewalDecision::class)->trend($this->logan);

    expect($trend['last_12']->toDecimalString())->toBe('300.000')
        ->and($trend['previous_12']->toDecimalString())->toBe('7200.000')
        ->and($trend['falling'])->toBeTrue()
        ->and(count($trend['months']))->toBe(24)
        ->and(array_map(fn ($year) => [$year['year'], $year['cost_per_km']?->toDecimalString(), $year['immobilised_days']], $trend['years']))->toBe([
            [2023, null, 0], [2024, null, 0], [2025, '0.400', 24], [2026, '0.975', 36],   // 4 800 ÷ 12 000 km ; 11 700 ÷ 12 000 km
        ])
        ->and(app(FleetRenewal::class)->for($this->logan)->sentence(true))
        ->toBe('Recommandation : céder. 3 seuils atteints ou proches sur 3, et la marge des 12 derniers mois est inférieure à celle des 12 mois précédents.');
});

it('compare garder un an et céder maintenant sur la moyenne des 12 derniers mois, avec les prix saisis', function () {
    $decision = app(RenewalDecision::class);

    $without = $decision->keepOrSell($this->logan);
    expect($without['estimate'])->toBeNull()
        ->and($without['verdict'])->toBeNull()
        ->and($without['revenue']->toDecimalString())->toBe('12000.000')
        ->and($without['charges']->toDecimalString())->toBe('11700.000');

    $customer = Customer::factory()->create(['origin_agency_id' => $this->djerba->id]);
    foreach (['2027-01-10' => 'RES-2027-00001', '2027-02-01' => 'RES-2027-00002', '2026-12-01' => 'RES-2026-00090'] as $start => $number) {
        Reservation::query()->create([
            'number' => $number, 'agency_id' => $this->djerba->id, 'return_agency_id' => $this->djerba->id, 'customer_id' => $customer->id,
            'vehicle_category_id' => $this->citadine->id, 'vehicle_id' => $this->logan->id,
            'starts_at' => $start.' 09:00', 'ends_at' => CarbonImmutable::parse($start)->addDays(3)->toDateString().' 09:00',
            'status' => ReservationStatus::Confirmed, 'channel' => 'counter', 'quote' => [], 'estimated_total_amount' => '300.000', 'discount_amount' => '0.000',
        ]);
    }
    app(RecordResaleEstimate::class)->handle($this->logan, ['now_amount' => '18 500,000', 'in_twelve_months_amount' => '16 000,000'], $this->superAdmin);

    $with = $decision->keepOrSell($this->logan);
    expect($with['keep_total']->toDecimalString())->toBe('16300.000')    // 12 000 − 11 700 + 16 000
        ->and($with['sell_total']->toDecimalString())->toBe('18500.000')
        ->and($with['verdict'])->toBe('sell')
        ->and($with['gap']->toDecimalString())->toBe('2200.000')
        ->and($with['months_used'])->toBe(12)
        ->and($with['reservations'])->toBe(2)
        ->and($decision->keepOrSell($this->peugeot))->toBeNull();      // leasing : voir la fin de leasing

    // Tucson : 12 mois dans l'agrégat, dont 2 sans activité (comptés à zéro).
    $tucson = $decision->keepOrSell($this->tucson);
    expect($tucson['months_used'])->toBe(12)
        ->and($tucson['revenue']->toDecimalString())->toBe('5000.000')
        ->and($tucson['charges']->toDecimalString())->toBe('6150.000');

    // Véhicule acheté en septembre : 4 mois de chiffres ramenés à 12.
    $young = Vehicle::factory()->create([
        'agency_id' => $this->djerba->id, 'vehicle_category_id' => $this->citadine->id, 'acquired_on' => '2026-09-01', 'mileage' => 6000,
    ])->refresh();
    renewalKpis($young, '2026-09-01', '2026-12-01', ['revenue_excl_tax' => '1100.000', 'charge_maintenance' => '100.000']);
    $projection = $decision->keepOrSell($young);
    expect($projection['months_used'])->toBe(4)
        ->and($projection['revenue']->toDecimalString())->toBe('13200.000')
        ->and($projection['charges']->toDecimalString())->toBe('1200.000');
});

it('chiffre la fin du leasing : option remboursée par la marge sans loyer, citadines restantes à l\'agence', function () {
    $lease = app(RenewalDecision::class)->leaseEnd($this->peugeot);

    expect($lease['option_on']->toDateString())->toBe('2027-01-24')
        ->and($lease['days'])->toBe(40)
        ->and($lease['residual']->toDecimalString())->toBe('9800.000')
        ->and($lease['margin_without_rent']->toDecimalString())->toBe('18000.000')  // 24 000 − 18 000 + 12 000 de loyers
        ->and($lease['payback_months'])->toBe(7)                                     // 9 800 ÷ 1 500
        ->and($lease['same_category'])->toBe(2)
        ->and($lease['same_category_after'])->toBe(1)
        ->and($lease['occupancy'])->toBe('60.0')                                     // (22 + 14) × 12 ÷ (30 × 24)
        ->and($lease['recommendation'])->toBe(LeaseEndRecommendation::Exercise)
        ->and(app(RenewalDecision::class)->leaseEnd($this->logan))->toBeNull();
});

it('réserve la liste et la fiche aux profils qui voient la rentabilité', function () {
    $this->actingAs($this->agent);
    $this->get(FleetRenewalPage::getUrl())->assertForbidden();
    $this->get(VehicleResource::getUrl('renewal', ['record' => $this->logan]))->assertForbidden();

    $this->actingAs($this->admin);
    $this->get(FleetRenewalPage::getUrl())->assertOk()
        ->assertSeeInOrder(['210 TU 7745', 'Céder', '3 seuils sur 3', '218 TU 9921', 'À examiner', '214 TU 5873', 'Option à décider', '40 j'])
        ->assertDontSee('199 TU 0001');
    $this->get(VehicleResource::getUrl('renewal', ['record' => $this->logan]))->assertOk()
        ->assertSee('seuil de 5 ans dépassé')
        ->assertSee('Garder un an de plus, ou céder maintenant ?')
        ->assertSee('Prix de revente à saisir par le super admin pour comparer.')
        ->assertSee('Fiscalité de la cession hors de ces calculs');
    $this->get(VehicleResource::getUrl('renewal', ['record' => $this->peugeot]))->assertOk()
        ->assertSee('Fin du leasing')
        ->assertSee("9\u{202F}800,000 DT")
        ->assertSee('en 7 mois environ')
        ->assertSeeText('hors fiscalité de la levée d\'option');
});

it('laisse le super admin seul saisir les prix de revente, gardés et journalisés', function () {
    $this->actingAs($this->admin);
    Livewire::test(VehicleRenewal::class, ['record' => $this->logan->id])->assertActionHidden(TestAction::make('resaleEstimate'));
    expect(fn () => app(RecordResaleEstimate::class)->handle($this->logan, ['now_amount' => '1', 'in_twelve_months_amount' => '1'], $this->admin))
        ->toThrow(FleetException::class);

    $this->actingAs($this->superAdmin);
    Livewire::test(VehicleRenewal::class, ['record' => $this->peugeot->id])->assertActionHidden(TestAction::make('resaleEstimate')); // leasing
    Livewire::test(VehicleRenewal::class, ['record' => $this->logan->id])
        ->callAction(TestAction::make('resaleEstimate'), ['now_amount' => '18 500,000', 'in_twelve_months_amount' => '16 000,000', 'note' => 'Cote du marché'])
        ->assertHasNoFormErrors()
        ->assertSee("Céder maintenant rapporte 2\u{202F}200,000 DT de plus que garder la voiture un an.");

    $estimate = VehicleResaleEstimate::query()->sole();
    expect($estimate->now_amount)->toEqual(Money::of('18500.000'))
        ->and($estimate->created_by)->toBe($this->superAdmin->id)
        ->and(Activity::query()->where('event', 'resale_estimate_recorded')->sole()->subject_id)->toBe($this->logan->id);

    expect(fn () => app(RecordResaleEstimate::class)->handle($this->logan, ['now_amount' => '-5', 'in_twelve_months_amount' => '1'], $this->superAdmin))
        ->toThrow(ValidationException::class);
});
