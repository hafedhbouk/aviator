<?php

use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Domain\Migration\MigrationException;
use App\Domain\Migration\Migrator;
use App\Enums\FinancingMode;
use App\Enums\FinancingType;
use App\Enums\MigrationRowOutcome;
use App\Enums\MigrationType;
use App\Enums\UnavailabilityReason;
use App\Enums\VehicleStatus;
use App\Models\Agency;
use App\Models\Expense;
use App\Models\FinancingInstallment;
use App\Models\Payment;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleFinancing;
use App\Models\VehicleMileageLog;
use App\Models\VehicleUnavailability;
use App\Support\Authorization\Role;
use App\Support\Files\PrivateFiles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Reprise des véhicules et des financements (phase 10, lot L2, J-07, Q12, D96) : chaque ligne passe
 * par les actions de la saisie manuelle (fiche, documents, relevé initial, mise à l'écart,
 * financement et échéancier), statuts Loué et Réservé refusés, véhicule déjà saisi conservé,
 * échéances antérieures à la bascule pointées sans dépense ni encaissement.
 */

const VEHICLE_HEADER = ['reference_origine', 'immatriculation', 'numero_chassis', 'code_interne', 'categorie', 'marque', 'modele', 'annee',
    'couleur', 'carburant', 'boite', 'agence_rattachement', 'kilometrage', 'date_acquisition', 'fournisseur_acquisition', 'mode_financement',
    'prix_achat_ht', 'apport', 'duree_detention_mois', 'statut', 'motif_indisponibilite', 'assurance_compagnie', 'assurance_police',
    'assurance_debut', 'assurance_fin', 'assurance_montant_ttc', 'visite_technique_fin', 'vignette_fin', 'carte_grise_reference'];

const FINANCING_HEADER = ['reference_origine', 'immatriculation', 'type', 'organisme', 'date_debut', 'date_fin', 'date_premiere_echeance',
    'nombre_echeances', 'apport', 'loyer_ht', 'loyer_ttc', 'valeur_residuelle', 'capital_emprunte', 'taux_interet', 'date_levee_option'];

/**
 * @return array<string, string|null>
 */
function vehicleLine(int $n, array $overrides = []): array
{
    return array_merge(array_fill_keys(VEHICLE_HEADER, null), [
        'reference_origine' => 'VH-'.$n, 'immatriculation' => (240 + $n).' TU '.(1000 + $n), 'numero_chassis' => sprintf('VF1ABC%011d', $n),
        'categorie' => 'eco', 'marque' => 'Renault', 'modele' => 'Clio', 'annee' => '2024', 'couleur' => 'Blanc', 'carburant' => 'Essence',
        'boite' => 'manuelle', 'agence_rattachement' => 'DJE', 'kilometrage' => '45 120', 'date_acquisition' => '15/01/2024',
        'fournisseur_acquisition' => 'Ennakl', 'mode_financement' => 'comptant', 'prix_achat_ht' => '52000,000',
        'assurance_compagnie' => 'STAR assurances', 'assurance_police' => 'P-'.$n, 'assurance_debut' => '01/01/2027',
        'assurance_fin' => '31/12/2027', 'assurance_montant_ttc' => '1250,500', 'visite_technique_fin' => '15/01/2028',
        'vignette_fin' => '05/04/2028', 'carte_grise_reference' => 'CG-'.$n,
    ], $overrides);
}

/**
 * @return array<string, string|null>
 */
function financingLine(string $plate, array $overrides = []): array
{
    return array_merge(array_fill_keys(FINANCING_HEADER, null), [
        'reference_origine' => 'TL-2026-001', 'immatriculation' => $plate, 'type' => 'leasing', 'organisme' => 'Tunisie Leasing',
        'date_debut' => '01/02/2026', 'date_fin' => '01/01/2029', 'date_premiere_echeance' => '01/02/2026', 'nombre_echeances' => '36',
        'apport' => '8000', 'loyer_ht' => '1200,000', 'loyer_ttc' => '1428,000', 'valeur_residuelle' => '5000',
    ], $overrides);
}

/**
 * @param  list<array<string, string|null>>  $lines
 * @param  list<string>  $header
 */
