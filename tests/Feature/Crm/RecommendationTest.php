<?php

use App\Domain\Approvals\Actions\DecideApproval;
use App\Domain\Approvals\Exceptions\ApprovalException;
use App\Domain\Availability\Actions\SaveReservation;
use App\Domain\Crm\Actions\AddRecommendation;
use App\Domain\Crm\CustomerRiskGate;
use App\Domain\Crm\CustomerSearch;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Exceptions\CustomerBlocked;
use App\Domain\Crm\RecommendationHistory;
use App\Domain\Setup\Actions\SaveRatePlan;
use App\Domain\Setup\Actions\SaveSeason;
use App\Enums\ApprovalStatus;
use App\Enums\ApprovalType;
use App\Enums\ContractStatus;
use App\Enums\RecommendationLevel;
use App\Enums\RecommendationStatus;
use App\Enums\ReservationStatus;
use App\Models\Agency;
use App\Models\ApprovalRequest;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\CustomerRecommendation;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleDocument;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/*
 * Recommandations et liste noire (phase 7, lot L6, K-08 à K-11, RG-15, RG-16, D61, D62,
 * Q65, Q66, scénario 14) : saisie par tout utilisateur qui peut ouvrir la fiche,
 * proposition de liste noire au super admin, vigilance pendant l'attente, validation et
 * refus, sortie par le super admin seul. Écrans : RecommendationScreensTest.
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
    customerFoundBy($this->customer, $this->agentTunis, $this->admin);
    $this->risk = app(CustomerRiskGate::class);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/**
 * @param  array<string, mixed>  $data
 */
function recommend(array $data, ?User $actor = null, ?Customer $customer = null): CustomerRecommendation
{
    return app(AddRecommendation::class)->handle($customer ?? test()->customer, $data + ['reason_code' => 'serious_delay'], $actor ?? test()->agentTunis);
}

function recoContract(Agency $agency, string $number, ?Customer $customer = null): Contract
{
    $vehicle = Vehicle::factory()->create(['agency_id' => $agency->id, 'vehicle_category_id' => VehicleCategory::factory()->create()->id]);

    return Contract::query()->withoutGlobalScopes()->create([
        'number' => $number, 'agency_id' => $agency->id, 'return_agency_id' => $agency->id, 'vehicle_id' => $vehicle->id,
        'vehicle_category_id' => $vehicle->vehicle_category_id, 'customer_id' => ($customer ?? test()->customer)->id,
        'starts_at' => '2027-01-03 09:00', 'ends_at' => '2027-01-08 09:00', 'departed_at' => '2027-01-03 09:00',
        'status' => ContractStatus::Closed, 'mileage_policy' => Contract::MILEAGE_UNLIMITED, 'fuel_policy' => Contract::FUEL_SAME_LEVEL,
        'daily_rate_amount' => '100.000', 'rental_amount' => '500.000', 'options_amount' => '0.000', 'total_amount' => '500.000',
        'quote' => [], 'deposit_expected_amount' => '500.000',
    ]);
}

function proposal(): ApprovalRequest
{
    return ApprovalRequest::query()->withoutGlobalScopes()->where('type', ApprovalType::Blacklist->value)->sole();
}

// --- Saisie ---------------------------------------------------------------------------------

it('enregistre la recommandation de l\'agence, effective aussitôt et visible des 4 agences (K-09, K-10)', function () {
    $recommendation = recommend(['level' => 'watch', 'comment' => 'Retour avec 2 jours de retard non signalé']);

    expect($recommendation->status)->toBe(RecommendationStatus::Effective)
        ->and($recommendation->agency_id)->toBe($this->tunis->id)
        ->and($recommendation->author_id)->toBe($this->agentTunis->id)
        ->and($this->risk->levelOf($this->customer))->toBe(RecommendationLevel::Watch)
        ->and(ApprovalRequest::query()->withoutGlobalScopes()->count())->toBe(0);

    // Djerba retrouve le client : même niveau, même alerte (K-10).
    $card = app(CustomerSearch::class)->search($this->agentDjerba, 'id_document', '08765432')[0];
    expect($card['watched'])->toBeTrue()
        ->and($card['alert_agency'])->toBe('Tunis')
        ->and($card['alert_reason'])->toBe('Retard grave');
});

