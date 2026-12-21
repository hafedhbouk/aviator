<?php

declare(strict_types=1);

namespace App\Domain\Expenses;

use App\Models\Agency;
use App\Models\Expense;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Files\SpreadsheetWriters;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Export Excel du rapport de coûts (G-08, « Exporter le rapport » de BO-Depenses) : trois
 * feuilles (par nature, par véhicule, dépenses de la période), montants HT en DT au millime
 * (Q57). Fichier temporaire, à envoyer puis supprimer. Admin et super admin
 * (expenses.manage) ; aucune donnée de client.
 */
final class CostReportExport
{
    public function __construct(
        private readonly CostReport $report,
        private readonly ExpenseLedger $ledger,
    ) {}

    /**
     * @return array{path: string, name: string}
     *
     * @throws AuthorizationException
     */
    public function export(User $user, ExpensePeriod $period, ?int $agencyId = null, ?int $supplierId = null): array
    {
        if (! $user->can(Permission::ExpensesManage->value)) {
            throw new AuthorizationException('Export du rapport de coûts réservé au siège.');
        }

        $report = $this->report->build($period, $agencyId, $supplierId);
        $scope = implode(' · ', array_filter([
            'Période : '.$period->label(),
            'Agence : '.($agencyId !== null ? (Agency::query()->find($agencyId)->name ?? '—') : 'toutes'),
            $supplierId !== null ? 'Fournisseur : '.(Supplier::query()->find($supplierId)->name ?? '—') : null,
        ]));

        $path = (string) tempnam(sys_get_temp_dir(), 'couts');
        $writer = new Writer;
        $writer->openToFile($path);

        $writer->getCurrentSheet()->setName('Par nature');
        $writer->addRow(Row::fromValues(['Rapport de coûts, montants HT en DT']));
        $writer->addRow(Row::fromValues([$scope]));
        $writer->addRow(Row::fromValues(['Nature', 'Montant HT', 'Part (%)']));

        foreach ($report['natures'] as $row) {
            $writer->addRow(Row::fromValues([$row['label'], $row['amount']->toDecimalString(), $row['percent']]));
        }

        $writer->addRow(Row::fromValues(['Total', $report['total']->toDecimalString(), $report['total']->isZero() ? 0 : 100]));
        $writer->addRow(Row::fromValues(['dont frais sans véhicule', $report['unassigned']->toDecimalString()]));

        $writer->addNewSheetAndMakeItCurrent()->setName('Par véhicule');
        $writer->addRow(Row::fromValues(['Véhicule', 'Agence', 'Leasing / crédit', 'Entretiens', 'Réparations', 'Assurance', 'Autres', 'Immobilisation (j)', 'Total']));

        foreach ($report['vehicles'] as $row) {
            $writer->addRow(Row::fromValues([
                $row['vehicle']->label(), $row['vehicle']->currentAgency->name ?? '',
                $row['financing']->toDecimalString(), $row['maintenance']->toDecimalString(), $row['repairs']->toDecimalString(),
                $row['insurance']->toDecimalString(), $row['other']->toDecimalString(), $row['days'], $row['total']->toDecimalString(),
            ]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Dépenses');
        $writer->addRow(Row::fromValues(['Date', 'Imputation', 'Véhicule', 'Agence', 'Nature', 'Fournisseur', 'N° de pièce', 'HT', 'Taux (%)', 'TVA', 'TTC', 'Statut', 'Motif d\'annulation']));

        $expenses = $this->ledger->query($period, $agencyId, $supplierId)
            ->with(['vehicle', 'agency', 'supplier'])->orderBy('spent_on')->orderBy('id')->get();

        foreach ($expenses as $expense) {
            /** @var Expense $expense */
            $writer->addRow(Row::fromValues([
                Format::date($expense->spent_on), $expense->charge_month->format('m/Y'), $expense->vehicle?->label() ?? 'Frais de l\'agence',
                $expense->agency->name ?? '', $expense->nature->label(), $expense->supplier->name ?? '', $expense->document_number ?? '',
                $expense->amount_excl_tax->toDecimalString(), $expense->tax_rate, $expense->tax_amount->toDecimalString(),
                $expense->amount_incl_tax->toDecimalString(), $expense->status->label(), $expense->cancellation_reason ?? '',
            ]));
        }

        SpreadsheetWriters::close($writer);

        return ['path' => $path, 'name' => 'rapport-couts-'.$period->from->format('Y-m').'-'.$period->kind.'-'.CarbonImmutable::now()->format('Y-m-d-His').'.xlsx'];
    }
}
