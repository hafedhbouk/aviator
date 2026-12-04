<?php

use App\Domain\Billing\Cash\CashRegister;
use App\Filament\Pages\CashRegisterPage;
use App\Models\Agency;
use App\Models\CashSession;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Caisse du jour (BO-Caisse, E-09) : ouverture et clôture par CashRegister, espèces
 * attendues, écart motivé, caisse clôturée en lecture seule.
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 08:00');
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->agent = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sousse->id]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('propose d’ouvrir la caisse du jour quand elle ne l’est pas', function (): void {
    $this->actingAs($this->agent)->get(CashRegisterPage::getUrl())
        ->assertOk()
        ->assertSee('Caisse du mercredi 10/03/2027')
        ->assertSee('Agence de Sousse')
        ->assertSee('Caisse non ouverte')
        ->assertSee('Ouvrir la caisse du jour');
});

it('ouvre la caisse puis affiche les espèces attendues', function (): void {
    $this->actingAs($this->agent);

    Livewire::test(CashRegisterPage::class)
        ->callAction(TestAction::make('open'), ['opening_amount' => '200,000'])
        ->assertNotified('Caisse ouverte.');

    $this->get(CashRegisterPage::getUrl())
        ->assertSee('Ouverte')
        ->assertSee('Espèces attendues')
        ->assertSee('200,000 DT')
        ->assertSee('Clôturer la caisse du jour');
});

it('refuse un écart sans motif, puis clôture la caisse en lecture seule', function (): void {
    app(CashRegister::class)->open($this->sousse, '200', $this->agent);
    $this->actingAs($this->agent);

    Livewire::test(CashRegisterPage::class)
        ->callAction(TestAction::make('close'), ['counted_amount' => '195,000', 'difference_reason' => null]);

    expect(CashSession::query()->sole()->isOpen())->toBeTrue();

    Livewire::test(CashRegisterPage::class)
        ->callAction(TestAction::make('close'), ['counted_amount' => '195,000', 'difference_reason' => 'Rendu de monnaie erroné au comptoir'])
        ->assertNotified('Caisse clôturée.');

    expect(CashSession::query()->sole()->isOpen())->toBeFalse();

    $this->get(CashRegisterPage::getUrl())
        ->assertSee('Caisse clôturée')
        ->assertSee('Rendu de monnaie erroné au comptoir')
        ->assertDontSee('Clôturer la caisse du jour');
});