it('refuse la saisie à qui ne peut pas ouvrir la fiche (D60), et journalise le refus', function () {
    expect(fn () => recommend(['level' => 'recommended'], $this->agentDjerba))
        ->toThrow(CrmException::class);

    expect(CustomerRecommendation::query()->count())->toBe(0);
});

it('n\'accepte que les motifs de la liste fermée, avec un commentaire pour « autre motif » (D62, Q17)', function () {
    expect(fn () => recommend(['level' => 'watch', 'reason_code' => 'impression_negative']))->toThrow(ValidationException::class)
        ->and(fn () => recommend(['level' => 'watch', 'reason_code' => 'other']))->toThrow(ValidationException::class)
        ->and(fn () => recommend(['level' => 'watch', 'reason_code' => 'other', 'comment' => 'ok']))->toThrow(ValidationException::class);

    expect(recommend(['level' => 'watch', 'reason_code' => 'other', 'comment' => 'Clés rendues avec 3 h de retard'])->reason_code)->toBe('other');
});

it('n\'accepte comme contrat concerné qu\'un contrat du client visible de l\'utilisateur (RG-13)', function () {
    $mine = recoContract($this->tunis, 'CT-2027-00001');
    $theirs = recoContract($this->djerba, 'CT-2027-00002');
    $other = recoContract($this->tunis, 'CT-2027-00003', Customer::factory()->create(['origin_agency_id' => $this->tunis->id]));

    expect(fn () => recommend(['level' => 'watch', 'contract_id' => $theirs->id]))->toThrow(ValidationException::class)
        ->and(fn () => recommend(['level' => 'watch', 'contract_id' => $other->id]))->toThrow(ValidationException::class);

    expect(recommend(['level' => 'watch', 'contract_id' => $mine->id])->contract_id)->toBe($mine->id);
});

it('garde les recommandations en ajout seul, propositions comprises (RG-16)', function () {
    $proposal = recommend(['level' => 'blacklist']);

    expect(fn () => $proposal->update(['status' => RecommendationStatus::Effective]))->toThrow(LogicException::class)
        ->and(fn () => $proposal->delete())->toThrow(LogicException::class);
});

// --- Proposition de liste noire (D61, Q65) --------------------------------------------------

it('transforme la liste noire de l\'agence en proposition au super admin, client en vigilance pendant l\'attente (Q65)', function () {
    $recommendation = recommend(['level' => 'blacklist', 'reason_code' => 'unpaid', 'comment' => 'Chèque de caution rejeté le 14/11/2026']);
    $request = proposal();

    expect($recommendation->status)->toBe(RecommendationStatus::Proposed)
        ->and($recommendation->approval_request_id)->toBe($request->id)
        ->and($request->status)->toBe(ApprovalStatus::Pending)
        ->and($request->agency_id)->toBe($this->tunis->id)
        ->and($request->subject_type)->toBe($this->customer->getMorphClass())
        ->and($request->reason)->toBe('Impayé : Chèque de caution rejeté le 14/11/2026')
        // Vigilance, sans blocage.
        ->and($this->risk->levelOf($this->customer))->toBe(RecommendationLevel::Watch)
        ->and($this->risk->isBlacklisted($this->customer))->toBeFalse()
        ->and(fn () => $this->risk->assertCanRent($this->customer))->not->toThrow(CustomerBlocked::class)
        ->and($this->risk->levels([$this->customer->id]))->toBe([$this->customer->id => RecommendationLevel::Watch]);

    // Le super admin est prévenu par un texte générique, sans nom ni motif (RG-20).
    $notification = DatabaseNotification::query()->where('notifiable_id', $this->superAdmin->id)->sole();
    expect(json_encode($notification->data))->not->toContain('Saïdi')->not->toContain('Chèque');

    // Une seule proposition en attente par client.
    expect(fn () => recommend(['level' => 'blacklist'], $this->admin))
        ->toThrow(CrmException::class, 'attend déjà la décision');
});

