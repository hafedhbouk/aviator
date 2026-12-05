<?php

use App\Domain\Crm\Actions\ScheduleFollowUp;
use App\Domain\Crm\AddressBook;
use App\Domain\Crm\CustomerSegments;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\FollowUpBoard;
use App\Enums\ContractStatus;
use App\Enums\CustomerSegment;
use App\Enums\InvoiceType;
use App\Filament\Pages\CustomerFollowUpPage;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Agency;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerFollowUp;
use App\Models\Invoice;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Settings\CrmSettings;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Segments et rappels de suivi (phase 7, lot L9, K-16, K-17, D15, D64) : effectifs sur un
 * jeu connu, segments réservés au super admin, filtre « Segment » du carnet, rappels pour
 * un client ou un segment, cochés par leur responsable.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $this->tunis = Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->tunis->id]);

    $old = ['created_at' => '2025-12-01 10:00'];
    // Fidèle : 3 locations sur 12 mois (une 4e annulée ne compte pas) ; CA 1 500.
    $this->loyal = segCustomer('Amel Jaziri', $old);
    // Meilleur client : une entreprise, une location, CA 9 000.
    $this->company = segCustomer('Médina Services', $old + ['type' => 'company', 'company_name' => 'Médina Services', 'first_name' => null, 'last_name' => null]);
    // Inactif : dernière location il y a 8 mois.
    $this->sleeping = segCustomer('Sami Ferchichi', $old);
    // Inactif : importé il y a plus de 6 mois, sans location.
    $this->imported = segCustomer('Rania Ayari', $old);
    // Ni inactif (créé le mois dernier) ni fidèle.
    $this->newcomer = segCustomer('Youssef Mansouri', ['created_at' => '2027-02-15 10:00']);

    foreach (['2026-06-01', '2026-11-02', '2027-02-01'] as $day) {
        segContract($this->loyal, $day);
    }
    segContract($this->loyal, '2027-03-01', ContractStatus::Cancelled);
    segContract($this->company, '2027-01-10');
    segContract($this->sleeping, '2026-07-05');

    segInvoice($this->loyal, '1500.000');
    $invoice = segInvoice($this->company, '9500.000');
    segInvoice($this->company, '500.000', InvoiceType::CreditNote, $invoice);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  array<string, mixed>  $attributes
 */
function segCustomer(string $name, array $attributes = []): Customer
{
    [$first, $last] = explode(' ', $name, 2);
    $customer = Customer::factory()->create(['first_name' => $first, 'last_name' => $last, 'origin_agency_id' => test()->tunis->id] + $attributes);

    if (isset($attributes['created_at'])) {
        DB::table('customers')->where('id', $customer->id)->update(['created_at' => $attributes['created_at']]);
    }

    return $customer->refresh();
}

