<?php

use App\Domain\Crm\Actions\RecordFollowUp;
use App\Domain\Crm\Actions\RecordInteraction;
use App\Domain\Crm\Actions\UpdateComplaint;
use App\Domain\Crm\ComplaintBoard;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\InteractionHistory;
use App\Enums\ComplaintStatus;
use App\Enums\InteractionType;
use App\Filament\Pages\CustomerFollowUpPage;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Models\Agency;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\CustomerInteraction;
use App\Models\User;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/*
 * Interactions et réclamations (phase 7, lot L8, K-14, K-15) : saisie depuis la fiche
 * (accès D60), portée par agence (RG-13), réclamation ouverte par une réclamation ou un
 * litige, traitement avec suite donnée obligatoire, délai de traitement, aucun texte dans
 * les journaux (RG-20).
 */

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-03-10 09:00');

    $this->tunis = Agency::factory()->create(['code' => 'TUN', 'name' => 'Tunis']);
    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba']);
    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->admin = withTwoFactor(userWithProfile(Role::Admin));
    $this->agentTunis = userWithProfile(Role::AgencyUser, ['agency_id' => $this->tunis->id]);
    $this->agentDjerba = userWithProfile(Role::AgencyUser, ['agency_id' => $this->djerba->id]);

    $this->customer = Customer::factory()->create([
        'first_name' => 'Walid', 'last_name' => 'Saïdi', 'origin_agency_id' => $this->tunis->id,
        'id_document_type' => 'cin', 'id_document_number' => '08765432',
    ]);
    customerFoundBy($this->customer, $this->agentTunis, $this->agentDjerba, $this->admin);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  array<string, mixed>  $data
 */
function interact(array $data = [], ?User $actor = null): CustomerInteraction
{
    test()->actingAs($actor ?? test()->agentTunis);

    return app(RecordInteraction::class)->handle(test()->customer, $data + [
        'type' => 'call_out', 'subject' => 'Relance retour', 'body' => 'Retour prévu le 08/03, véhicule non rendu.',
    ], $actor ?? test()->agentTunis);
}

it('enregistre une interaction dans l\'agence de saisie, lue par cette agence et le siège seulement (RG-13)', function () {
    $interaction = interact(['follow_up' => 'Véhicule rendu le jour même']);
    interact(['type' => 'visit', 'subject' => 'Passage en agence', 'body' => 'Demande de devis.'], $this->agentDjerba);

    expect($interaction->agency_id)->toBe($this->tunis->id)
        ->and($interaction->user_id)->toBe($this->agentTunis->id)
        ->and($interaction->complaint)->toBeNull();

    $this->actingAs($this->agentTunis);
    $tunis = app(InteractionHistory::class)->of($this->customer, $this->agentTunis);
    expect($tunis['total'])->toBe(1)
        ->and($tunis['scoped'])->toBeTrue()
        ->and($tunis['entries'][0])->toMatchArray([
            'type' => 'Appel sortant', 'subject' => 'Relance retour', 'follow_up' => 'Véhicule rendu le jour même', 'follow_up_done' => true,
        ])
        ->and($tunis['entries'][0]['meta'])->toContain('10/03/2027')->toContain('agence de Tunis');

    $this->actingAs($this->admin);
    expect(app(InteractionHistory::class)->of($this->customer, $this->admin)['total'])->toBe(2);
});

it('refuse la saisie à qui ne peut pas ouvrir la fiche (D60) et journalise le refus', function () {
    $stranger = userWithProfile(Role::AgencyUser, ['agency_id' => $this->djerba->id]);

    expect(fn () => interact([], $stranger))->toThrow(CrmException::class);

    expect(CustomerInteraction::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Activity::query()->where('log_name', 'customer_access')->where('event', 'access_denied')->count())->toBe(1);
});

it('valide la saisie : type de la liste, objet et compte rendu obligatoires, date passée', function (array $data) {
    expect(fn () => interact($data))->toThrow(ValidationException::class);
})->with([
    'type inconnu' => [['type' => 'sms']],
    'objet vide' => [['subject' => '']],
    'compte rendu vide' => [['body' => '  ']],
    'date future' => [['occurred_at' => '2027-03-11 10:00']],
    'responsable hors réclamation' => [['assigned_to' => 1]],
]);

it('ouvre une réclamation pour une réclamation ou un litige : responsable, échéance du réglage (Q99)', function (string $type) {
    $interaction = interact(['type' => $type, 'subject' => 'Frais de retard contestés', 'body' => 'Conteste 2 jours facturés.']);
    $complaint = $interaction->complaint;

    expect(InteractionType::from($type)->opensComplaint())->toBeTrue()
        ->and($complaint)->not->toBeNull()
        ->and($complaint->agency_id)->toBe($this->tunis->id)
        ->and($complaint->status)->toBe(ComplaintStatus::Open)
        ->and($complaint->assigned_to)->toBe($this->agentTunis->id)
        ->and($complaint->due_on->toDateString())->toBe('2027-03-13')
        ->and($complaint->created_by)->toBe($this->agentTunis->id)
        ->and($complaint->subject)->toBe('Frais de retard contestés');
})->with(['complaint', 'dispute']);

