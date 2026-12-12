<?php

declare(strict_types=1);

namespace App\Domain\Migration\Types;

use App\Domain\Fleet\Financing\Actions\MarkInstallmentPaid;
use App\Domain\Fleet\Financing\Actions\SaveFinancing;
use App\Domain\Migration\Cells;
use App\Domain\Migration\Lookups;
use App\Domain\Migration\MigrationException;
use App\Domain\Migration\MigrationHandler;
use App\Domain\Migration\ParsedRow;
use App\Enums\FinancingMode;
use App\Enums\FinancingType;
use App\Enums\MigrationType;
use App\Models\MigrationRun;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleFinancing;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Reprise des leasings et crédits en cours (phase 10, lot L2, Q12, D96), modèle
 * docs/reprise/modeles_fichiers.md §2. Chaque ligne passe par SaveFinancing, avec ses
 * contrôles (véhicule non sorti, mode de financement de la fiche, un seul financement en
 * cours) ; l'échéancier est **calculé par l'application**, comme pour une saisie.
 *
 * - Le nombre d'échéances du fichier, s'il est donné, doit être celui de l'échéancier
 *   calculé : sinon la ligne est rejetée (dates ou durée à vérifier).
 * - Les échéances antérieures à la bascule sont pointées « payées » à leur date
 *   d'échéance (MarkInstallmentPaid) : ni dépense ni encaissement n'est créé ; leurs
 *   charges restent au mois de l'échéance (RG-17).
 */
final class FinancingMigration implements MigrationHandler
{
    use RefusesRow;

    private const TYPES = ['leasing' => FinancingType::Leasing, 'credit' => FinancingType::Credit];

    private readonly Lookups $lookups;

    public function __construct(
        private readonly SaveFinancing $financings,
        private readonly MarkInstallmentPaid $installments,
    ) {
        $this->lookups = new Lookups;
    }

    public function type(): MigrationType
    {
        return MigrationType::Financings;
    }

    public function columns(): array
    {
        return [
            'reference_origine' => ['reference_origine', 'reference', 'numero_contrat'],
            'immatriculation' => ['immatriculation', 'matricule', 'immat'],
            'type' => ['type', 'type_financement'],
            'organisme' => ['organisme', 'societe', 'banque', 'societe_de_leasing'],
            'date_debut' => ['date_debut', 'debut'],
            'date_fin' => ['date_fin', 'fin'],
            'date_premiere_echeance' => ['date_premiere_echeance', 'premiere_echeance'],
            'nombre_echeances' => ['nombre_echeances', 'nombre_d_echeances', 'duree_mois'],
            'apport' => ['apport', 'premier_loyer_majore'],
            'loyer_ht' => ['loyer_ht'],
            'loyer_ttc' => ['loyer_ttc'],
            'valeur_residuelle' => ['valeur_residuelle'],
            'capital_emprunte' => ['capital_emprunte', 'capital'],
            'taux_interet' => ['taux_interet', 'taux'],
            'date_levee_option' => ['date_levee_option'],
        ];
    }

    public function requiredColumns(): array
    {
        return ['reference_origine', 'immatriculation', 'type', 'organisme', 'date_debut', 'date_premiere_echeance'];
    }

    public function missingPrerequisites(): array
    {
        $financed = Vehicle::query()->withoutGlobalScopes()
            ->whereIn('financing_mode', [FinancingMode::Leasing->value, FinancingMode::Credit->value])->exists();

        return $financed ? [] : ['aucun véhicule en leasing ou à crédit : reprenez d\'abord les véhicules'];
    }

    public function parse(array $values): ParsedRow
    {
        $cells = new Cells($values);
        $plate = $cells->text('immatriculation', true, 16);
        $type = $cells->choice('type', self::TYPES, true);
        $organisme = $cells->text('organisme', true);
        $credit = $type === FinancingType::Credit;
        $vehicle = $this->lookups->vehicleByPlate($plate);
        $supplier = $this->lookups->supplier($organisme);

        $data = [
            'vehicle_id' => $vehicle?->id,
            'count' => $cells->integer('nombre_echeances', $credit, 1, 360),
            'financing' => [
                'type' => $type?->value,
                'supplier_id' => $supplier,
                'reference' => $cells->text('reference_origine', false, 64),
                'starts_on' => $cells->date('date_debut', true)?->toDateString(),
                'ends_on' => $cells->date('date_fin', ! $credit)?->toDateString(),
                'first_due_on' => $cells->date('date_premiere_echeance', true)?->toDateString(),
                'initial_payment_amount' => $cells->amount('apport'),
                'monthly_amount_excl_tax' => $cells->amount('loyer_ht', ! $credit),
                'monthly_amount_incl_tax' => $cells->amount('loyer_ttc', ! $credit),
                'residual_value_amount' => $cells->amount('valeur_residuelle'),
                'principal_amount' => $cells->amount('capital_emprunte', $credit),
                'interest_rate' => $cells->decimal('taux_interet', $credit),
                'purchase_option_on' => $cells->date('date_levee_option')?->toDateString(),
            ],
        ];
        $data['financing']['installments_count'] = $data['count'];

        if ($plate !== null && $vehicle === null) {
            $cells->fail('« immatriculation » : véhicule inconnu (reprenez-le d\'abord)');
        }

        if ($organisme !== null && $supplier === null) {
            $cells->fail('« organisme » : société de leasing ou banque inconnue ou en double dans les fournisseurs');
        }

        $label = $vehicle === null ? null : $vehicle->plate_number.' · '.($type?->label() ?? '');

        return new ParsedRow($cells->text('reference_origine'), $label, $cells->anomalies(), $data);
    }

    public function alreadyPresent(ParsedRow $row): ?string
    {
        $open = $row->data['vehicle_id'] !== null && VehicleFinancing::query()
            ->where('vehicle_id', $row->data['vehicle_id'])->whereNull('outcome')->exists();

        return $open ? 'Un financement en cours est déjà enregistré pour ce véhicule : conservé' : null;
    }

    public function import(ParsedRow $row, MigrationRun $run, User $actor): Model
    {
        return $this->refusing(function () use ($row, $actor): VehicleFinancing {
            $vehicle = Vehicle::query()->withoutGlobalScopes()->findOrFail($row->data['vehicle_id']);
            $financing = $this->financings->handle($vehicle, null, $row->data['financing'], $actor);

            if ($row->data['count'] !== null && $financing->installments_count !== $row->data['count']) {
                throw MigrationException::rowRefused('l\'échéancier calculé compte '.$financing->installments_count
                    .' échéances, le fichier '.$row->data['count'].' : vérifiez les dates de première échéance et de fin');
            }

            $financing->forceFill(['legacy_reference' => $row->legacyReference])->save();
            $today = CarbonImmutable::today();

            foreach ($financing->installments()->where('due_date', '<', $today->toDateString())->get() as $installment) {
                $this->installments->handle($installment, CarbonImmutable::parse($installment->due_date), $actor);
            }

            return $financing->refresh();
        });
    }
}