function fleetCsv(array $lines, array $header): string
{
    $path = tempnam(sys_get_temp_dir(), 'fleet').'.csv';
    $csv = implode(';', $header)."\n";

    foreach ($lines as $line) {
        $csv .= implode(';', array_map(fn (string $column): string => (string) ($line[$column] ?? ''), $header))."\n";
    }

    file_put_contents($path, $csv);

    return $path;
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2027-05-03 08:00');
    Storage::fake(PrivateFiles::DISK);

    $this->djerba = Agency::factory()->create(['code' => 'DJE', 'name' => 'Djerba']);
    $this->category = VehicleCategory::factory()->create(['code' => 'ECO']);
    foreach ([['garage', 'Ennakl'], ['insurer', 'STAR Assurances'], ['leasing_company', 'Tunisie Leasing'], ['bank', 'BIAT']] as [$type, $name]) {
        Supplier::query()->create(['type' => $type, 'name' => $name, 'is_active' => true]);
    }

    $this->superAdmin = withTwoFactor(userWithProfile(Role::SuperAdmin));
    $this->migrator = app(Migrator::class);
});

afterEach(fn () => CarbonImmutable::setTestNow());

// --- Véhicules ----------------------------------------------------------------------------

it('reprend un véhicule par les actions de la saisie : fiche, documents, relevé initial, statut', function () {
    $run = $this->migrator->simulateFile(MigrationType::Vehicles, fleetCsv([vehicleLine(1)], VEHICLE_HEADER), $this->superAdmin);
    expect([$run->ready_count, $run->skipped_count, $run->rejected_count])->toBe([1, 0, 0])
        ->and(Vehicle::query()->withoutGlobalScopes()->count())->toBe(0);

    $run = $this->migrator->importAll($run, $this->superAdmin);
    $vehicle = Vehicle::query()->withoutGlobalScopes()->sole();

    expect($run->ready_count)->toBe(1)
        ->and($vehicle->legacy_reference)->toBe('VH-1')
        ->and($vehicle->plate_number)->toBe('241 TU 1001')
        ->and($vehicle->internal_code)->toBe('241TU1001')
        ->and($vehicle->vehicle_category_id)->toBe($this->category->id)
        ->and($vehicle->agency_id)->toBe($this->djerba->id)
        ->and($vehicle->current_agency_id)->toBe($this->djerba->id)
        ->and($vehicle->financing_mode)->toBe(FinancingMode::Cash)
        ->and($vehicle->purchase_amount->toDecimalString())->toBe('52000.000')
        ->and($vehicle->acquired_on->toDateString())->toBe('2024-01-15')
        ->and($vehicle->acquisition_supplier_id)->toBe(Supplier::query()->where('name', 'Ennakl')->value('id'))
        ->and($vehicle->mileage)->toBe(45120)
        ->and($vehicle->status)->toBe(VehicleStatus::Available);

    $documents = $vehicle->documents()->get()->keyBy(fn ($d) => $d->type->value);
    expect($documents->keys()->sort()->values()->all())->toBe(['insurance', 'registration', 'road_tax', 'technical_inspection'])
        ->and($documents['insurance']->valid_until->toDateString())->toBe('2027-12-31')
        ->and($documents['insurance']->amount->toDecimalString())->toBe('1250.500')
        ->and($documents['insurance']->supplier_id)->toBe(Supplier::query()->where('name', 'STAR Assurances')->value('id'))
        ->and($documents['technical_inspection']->valid_until->toDateString())->toBe('2028-01-15')
        ->and($documents['registration']->reference)->toBe('CG-1');

    expect(VehicleMileageLog::query()->where('vehicle_id', $vehicle->id)->sole()->mileage)->toBe(45120);
});

it('rend indisponible un véhicule repris sans assurance valide, comme une saisie (D41)', function () {
    $this->migrator->importAll($this->migrator->simulateFile(MigrationType::Vehicles,
        fleetCsv([vehicleLine(1, ['assurance_fin' => '30/04/2027'])], VEHICLE_HEADER), $this->superAdmin), $this->superAdmin);

    expect(Vehicle::query()->withoutGlobalScopes()->sole()->status)->toBe(VehicleStatus::Unavailable);
});