it('rend la liste noire effective dans les 4 agences quand le super admin valide la proposition (RG-15)', function () {
    recommend(['level' => 'blacklist', 'reason_code' => 'unpaid']);

    app(DecideApproval::class)->approve(proposal(), $this->superAdmin);

    $effective = $this->risk->latestEffective($this->customer);

    expect($effective?->level)->toBe(RecommendationLevel::Blacklist)
        ->and($effective?->author_id)->toBe($this->agentTunis->id)
        ->and($effective?->agency_id)->toBe($this->tunis->id)
        ->and($effective?->approval_request_id)->toBe(proposal()->id)
        ->and($this->risk->isBlacklisted($this->customer))->toBeTrue()
        ->and(fn () => $this->risk->assertCanRent($this->customer))->toThrow(CustomerBlocked::class)
        ->and(CustomerRecommendation::query()->count())->toBe(2);

    // Historique : la proposition validée est remplacée par la liste noire effective.
    $history = app(RecommendationHistory::class)->of($this->customer);
    expect(array_column($history, 'level'))->toBe([RecommendationLevel::Blacklist, RecommendationLevel::Standard])
        ->and($history[0]['state'])->toBeNull();
});

it('ne change rien quand le super admin refuse la proposition', function () {
    recommend(['level' => 'recommended', 'reason_code' => 'no_incident']);
    recommend(['level' => 'blacklist', 'reason_code' => 'behaviour', 'comment' => 'Altercation au comptoir le 01/03/2027']);

    app(DecideApproval::class)->reject(proposal(), $this->superAdmin, 'Faits insuffisants pour une liste noire');

    expect($this->risk->levelOf($this->customer))->toBe(RecommendationLevel::Recommended)
        ->and($this->risk->isBlacklisted($this->customer))->toBeFalse()
        ->and(CustomerRecommendation::query()->where('status', RecommendationStatus::Effective->value)->count())->toBe(1);

    $history = app(RecommendationHistory::class)->of($this->customer);
    expect($history[0]['level'])->toBe(RecommendationLevel::Blacklist)
        ->and($history[0]['state'])->toBe('Proposition refusée par le super admin le 10/03/2027')
        ->and($history[0]['text'])->toBe('Comportement : Altercation au comptoir le 01/03/2027');
});

it('laisse le super admin inscrire directement sur liste noire, mais pas pendant une proposition en attente', function () {
    recommend(['level' => 'blacklist']);

    expect(fn () => recommend(['level' => 'blacklist'], $this->superAdmin))
        ->toThrow(CrmException::class, 'attend votre décision');

    app(DecideApproval::class)->reject(proposal(), $this->superAdmin, 'Faits insuffisants pour une liste noire');

    expect(recommend(['level' => 'blacklist'], $this->superAdmin)->status)->toBe(RecommendationStatus::Effective)
        ->and($this->risk->isBlacklisted($this->customer))->toBeTrue();
});

it('réserve la sortie de liste noire au super admin, par une nouvelle recommandation (Q66)', function () {
    recommend(['level' => 'blacklist', 'reason_code' => 'unpaid'], $this->superAdmin);

    foreach ([$this->agentTunis, $this->admin] as $user) {
        expect(fn () => recommend(['level' => 'standard', 'reason_code' => 'other', 'comment' => 'Dette réglée le 05/03/2027'], $user))
            ->toThrow(CrmException::class, 'seul le super admin');
    }

    recommend(['level' => 'standard', 'reason_code' => 'other', 'comment' => 'Dette réglée le 05/03/2027'], $this->superAdmin);

    expect($this->risk->isBlacklisted($this->customer))->toBeFalse()
        ->and(CustomerRecommendation::query()->count())->toBe(2);
});