it('n\'accepte comme responsable qu\'un utilisateur actif de l\'agence de la réclamation', function () {
    expect(fn () => interact(['type' => 'complaint', 'assigned_to' => $this->agentDjerba->id]))->toThrow(ValidationException::class);

    $complaint = interact(['type' => 'complaint', 'assigned_to' => $this->admin->id])->complaint;
    expect($complaint->assigned_to)->toBe($this->admin->id);
});

it('exige la suite donnée pour traiter une réclamation ; l\'inscrit sur l\'interaction et date le traitement', function () {
    $interaction = interact(['type' => 'complaint', 'subject' => 'Frais de retard contestés', 'body' => 'Conteste 2 jours facturés.']);
    $complaint = $interaction->complaint;
    $update = app(UpdateComplaint::class);

    expect(fn () => $update->handle($complaint, ['status' => 'resolved'], $this->agentTunis))->toThrow(ValidationException::class);

    CarbonImmutable::setTestNow('2027-03-11 15:00');
    $update->handle($complaint, ['status' => 'in_progress', 'assigned_to' => $this->agentTunis->id], $this->agentTunis);
    expect($complaint->refresh()->status)->toBe(ComplaintStatus::InProgress)->and($complaint->resolved_at)->toBeNull();

    CarbonImmutable::setTestNow('2027-03-12 16:00');
    $update->handle($complaint, ['status' => 'resolved', 'assigned_to' => $this->agentTunis->id, 'resolution' => 'Frais maintenus, explication envoyée'], $this->agentTunis);

    expect($complaint->refresh()->status)->toBe(ComplaintStatus::Resolved)
        ->and($complaint->resolved_at->toDateTimeString())->toBe('2027-03-12 16:00:00')
        ->and($interaction->refresh()->follow_up)->toBe('Frais maintenus, explication envoyée')
        ->and(app(ComplaintBoard::class)->details($complaint))->toBe('Tunis · traitée en 2 jours le 12/03/2027');

    $this->actingAs($this->agentTunis);
    expect(app(InteractionHistory::class)->of($this->customer, $this->agentTunis)['entries'][0])->toMatchArray([
        'follow_up' => 'Traitée le 12/03/2027 : Frais maintenus, explication envoyée', 'follow_up_done' => true,
        'complaint' => ComplaintStatus::Resolved, 'can_follow_up' => false,
    ]);

    // Rouverte : la date de traitement est effacée.
    $update->handle($complaint, ['status' => 'open'], $this->agentTunis);
    expect($complaint->refresh()->resolved_at)->toBeNull();
});

it('réserve le traitement à l\'agence de la réclamation et au siège (RG-13)', function () {
    $complaint = interact(['type' => 'complaint'])->complaint;

    expect(fn () => app(UpdateComplaint::class)->handle($complaint, ['status' => 'in_progress'], $this->agentDjerba))
        ->toThrow(CrmException::class);

    $this->actingAs($this->agentDjerba);
    expect(app(ComplaintBoard::class)->pending())->toHaveCount(0)
        ->and(Complaint::query()->find($complaint->id))->toBeNull();

    $this->actingAs($this->admin);
    app(UpdateComplaint::class)->handle($complaint, ['status' => 'in_progress'], $this->admin);
    expect($complaint->refresh()->status)->toBe(ComplaintStatus::InProgress);
});

it('calcule le délai moyen de traitement sur 12 mois et signale les réclamations en retard', function () {
    $this->actingAs($this->agentTunis);
    $board = app(ComplaintBoard::class);
    expect($board->averageDelayLabel())->toBe('aucune réclamation traitée sur 12 mois');

    $first = interact(['type' => 'complaint'])->complaint;
    $second = interact(['type' => 'dispute', 'due_on' => '2027-03-10'])->complaint;
    $late = interact(['type' => 'complaint', 'due_on' => '2027-03-10'])->complaint;

    CarbonImmutable::setTestNow('2027-03-11 09:00'); // 1 jour
    app(UpdateComplaint::class)->handle($first, ['status' => 'resolved', 'resolution' => 'Geste commercial accordé'], $this->agentTunis);
    CarbonImmutable::setTestNow('2027-03-12 21:00'); // 2,5 jours
    app(UpdateComplaint::class)->handle($second, ['status' => 'resolved', 'resolution' => 'Constat refait avec le client'], $this->agentTunis);

    $this->actingAs($this->agentTunis);
    expect((string) $board->averageDelayDays())->toBe('1.8')
        ->and($board->averageDelayLabel())->toBe('délai moyen de traitement : 1,8 jours')
        ->and($board->openCount())->toBe(1)
        ->and($board->overdueCount())->toBe(1)
        ->and($late->refresh()->isOverdue())->toBeTrue()
        ->and($board->details($late))->toContain('en retard, échéance le 10/03/2027')
        ->and($board->details($first->refresh()))->toBe('Tunis · traitée en 1 jour le 11/03/2027')
        ->and($board->recentlyResolved()->pluck('id')->all())->toBe([$second->id, $first->id]);
});