it('met à l\'écart un véhicule en maintenance ou indisponible à la bascule, avec son motif', function () {
    $this->migrator->importAll($this->migrator->simulateFile(MigrationType::Vehicles, fleetCsv([
        vehicleLine(1, ['statut' => 'Maintenance']),
        vehicleLine(2, ['statut' => 'indisponible', 'motif_indisponibilite' => 'sinistre']),
        vehicleLine(3, ['statut' => 'disponible']),
    ], VEHICLE_HEADER), $this->superAdmin), $this->superAdmin);

    $vehicles = Vehicle::query()->withoutGlobalScopes()->get()->keyBy('legacy_reference');
    $asides = VehicleUnavailability::query()->withoutGlobalScopes()->get()->keyBy('vehicle_id');

    expect($vehicles['VH-1']->status)->toBe(VehicleStatus::Unavailable)
        ->and($asides[$vehicles['VH-1']->id]->reason)->toBe(UnavailabilityReason::Maintenance)
        ->and($asides[$vehicles['VH-1']->id]->ends_at)->toBeNull()
        ->and($vehicles['VH-2']->status)->toBe(VehicleStatus::Unavailable)
        ->and($asides[$vehicles['VH-2']->id]->reason)->toBe(UnavailabilityReason::Incident)
        ->and($vehicles['VH-3']->status)->toBe(VehicleStatus::Available)
        ->and($asides->has($vehicles['VH-3']->id))->toBeFalse();
});

it('rejette les lignes en anomalie sans recopier la valeur fautive', function () {
    $run = $this->migrator->simulateFile(MigrationType::Vehicles, fleetCsv([
        vehicleLine(1, ['statut' => 'loué']),
        vehicleLine(2, ['statut' => 'indisponible']),
        vehicleLine(3, ['categorie' => 'LUXE']),
        vehicleLine(4, ['agence_rattachement' => 'GAB']),
        vehicleLine(5, ['assurance_compagnie' => 'Assureur inconnu']),
        vehicleLine(6, ['prix_achat_ht' => null]),
        vehicleLine(7, ['date_acquisition' => '01/06/2027']),
        vehicleLine(8, ['carburant' => 'gaz', 'kilometrage' => '12,5', 'assurance_fin' => '31/02/2027']),
    ], VEHICLE_HEADER), $this->superAdmin);

    expect([$run->ready_count, $run->rejected_count])->toBe([0, 8]);

    $messages = collect($this->migrator->anomalies($run, $this->superAdmin))->pluck('message', 'line');
    expect($messages[2])->toContain('« loué » et « réservé » ne se reprennent pas')
        ->and($messages[3])->toContain('« motif_indisponibilite » absent')
        ->and($messages[4])->toContain('catégorie inconnue ou inactive')
        ->and($messages[5])->toContain('code d\'agence inconnu')
        ->and($messages[6])->toContain('assureur inconnu')
        ->and($messages[7])->toContain('« prix_achat_ht » absent pour un véhicule acheté comptant')
        ->and($messages[8])->toContain('date dans le futur')
        ->and($messages[9])->toContain('« carburant » : valeur hors de la liste')
        ->and($messages[9])->toContain('« kilometrage » : nombre entier')
        ->and($messages[9])->toContain('« assurance_fin » : date non valide')
        ->and($messages->implode(' '))->not->toContain('GAB')
        ->and($messages->implode(' '))->not->toContain('LUXE');
});

it('rejette à l\'import une ligne refusée par la saisie, sans effet, et importe les autres', function () {
    $run = $this->migrator->importAll($this->migrator->simulateFile(MigrationType::Vehicles, fleetCsv([
        vehicleLine(1, ['code_interne' => 'A']),
        vehicleLine(2),
    ], VEHICLE_HEADER), $this->superAdmin), $this->superAdmin);

    $refused = $run->rows()->where('row_number', 2)->sole();
    expect($refused->outcome)->toBe(MigrationRowOutcome::Rejected)
        ->and($refused->message)->toStartWith('Refusée à l\'import : Le code interne compte 2 à 16')
        ->and(Vehicle::query()->withoutGlobalScopes()->pluck('legacy_reference')->all())->toBe(['VH-2'])
        ->and(VehicleMileageLog::query()->count())->toBe(1);
});

