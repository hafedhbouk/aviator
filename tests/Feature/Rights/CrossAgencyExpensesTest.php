<?php

use App\Domain\Expenses\Actions\CancelExpense;
use App\Domain\Expenses\Actions\RecordExpense;
use App\Domain\Expenses\Exceptions\ExpenseException;
use App\Enums\ExpenseStatus;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Models\Agency;
use App\Models\Expense;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Scénario 12 pour les dépenses (phase 9, lot L17, D93) : les dépenses sont réservées au
 * siège (G-04, D70) ; l'agent de Sfax ne lit ni n'annule une dépense de Sousse, ni ne saisit
 * de dépense, par l'écran, la policy, l'action de domaine ou une requête Livewire rejouée.
 * Les autres documents du scénario sont couverts par les matrices des phases 4 (réservations),
 * 5 (contrats) et 6 (factures, avoirs, encaissements, caisses, cautions).
 */

beforeEach(function () {
    Storage::fake(PrivateFiles::DISK);
    CarbonImmutable::setTestNow('2027-03-10 10:00');

    $this->sfax = Agency::factory()->create(['code' => 'SFX', 'name' => 'Sfax']);
    $this->sousse = Agency::factory()->create(['code' => 'SOU', 'name' => 'Sousse']);
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agentSfax = userWithProfile(Role::AgencyUser, ['agency_id' => $this->sfax->id]);
    $this->sousseExpense = app(RecordExpense::class)->handle(crossAgencyExpense($this->sousse->id, 'Q-1'), $this->admin);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @return array<string, mixed>
 */
function crossAgencyExpense(int $agencyId, string $number): array
{
    return ['agency_id' => $agencyId, 'nature' => 'other', 'document_number' => $number, 'spent_on' => '2027-03-02',
        'amount_excl_tax' => '35.000', 'tax_rate' => '0', 'charge_month' => '2027-03-01', 'description' => 'Lavage'];
}

it('refuse à l\'agent de Sfax la dépense de Sousse au niveau de la policy', function () {
    expect($this->agentSfax->can('viewAny', Expense::class))->toBeFalse()
        ->and($this->agentSfax->can('view', $this->sousseExpense))->toBeFalse()
        ->and($this->agentSfax->can('cancel', $this->sousseExpense))->toBeFalse()
        ->and($this->agentSfax->can('create', Expense::class))->toBeFalse()
        ->and($this->admin->can('cancel', $this->sousseExpense))->toBeTrue();
});

it('refuse à l\'agent de Sfax l\'annulation et la saisie par l\'action de domaine, sans rien écrire', function () {
    expect(fn () => app(CancelExpense::class)->handle($this->sousseExpense, 'Annulée par une autre agence', $this->agentSfax))
        ->toThrow(ExpenseException::class, 'non autorisée')
        ->and(fn () => app(RecordExpense::class)->handle(crossAgencyExpense($this->sousse->id, 'Q-2'), $this->agentSfax))
        ->toThrow(ExpenseException::class, 'non autorisée')
        ->and(fn () => app(RecordExpense::class)->handle(crossAgencyExpense($this->sfax->id, 'Q-3'), $this->agentSfax))
        ->toThrow(ExpenseException::class, 'non autorisée')
        ->and($this->sousseExpense->refresh()->status)->toBe(ExpenseStatus::Recorded)
        ->and(Expense::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('refuse à l\'agent de Sfax l\'écran des dépenses, par adresse comme par composant', function () {
    $this->actingAs($this->agentSfax)->get(ExpenseResource::getUrl('index'))->assertForbidden();

    Livewire::test(ListExpenses::class)->assertForbidden();
});

it('n\'annule pas la dépense de Sousse par une requête Livewire rejouée par l\'agent de Sfax', function () {
    // Composant ouvert par l'admin, puis appelé par l'agent : seule l'authentification de la page
    // est rejouée par Livewire ; l'action de domaine refuse l'annulation.
    $control = app(RecordExpense::class)->handle(crossAgencyExpense($this->sousse->id, 'Q-9'), $this->admin);
    $this->actingAs($this->admin);
    $component = Livewire::test(ListExpenses::class)->assertCanSeeTableRecords([$this->sousseExpense, $control]);

    // Témoin : le même appel, fait par l'admin, annule bien la dépense.
    $component->callAction(TestAction::make('cancel')->table($control), ['reason' => 'Saisie en double']);
    expect($control->refresh()->status)->toBe(ExpenseStatus::Cancelled);

    $this->actingAs($this->agentSfax);

    try {
        $component->callAction(TestAction::make('cancel')->table($this->sousseExpense), ['reason' => 'Annulée par une autre agence']);
    } catch (Throwable) {
        // Refus levé par le composant ou par le domaine : rien n'est écrit.
    }

    expect($this->sousseExpense->refresh()->status)->toBe(ExpenseStatus::Recorded);
});