it('complète la suite donnée d\'une interaction dans son agence, pas celle d\'une réclamation', function () {
    $call = interact();
    $complaint = interact(['type' => 'complaint']);

    app(RecordFollowUp::class)->handle($call, 'Rappel effectué, retour confirmé', $this->agentTunis);
    expect($call->refresh()->follow_up)->toBe('Rappel effectué, retour confirmé');

    expect(fn () => app(RecordFollowUp::class)->handle($call, 'Autre suite', $this->agentDjerba))->toThrow(CrmException::class)
        ->and(fn () => app(RecordFollowUp::class)->handle($complaint, 'Suite', $this->agentTunis))->toThrow(CrmException::class);
});

it('ne recopie ni l\'objet, ni le compte rendu, ni la suite donnée dans les journaux (RG-20)', function () {
    $interaction = interact(['type' => 'complaint', 'subject' => 'SECRET-OBJET', 'body' => 'SECRET-CORPS']);
    app(UpdateComplaint::class)->handle($interaction->complaint, ['status' => 'resolved', 'resolution' => 'SECRET-SUITE'], $this->agentTunis);
    app(RecordFollowUp::class)->handle(interact(['follow_up' => 'SECRET-SUITE-2']), 'SECRET-SUITE-3', $this->agentTunis);

    $logs = Activity::query()->get();
    $dump = $logs->map(fn (Activity $activity): string => $activity->description.json_encode($activity->properties))->implode("\n");

    expect($logs->where('subject_type', (new Complaint)->getMorphClass())->count())->toBeGreaterThanOrEqual(2)
        ->and($logs->where('subject_type', (new CustomerInteraction)->getMorphClass())->count())->toBeGreaterThanOrEqual(3)
        ->and($dump)->not->toContain('SECRET');
});

it('saisit une interaction depuis la fiche et l\'affiche dans la carte K-14', function () {
    $this->actingAs($this->agentTunis);

    Livewire::test(ViewCustomer::class, ['record' => $this->customer->getRouteKey()])
        ->assertSee('Interactions (K-14)')
        ->assertSee('Aucune interaction')
        ->callAction('interact', ['type' => 'complaint', 'subject' => 'Siège enfant non fourni', 'body' => 'Réservé, absent au départ.'])
        ->assertHasNoActionErrors()
        ->assertNotified('Interaction enregistrée, réclamation ouverte.')
        ->assertSee('Siège enfant non fourni')
        ->assertSee('Réservé, absent au départ.')
        ->assertSee('Ouverte')
        ->assertSee('échéance le 13/03/2027');

    expect(Complaint::query()->sole()->assigned_to)->toBe($this->agentTunis->id);
});

it('affiche « Suivi clients » à chaque profil dans sa portée et traite une réclamation', function () {
    $complaint = interact(['type' => 'complaint', 'subject' => 'Frais de retard contestés', 'body' => 'Conteste 2 jours facturés.'])->complaint;

    $this->actingAs($this->agentDjerba);
    Livewire::test(CustomerFollowUpPage::class)
        ->assertSee('Réclamations (K-15)')
        ->assertSee('Aucune réclamation')
        ->assertDontSee('Frais de retard contestés');

    $this->actingAs($this->agentTunis);
    Livewire::test(CustomerFollowUpPage::class)
        ->assertSee('Walid Saïdi')
        ->assertSee('Frais de retard contestés')
        ->assertSee('aucune réclamation traitée sur 12 mois')
        ->callAction('handle', ['status' => 'resolved', 'resolution' => ''], ['complaint' => $complaint->id])
        ->assertHasActionErrors(['resolution' => 'required']);

    CarbonImmutable::setTestNow('2027-03-11 09:00');
    Livewire::test(CustomerFollowUpPage::class)
        ->callAction('handle', ['status' => 'resolved', 'assigned_to' => $this->agentTunis->id, 'resolution' => 'Frais maintenus, explication envoyée'], ['complaint' => $complaint->id])
        ->assertHasNoActionErrors()
        ->assertNotified('Réclamation mise à jour.')
        ->assertSee('Tunis · traitée en 1 jour le 11/03/2027')
        ->assertSee('délai moyen de traitement : 1,0 jour');

    expect($complaint->refresh()->status)->toBe(ComplaintStatus::Resolved);

    $this->actingAs($this->superAdmin);
    Livewire::test(CustomerFollowUpPage::class)->assertSee('Frais de retard contestés')->assertSee('Ouvrir le carnet d&#039;adresses', false);
});