it('conserve un véhicule déjà saisi (même immatriculation ou même châssis), sans le modifier', function () {
    $manual = Vehicle::factory()->create(['plate_number' => '241 TU 1001', 'agency_id' => $this->djerba->id,
        'vehicle_category_id' => $this->category->id, 'brand' => 'Peugeot']);
    Vehicle::factory()->create(['vin' => 'VF1ABC00000000002', 'agency_id' => $this->djerba->id, 'vehicle_category_id' => $this->category->id]);

    $run = $this->migrator->simulateFile(MigrationType::Vehicles,
        fleetCsv([vehicleLine(1, ['immatriculation' => '241-tu-1001']), vehicleLine(2), vehicleLine(3)], VEHICLE_HEADER), $this->superAdmin);
    expect([$run->ready_count, $run->skipped_count])->toBe([1, 2]);

    $this->migrator->importAll($run, $this->superAdmin);
    $messages = collect($this->migrator->anomalies($run->refresh(), $this->superAdmin))->pluck('message', 'line');

    expect($messages[2])->toBe('Véhicule déjà enregistré avec cette immatriculation : fiche conservée')
        ->and($messages[3])->toBe('Véhicule déjà enregistré avec ce numéro de châssis : fiche conservée')
        ->and($manual->refresh()->brand)->toBe('Peugeot')
        ->and($manual->legacy_reference)->toBeNull()
        ->and(Vehicle::query()->withoutGlobalScopes()->count())->toBe(3);
});

it('refuse la reprise des véhicules sans catégorie active', function () {
    $this->category->update(['is_active' => false]);

    expect(fn () => app(Migrator::class)->simulateFile(MigrationType::Vehicles, fleetCsv([vehicleLine(1)], VEHICLE_HEADER), $this->superAdmin))
        ->toThrow(MigrationException::class, 'aucune catégorie de véhicule active');
});

// --- Financements -------------------------------------------------------------------------

/**
 * Véhicules repris en leasing et à crédit, puis un véhicule témoin saisi à la main.
 */
function importFinancedVehicles(Migrator $migrator, $actor): void
{
    $migrator->importAll($migrator->simulateFile(MigrationType::Vehicles, fleetCsv([
        vehicleLine(1, ['mode_financement' => 'leasing', 'prix_achat_ht' => null]),
        vehicleLine(2, ['mode_financement' => 'credit', 'prix_achat_ht' => null]),
        vehicleLine(3),
    ], VEHICLE_HEADER), $actor), $actor);
}

it('reprend un leasing : échéancier identique à une saisie, échéances passées pointées sans dépense ni encaissement', function () {
    importFinancedVehicles($this->migrator, $this->superAdmin);

    $run = $this->migrator->importAll($this->migrator->simulateFile(MigrationType::Financings,
        fleetCsv([financingLine('241 TU 1001')], FINANCING_HEADER), $this->superAdmin), $this->superAdmin);
    expect($run->ready_count)->toBe(1);

    $financing = VehicleFinancing::query()->sole();
    expect($financing->legacy_reference)->toBe('TL-2026-001')
        ->and($financing->type)->toBe(FinancingType::Leasing)
        ->and($financing->installments_count)->toBe(36)
        ->and($financing->supplier_id)->toBe(Supplier::query()->where('name', 'Tunisie Leasing')->value('id'));

    // Témoin : la même saisie à la main sur un autre véhicule en leasing.
    $witness = Vehicle::factory()->create(['agency_id' => $this->djerba->id, 'vehicle_category_id' => $this->category->id, 'financing_mode' => FinancingMode::Leasing]);
    $manual = app(SaveFinancing::class)->handle($witness, null, [
        'type' => 'leasing', 'supplier_id' => $financing->supplier_id, 'reference' => 'TL-2026-001', 'starts_on' => '2026-02-01',
        'ends_on' => '2029-01-01', 'first_due_on' => '2026-02-01', 'initial_payment_amount' => '8000', 'monthly_amount_excl_tax' => '1200,000',
        'monthly_amount_incl_tax' => '1428,000', 'residual_value_amount' => '5000',
    ], $this->superAdmin);

    $schedule = fn (VehicleFinancing $f) => $f->installments()->orderBy('sequence')->get()
        ->map(fn (FinancingInstallment $i) => [$i->sequence, $i->due_date->toDateString(), $i->amount_excl_tax->toDecimalString(),
            $i->amount_incl_tax->toDecimalString(), $i->charge_month->toDateString()])->all();
    expect($schedule($financing))->toBe($schedule($manual));

    $paid = $financing->installments()->whereNotNull('paid_on')->orderBy('sequence')->get();
    expect($paid)->toHaveCount(16)
        ->and($paid->first()->paid_on->toDateString())->toBe('2026-02-01')
        ->and($paid->last()->due_date->toDateString())->toBe('2027-05-01')
        ->and($paid->every(fn (FinancingInstallment $i) => $i->paid_on->equalTo($i->due_date)))->toBeTrue()
        ->and($financing->installments()->whereNull('paid_on')->min('due_date'))->toBe('2027-06-01')
        ->and(Expense::query()->count())->toBe(0)
        ->and(Payment::query()->count())->toBe(0);
});