it('ne bloque un conducteur additionnel qu\'après la validation de la liste noire (Q48)', function () {
    Driver::query()->create([
        'customer_id' => $this->customer->id, 'first_name' => 'Walid', 'last_name' => 'Saïdi', 'license_number' => 'TN 555 666',
    ]);
    $other = Customer::factory()->create(['origin_agency_id' => $this->djerba->id]);
    $sameLicense = Driver::query()->create(['customer_id' => $other->id, 'first_name' => 'W.', 'last_name' => 'Saïdi', 'license_number' => 'tn555666']);

    recommend(['level' => 'blacklist']);
    expect($this->risk->isDriverBlacklisted($sameLicense, except: $other->id))->toBeFalse();

    app(DecideApproval::class)->approve(proposal(), $this->superAdmin);
    expect($this->risk->isDriverBlacklisted($sameLicense, except: $other->id))->toBeTrue();
});

// --- Scénario de recette 14 ------------------------------------------------------------------

it('scénario 14 : liste noire à Tunis, alerte à Djerba dès la recherche, réservation bloquée sans dérogation', function () {
    // Tunis propose, le super admin valide.
    recommend(['level' => 'blacklist', 'reason_code' => 'unpaid', 'comment' => 'Deux réservations non honorées et un chèque rejeté']);
    app(DecideApproval::class)->approve(proposal(), $this->superAdmin);

    // Djerba : alerte dès la recherche exacte.
    $card = app(CustomerSearch::class)->search($this->agentDjerba, 'id_document', '0876 5432')[0];
    expect($card['blacklisted'])->toBeTrue()
        ->and($card['alert_agency'])->toBe('Tunis')
        ->and($card['alert_reason'])->toBe('Impayé');

    // Réservation à Djerba : bloquée ; brouillon possible seulement avec une demande de dérogation.
    $category = VehicleCategory::factory()->create();
    $season = app(SaveSeason::class)->handle(null, ['name' => 'Année 2027', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'], $this->admin);
    app(SaveRatePlan::class)->handle(null, [
        'vehicle_category_id' => $category->id, 'season_id' => $season->id, 'agency_id' => null,
        'valid_from' => '2027-01-01', 'valid_to' => null, 'is_active' => true,
        'lines' => [['min_days' => 1, 'max_days' => null, 'daily_amount' => '100,000']],
    ], $this->admin);
    $vehicle = Vehicle::factory()->create(['agency_id' => $this->djerba->id, 'vehicle_category_id' => $category->id]);
    foreach (['insurance', 'technical_inspection'] as $type) {
        VehicleDocument::query()->create(['vehicle_id' => $vehicle->id, 'type' => $type, 'valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    }
    $data = [
        'customer_id' => $this->customer->id, 'agency_id' => $this->djerba->id, 'vehicle_category_id' => $category->id,
        'vehicle_id' => $vehicle->id, 'starts_at' => '2027-03-20 09:00', 'ends_at' => '2027-03-22 09:00',
    ];

    expect(fn () => app(SaveReservation::class)->handle(null, $data + ['status' => 'confirmed'], $this->agentDjerba))
        ->toThrow(CustomerBlocked::class);

    $draft = app(SaveReservation::class)->handle(null, $data + ['status' => 'draft', 'override_reason' => 'Dette réglée, justificatif présenté'], $this->agentDjerba);
    $override = ApprovalRequest::query()->withoutGlobalScopes()->where('type', ApprovalType::BlacklistOverride->value)->sole();

    expect($draft->status)->toBe(ReservationStatus::Draft)
        ->and($override->status)->toBe(ApprovalStatus::Pending)
        ->and($override->agency_id)->toBe($this->djerba->id);

    // Dérogation du super admin : seul lui peut la donner.
    expect(fn () => app(DecideApproval::class)->approve($override, $this->admin))->toThrow(ApprovalException::class);
    app(DecideApproval::class)->approve($override, $this->superAdmin);

    expect($override->refresh()->status)->toBe(ApprovalStatus::Approved);
});
