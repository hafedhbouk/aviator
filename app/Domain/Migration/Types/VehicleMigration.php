<?php

declare(strict_types=1);

namespace App\Domain\Migration\Types;

use App\Domain\Fleet\Actions\SaveVehicle;
use App\Domain\Fleet\Actions\SaveVehicleDocument;
use App\Domain\Fleet\PlateNumber;
use App\Domain\Maintenance\Actions\SetVehicleAside;
use App\Domain\Migration\Cells;
use App\Domain\Migration\Lookups;
use App\Domain\Migration\MigrationHandler;
use App\Domain\Migration\ParsedRow;
use App\Enums\FinancingMode;
use App\Enums\FuelType;
use App\Enums\MigrationType;
use App\Enums\Transmission;
use App\Enums\UnavailabilityReason;
use App\Enums\VehicleDocumentType;
use App\Models\Agency;
use App\Models\MigrationRun;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Reprise des véhicules (phase 10, lot L2, J-07, D96), modèle
 * docs/reprise/modeles_fichiers.md §1. Chaque ligne passe par les actions de la saisie
 * manuelle, avec leurs contrôles : SaveVehicle (fiche, relevé initial du kilométrage),
 * SaveVehicleDocument (assurance, visite technique, vignette, carte grise : le statut
 * suit les documents, D41), SetVehicleAside (véhicule immobilisé à la bascule).
 *
 * - Statut : jamais « Loué » ni « Réservé » (ils viennent des contrats et des
 *   réservations) ; « maintenance » devient une **mise à l'écart pour maintenance**
 *   (aucun ordre de maintenance n'est inventé), « indisponible » une mise à l'écart
 *   avec son motif.
 * - Un véhicule déjà enregistré (même immatriculation ou même châssis) est ignoré,
 *   jamais modifié.
 */
final class VehicleMigration implements MigrationHandler
{
    use RefusesRow;

    private const FUELS = ['essence' => FuelType::Petrol, 'diesel' => FuelType::Diesel, 'gasoil' => FuelType::Diesel,
        'hybride' => FuelType::Hybrid, 'electrique' => FuelType::Electric];

    private const GEARBOXES = ['manuelle' => Transmission::Manual, 'automatique' => Transmission::Automatic];

    private const FINANCING = ['comptant' => FinancingMode::Cash, 'credit' => FinancingMode::Credit, 'leasing' => FinancingMode::Leasing];

    private const STATUSES = ['disponible' => null, 'maintenance' => 'maintenance', 'indisponible' => 'unavailable',
        'loue' => 'refused', 'reserve' => 'refused'];

    private const REASONS = ['sinistre' => UnavailabilityReason::Incident, 'administratif' => UnavailabilityReason::Administrative,
        'autre' => UnavailabilityReason::Other];

    private readonly Lookups $lookups;

    public function __construct(
        private readonly SaveVehicle $vehicles,
        private readonly SaveVehicleDocument $documents,
        private readonly SetVehicleAside $aside,
    ) {
        $this->lookups = new Lookups;
    }

    public function type(): MigrationType
    {
        return MigrationType::Vehicles;
    }

    public function columns(): array
    {
        return [
            'reference_origine' => ['reference_origine', 'reference', 'code_vehicule'],
            'immatriculation' => ['immatriculation', 'matricule', 'immat'],
            'numero_chassis' => ['numero_chassis', 'numero_de_chassis', 'chassis', 'vin'],
            'code_interne' => ['code_interne'],
            'categorie' => ['categorie', 'code_categorie'],
            'marque' => ['marque'],
            'modele' => ['modele'],
            'annee' => ['annee', 'annee_modele'],
            'couleur' => ['couleur'],
            'carburant' => ['carburant', 'energie'],
            'boite' => ['boite', 'boite_de_vitesses', 'transmission'],
            'agence_rattachement' => ['agence_rattachement', 'agence'],
            'kilometrage' => ['kilometrage', 'km', 'compteur'],
            'date_acquisition' => ['date_acquisition', 'date_d_acquisition', 'date_achat'],
            'fournisseur_acquisition' => ['fournisseur_acquisition', 'fournisseur', 'concessionnaire'],
            'mode_financement' => ['mode_financement', 'financement'],
            'prix_achat_ht' => ['prix_achat_ht', 'prix_d_achat_ht', 'prix_achat'],
            'apport' => ['apport', 'apport_initial'],
            'duree_detention_mois' => ['duree_detention_mois', 'duree_de_detention'],
            'statut' => ['statut', 'etat'],
            'motif_indisponibilite' => ['motif_indisponibilite', 'motif'],
            'assurance_compagnie' => ['assurance_compagnie', 'compagnie_assurance', 'assureur'],
            'assurance_police' => ['assurance_police', 'police_assurance', 'numero_police'],
            'assurance_debut' => ['assurance_debut', 'debut_assurance'],
            'assurance_fin' => ['assurance_fin', 'fin_assurance', 'echeance_assurance'],
            'assurance_montant_ttc' => ['assurance_montant_ttc', 'prime_assurance'],
            'visite_technique_fin' => ['visite_technique_fin', 'fin_visite_technique', 'echeance_visite_technique'],
            'vignette_fin' => ['vignette_fin', 'fin_vignette', 'echeance_vignette'],
            'carte_grise_reference' => ['carte_grise_reference', 'numero_carte_grise', 'carte_grise'],
        ];
    }

    public function requiredColumns(): array
    {
        return ['reference_origine', 'immatriculation', 'numero_chassis', 'categorie', 'marque', 'modele', 'annee', 'carburant',
            'boite', 'agence_rattachement', 'kilometrage', 'date_acquisition', 'mode_financement', 'assurance_fin',
            'visite_technique_fin', 'vignette_fin'];
    }

    public function missingPrerequisites(): array
    {
        $missing = [];

        if (! Agency::query()->where('is_active', true)->exists()) {
            $missing[] = 'aucune agence active : saisissez le paramétrage';
        }

        if (! VehicleCategory::query()->where('is_active', true)->exists()) {
            $missing[] = 'aucune catégorie de véhicule active : saisissez le paramétrage';
        }

        return $missing;
    }

    public function parse(array $values): ParsedRow
    {
        $cells = new Cells($values);
        $plate = $cells->text('immatriculation', true, 16);
        $categoryCode = $cells->text('categorie', true);
        $agencyCode = $cells->text('agence_rattachement', true);
        $supplierName = $cells->text('fournisseur_acquisition');
        $insurerName = $cells->text('assurance_compagnie');

        $data = [
            'vehicle' => [
                'internal_code' => $cells->text('code_interne', false, 16),
                'plate_number' => $plate,
                'vin' => $cells->text('numero_chassis', true, 32),
                'vehicle_category_id' => $this->lookups->category($categoryCode),
                'brand' => $cells->text('marque', true, 64),
                'model' => $cells->text('modele', true, 64),
                'year' => $cells->integer('annee', true, 1980, 2100),
                'color' => $cells->text('couleur', false, 32),
                'fuel' => $cells->choice('carburant', self::FUELS, true),
                'transmission' => $cells->choice('boite', self::GEARBOXES, true),
                'agency_id' => $this->lookups->agency($agencyCode),
                'acquired_on' => $cells->date('date_acquisition', true)?->toDateString(),
                'acquisition_supplier_id' => $this->lookups->supplier($supplierName),
                'financing_mode' => $cells->choice('mode_financement', self::FINANCING, true),
                'purchase_amount' => $cells->amount('prix_achat_ht'),
                'initial_contribution_amount' => $cells->amount('apport'),
                'planned_holding_months' => $cells->integer('duree_detention_mois', false, 1, 240),
                'initial_mileage' => $cells->integer('kilometrage', true, 0, 2_000_000),
            ],
            'status' => $cells->choice('statut', self::STATUSES),
            'reason' => $cells->choice('motif_indisponibilite', self::REASONS),
            'insurance' => [
                'supplier_id' => $this->lookups->supplier($insurerName),
                'reference' => $cells->text('assurance_police', false, 64),
                'valid_from' => $cells->date('assurance_debut')?->toDateString(),
                'valid_until' => $cells->date('assurance_fin', true)?->toDateString(),
                'amount' => $cells->amount('assurance_montant_ttc'),
            ],
            'inspection_until' => $cells->date('visite_technique_fin', true)?->toDateString(),
            'road_tax_until' => $cells->date('vignette_fin', true)?->toDateString(),
            'registration' => $cells->text('carte_grise_reference', false, 64),
        ];

        if ($categoryCode !== null && $data['vehicle']['vehicle_category_id'] === null) {
            $cells->fail('« categorie » : catégorie inconnue ou inactive au paramétrage');
        }

        if ($agencyCode !== null && $data['vehicle']['agency_id'] === null) {
            $cells->fail('« agence_rattachement » : code d\'agence inconnu (DJE, SFX, SOU, TUN)');
        }

        if ($supplierName !== null && $data['vehicle']['acquisition_supplier_id'] === null) {
            $cells->fail('« fournisseur_acquisition » : fournisseur inconnu ou en double dans les fournisseurs');
        }

        if ($insurerName !== null && $data['insurance']['supplier_id'] === null) {
            $cells->fail('« assurance_compagnie » : assureur inconnu ou en double dans les fournisseurs');
        }

        if ($data['vehicle']['financing_mode'] === FinancingMode::Cash && $data['vehicle']['purchase_amount'] === null) {
            $cells->fail('« prix_achat_ht » absent pour un véhicule acheté comptant');
        }

        if ($data['vehicle']['acquired_on'] !== null && CarbonImmutable::parse($data['vehicle']['acquired_on'])->isFuture()) {
            $cells->fail('« date_acquisition » : date dans le futur');
        }

        if ($data['status'] === 'refused') {
            $cells->fail('« statut » : « loué » et « réservé » ne se reprennent pas ; ils viennent des contrats en cours et des réservations');
        }

        if ($data['status'] === 'unavailable' && $data['reason'] === null) {
            $cells->fail('« motif_indisponibilite » absent pour un véhicule indisponible (sinistre, administratif ou autre)');
        }

        $label = $plate === null ? null : trim(PlateNumber::canonical($plate).' · '.($data['vehicle']['brand'] ?? '').' '.($data['vehicle']['model'] ?? ''));

        return new ParsedRow($cells->text('reference_origine'), $label, $cells->anomalies(), $data);
    }

    public function alreadyPresent(ParsedRow $row): ?string
    {
        $vehicle = $row->data['vehicle'];
        $query = Vehicle::query()->withoutGlobalScopes();

        if ($vehicle['plate_number'] !== null && (clone $query)->where('plate_number', PlateNumber::canonical($vehicle['plate_number']))->exists()) {
            return 'Véhicule déjà enregistré avec cette immatriculation : fiche conservée';
        }

        $vin = $vehicle['vin'] === null ? null : mb_strtoupper((string) preg_replace('/\s+/u', '', $vehicle['vin']));

        if ($vin !== null && (clone $query)->where('vin', $vin)->exists()) {
            return 'Véhicule déjà enregistré avec ce numéro de châssis : fiche conservée';
        }

        return null;
    }

    public function import(ParsedRow $row, MigrationRun $run, User $actor): Model
    {
        return $this->refusing(function () use ($row, $actor): Vehicle {
            $data = $row->data;
            $values = $data['vehicle'];
            $values['internal_code'] ??= $this->internalCode($values['plate_number']);

            $vehicle = $this->vehicles->handle(null, $values, $actor);
            $vehicle->forceFill(['legacy_reference' => $row->legacyReference])->save();

            $this->documents->handle($vehicle, null, ['type' => VehicleDocumentType::Insurance] + $data['insurance'], $actor);
            $this->documents->handle($vehicle, null, ['type' => VehicleDocumentType::TechnicalInspection, 'valid_until' => $data['inspection_until']], $actor);
            $this->documents->handle($vehicle, null, ['type' => VehicleDocumentType::RoadTax, 'valid_until' => $data['road_tax_until']], $actor);

            if ($data['registration'] !== null) {
                $this->documents->handle($vehicle, null, ['type' => VehicleDocumentType::Registration, 'reference' => $data['registration']], $actor);
            }

            if ($data['status'] !== null) {
                $reason = $data['status'] === 'maintenance' ? UnavailabilityReason::Maintenance : $data['reason'];
                $this->aside->handle($vehicle->refresh(), [
                    'reason' => $reason?->value,
                    'notes' => 'Immobilisé à la reprise de l\'ancien système ('.CarbonImmutable::now()->format('d/m/Y').')',
                ], $actor);
            }

            return $vehicle->refresh();
        });
    }

    /** Code interne créé depuis l'immatriculation : chiffres et lettres, 16 au plus, unique. */
    private function internalCode(?string $plate): ?string
    {
        if ($plate === null) {
            return null;
        }

        $base = mb_substr((string) preg_replace('/[^A-Z0-9]+/', '', mb_strtoupper(Str::ascii($plate))), 0, 13);
        $code = $base;
        $n = 1;

        while (Vehicle::query()->withoutGlobalScopes()->where('internal_code', $code)->exists()) {
            $code = $base.'-'.++$n;
        }

        return $code;
    }
}