it('reprend un crédit : mensualités calculées par l\'application, nombre du fichier', function () {
    importFinancedVehicles($this->migrator, $this->superAdmin);

    $this->migrator->importAll($this->migrator->simulateFile(MigrationType::Financings, fleetCsv([financingLine('242 TU 1002', [
        'reference_origine' => 'BIAT-77', 'type' => 'credit', 'organisme' => 'biat', 'date_debut' => '01/03/2027', 'date_fin' => null,
        'date_premiere_echeance' => '05/03/2027', 'nombre_echeances' => '48', 'loyer_ht' => null, 'loyer_ttc' => null, 'valeur_residuelle' => null,
        'apport' => null, 'capital_emprunte' => '40000', 'taux_interet' => '9,25',
    ])], FINANCING_HEADER), $this->superAdmin), $this->superAdmin);

    $financing = VehicleFinancing::query()->sole();
    expect($financing->type)->toBe(FinancingType::Credit)
        ->and($financing->installments_count)->toBe(48)
        ->and($financing->principal_amount->toDecimalString())->toBe('40000.000')
        ->and($financing->installments()->count())->toBe(48)
        ->and($financing->installments()->whereNotNull('paid_on')->count())->toBe(2);
});

it('rejette un financement incohérent sans rien écrire : nombre d\'échéances, mode du véhicule, véhicule inconnu', function () {
    importFinancedVehicles($this->migrator, $this->superAdmin);

    $run = $this->migrator->importAll($this->migrator->simulateFile(MigrationType::Financings, fleetCsv([
        financingLine('241 TU 1001', ['nombre_echeances' => '24']),
        financingLine('243 TU 1003', ['reference_origine' => 'TL-2']),
        financingLine('999 TU 9999', ['reference_origine' => 'TL-3']),
        financingLine('241 TU 1001', ['reference_origine' => 'TL-4', 'organisme' => 'Inconnue']),
    ], FINANCING_HEADER), $this->superAdmin), $this->superAdmin);

    $rows = $run->rows()->get()->keyBy('row_number');
    expect($rows[2]->message)->toContain('l\'échéancier calculé compte 36 échéances, le fichier 24')
        ->and($rows[3]->message)->toContain('Refusée à l\'import')
        ->and($rows[3]->message)->toContain('Leasing')
        ->and($rows[4]->message)->toContain('véhicule inconnu')
        ->and($rows[5]->message)->toContain('« organisme » : société de leasing ou banque inconnue')
        ->and($run->rejected_count)->toBe(4)
        ->and(VehicleFinancing::query()->count())->toBe(0)
        ->and(FinancingInstallment::query()->count())->toBe(0);
});

it('conserve un financement en cours déjà saisi et refuse la reprise sans véhicule financé', function () {
    expect(fn () => $this->migrator->simulateFile(MigrationType::Financings, fleetCsv([financingLine('241 TU 1001')], FINANCING_HEADER), $this->superAdmin))
        ->toThrow(MigrationException::class, 'aucun véhicule en leasing ou à crédit');

    importFinancedVehicles($this->migrator, $this->superAdmin);
    $this->migrator->importAll($this->migrator->simulateFile(MigrationType::Financings,
        fleetCsv([financingLine('241 TU 1001')], FINANCING_HEADER), $this->superAdmin), $this->superAdmin);

    $run = $this->migrator->simulateFile(MigrationType::Financings,
        fleetCsv([financingLine('241 TU 1001', ['reference_origine' => 'TL-AUTRE'])], FINANCING_HEADER), $this->superAdmin);

    expect($run->skipped_count)->toBe(1)
        ->and($this->migrator->anomalies($run, $this->superAdmin)[0]['message'])->toBe('Un financement en cours est déjà enregistré pour ce véhicule : conservé');
});