function segContract(Customer $customer, string $day, ContractStatus $status = ContractStatus::Closed): Contract
{
    static $number = 0;
    $number++;
    $vehicle = Vehicle::factory()->create(['agency_id' => test()->tunis->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);

    return Contract::query()->withoutGlobalScopes()->create([
        'number' => sprintf('CT-SEG-%04d', $number), 'agency_id' => test()->tunis->id, 'return_agency_id' => test()->tunis->id,
        'vehicle_id' => $vehicle->id, 'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => $customer->id,
        'starts_at' => $day.' 09:00', 'ends_at' => $day.' 18:00', 'departed_at' => $day.' 09:00',
        'status' => $status, 'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL,
        'daily_rate_amount' => '100.000', 'rental_amount' => '100.000', 'options_amount' => '0.000', 'total_amount' => '100.000',
        'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);
}

function segInvoice(Customer $customer, string $amount, InvoiceType $type = InvoiceType::Invoice, ?Invoice $credited = null): Invoice
{
    static $number = 0;
    $number++;
    $invoice = Invoice::query()->withoutGlobalScopes()->create(['agency_id' => test()->tunis->id, 'type' => $type, 'customer_id' => $customer->id, 'credited_invoice_id' => $credited?->id]);
    DB::table('invoices')->where('id', $invoice->id)->update([
        'number' => sprintf('FA-SEG-%04d', $number), 'status' => 'issued', 'validated_at' => '2027-02-01 10:00', 'total_excl_tax_amount' => $amount,
    ]);

    return $invoice;
}

it('calcule les effectifs des segments sur un jeu connu (D64)', function () {
    $segments = app(CustomerSegments::class);

    expect($segments->ids(CustomerSegment::Loyal))->toBe([$this->loyal->id])
        ->and($segments->ids(CustomerSegment::Companies))->toBe([$this->company->id])
        ->and($segments->ids(CustomerSegment::Individuals))->toHaveCount(4)
        ->and($segments->ids(CustomerSegment::Best))->toBe([$this->company->id, $this->loyal->id])
        ->and($segments->ids(CustomerSegment::Inactive))->toEqualCanonicalizing([$this->sleeping->id, $this->imported->id])
        ->and($segments->counts())->toBe(['loyal' => 1, 'best' => 2, 'companies' => 1, 'individuals' => 4, 'inactive' => 2])
        ->and($segments->description(CustomerSegment::Inactive))->toBe('aucune location depuis le 10/09/2026 (durée paramétrable)');

    // Réglages (D64) : 6 mois et 3 locations par défaut, modifiables.
    $settings = app(CrmSettings::class);
    $settings->inactive_months = 9;
    $settings->loyal_min_rentals = 1;
    $settings->save();

    $segments = app(CustomerSegments::class);
    expect($segments->ids(CustomerSegment::Inactive))->toBe([$this->imported->id])
        ->and($segments->ids(CustomerSegment::Loyal))->toEqualCanonicalizing([$this->loyal->id, $this->company->id, $this->sleeping->id]);
});

it('réserve les segments au super admin (D15) : page, carnet filtré et rappel de segment', function (string $profile) {
    $user = $this->{$profile};
    $this->actingAs($user);

    expect(CustomerSegments::allowed($user))->toBeFalse();

    Livewire::test(CustomerFollowUpPage::class)
        ->assertDontSee('Segments (K-16)')
        ->assertDontSee('Voir la liste')
        ->assertActionHidden('segmentFollowUp');

    expect(fn () => app(ScheduleFollowUp::class)->forSegment(CustomerSegment::Inactive, ['note' => 'Relancer', 'assigned_to' => $user->id, 'due_on' => '2027-03-12'], $user))
        ->toThrow(CrmException::class);

    $this->get(app(CustomerFollowUpPage::class)->segmentUrl(CustomerSegment::Inactive))->assertDontSee('Rania Ayari');
})->with(['admin', 'agent']);

it('affiche les segments au super admin et filtre le carnet par segment, filtre journalisé', function () {
    $this->actingAs($this->superAdmin);

    Livewire::test(CustomerFollowUpPage::class)
        ->assertSee('Segments (K-16)')
        ->assertSee('Fidèles')->assertSee('Meilleurs clients')->assertSee('Inactifs')
        ->assertSee('3 locations ou plus sur 12 mois')
        ->assertSee('/admin/clients?filters%5Bsegment%5D%5Bvalue%5D=inactive', false);

    Livewire::test(ListCustomers::class)
        ->filterTable('segment', 'inactive')
        ->assertCanSeeTableRecords([$this->sleeping, $this->imported])
        ->assertCanNotSeeTableRecords([$this->loyal, $this->company, $this->newcomer]);

    expect(AddressBook::loggableFilters(['segment' => 'inactive']))->toBe(['segment' => 'inactive']);
});

it('programme un rappel depuis la fiche, affiché à son responsable et coché par lui (K-17)', function () {
    customerFoundBy($this->company, $this->agent);
    $this->actingAs($this->agent);

    Livewire::test(ViewCustomer::class, ['record' => $this->company->getRouteKey()])
        ->callAction('reminder', ['note' => 'Proposer le renouvellement annuel', 'assigned_to' => $this->agent->id, 'due_on' => '2027-03-10'])
        ->assertHasNoActionErrors()
        ->assertNotified('Rappel programmé.');

    $followUp = CustomerFollowUp::query()->sole();
    expect($followUp->customer_id)->toBe($this->company->id)
        ->and($followUp->created_by)->toBe($this->agent->id);

    $page = Livewire::test(CustomerFollowUpPage::class)
        ->assertSee('Rappels de suivi (K-17)')
        ->assertSee('Proposer le renouvellement annuel')
        ->assertSee('Médina Services')
        ->assertSee('aujourd’hui')
        ->call('toggleFollowUp', $followUp->id);

    expect($followUp->refresh()->done_at?->toDateTimeString())->toBe('2027-03-10 09:00:00')
        ->and($followUp->done_by)->toBe($this->agent->id);
    $page->assertSee('fait');

    $page->call('toggleFollowUp', $followUp->id);
    expect($followUp->refresh()->done_at)->toBeNull();
});

it('refuse un rappel pour un client dont la fiche n\'est pas ouverte (D60) et valide la saisie', function () {
    expect(fn () => app(ScheduleFollowUp::class)->forCustomer($this->newcomer, ['note' => 'Rappeler', 'assigned_to' => $this->agent->id, 'due_on' => '2027-03-12'], $this->agent))
        ->toThrow(CrmException::class);

    customerFoundBy($this->newcomer, $this->agent);
    $schedule = fn (array $data) => app(ScheduleFollowUp::class)->forCustomer($this->newcomer, $data + ['note' => 'Rappeler', 'assigned_to' => $this->agent->id, 'due_on' => '2027-03-12'], $this->agent);

    expect(fn () => $schedule(['note' => ' ']))->toThrow(ValidationException::class)
        ->and(fn () => $schedule(['due_on' => '2027-03-09']))->toThrow(ValidationException::class)
        ->and(fn () => $schedule(['assigned_to' => 999999]))->toThrow(ValidationException::class);
});

it('montre à chacun ses rappels (assignés ou créés) ; le super admin les voit tous ; seul un ayant droit coche', function () {
    $mine = CustomerFollowUp::query()->create(['customer_id' => $this->newcomer->id, 'assigned_to' => $this->agent->id, 'due_on' => '2027-03-12', 'note' => 'Rappeler Youssef', 'created_by' => $this->superAdmin->id]);
    $segment = app(ScheduleFollowUp::class)->forSegment(CustomerSegment::Inactive, ['note' => 'Relancer les inactifs', 'assigned_to' => $this->superAdmin->id, 'due_on' => '2027-03-15'], $this->superAdmin);
    $board = app(FollowUpBoard::class);

    expect($board->for($this->agent)->pluck('id')->all())->toBe([$mine->id])
        ->and($board->for($this->admin))->toHaveCount(0)
        ->and($board->for($this->superAdmin)->pluck('id')->all())->toBe([$mine->id, $segment->id])
        ->and($board->details($segment, $this->superAdmin))->toBe('segment « Inactifs »')
        ->and($board->details($mine, $this->superAdmin))->toBe('Youssef Mansouri · responsable : '.$this->agent->name)
        ->and($board->when($segment))->toBe('15/03');

    expect(fn () => $board->toggle($mine, true, $this->admin))->toThrow(CrmException::class);

    // Responsable d'un rappel de segment : un utilisateur qui a accès aux segments.
    expect(fn () => app(ScheduleFollowUp::class)->forSegment(CustomerSegment::Inactive, ['note' => 'Relancer', 'assigned_to' => $this->agent->id, 'due_on' => '2027-03-15'], $this->superAdmin))
        ->toThrow(ValidationException::class);
});

it('ne recopie pas le texte du rappel dans le journal (RG-20)', function () {
    $followUp = app(ScheduleFollowUp::class)->forSegment(CustomerSegment::Inactive, ['note' => 'SECRET-RAPPEL', 'assigned_to' => $this->superAdmin->id, 'due_on' => '2027-03-15'], $this->superAdmin);
    app(FollowUpBoard::class)->toggle($followUp, true, $this->superAdmin);

    $logs = Activity::query()->where('subject_type', (new CustomerFollowUp)->getMorphClass())->get();

    expect($logs)->toHaveCount(2)
        ->and($logs->map(fn (Activity $activity): string => $activity->description.json_encode($activity->properties))->implode("\n"))->not->toContain('SECRET');
});
