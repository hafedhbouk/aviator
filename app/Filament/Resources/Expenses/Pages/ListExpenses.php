<?php

declare(strict_types=1);

namespace App\Filament\Resources\Expenses\Pages;

use App\Domain\Expenses\CostReport;
use App\Domain\Expenses\CostReportExport;
use App\Domain\Expenses\ExpenseLedger;
use App\Domain\Expenses\ExpensePeriod;
use App\Filament\Resources\Expenses\ExpenseForm;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Agency;
use App\Models\Expense;
use App\Models\Supplier;
use App\Models\User;
use App\Settings\StatisticsSettings;
use App\Support\Money\Money;
use App\Support\Ui\Format;
use App\Support\Ui\VehicleIllustration;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Dépenses et fournisseurs (BO-Depenses, docs/ui/ecrans/16) : période (mois, trimestre,
 * année), agence et fournisseur ; total HT de la période (dépenses et financements) ; dépenses de la période avec
 * annulation motivée ; fournisseurs (G-05) ; rapports de coûts (G-08) par nature et par
 * véhicule, financements compris une seule fois, et leur export Excel (CostReport).
 *
 * @phpstan-import-type Report from CostReport
 */
class ListExpenses extends ListRecords
{
    protected static string $resource = ExpenseResource::class;

    protected string $view = 'filament.expenses.index';

    /** @var Report|null */
    private ?array $report = null;

    private ?string $reportKey = null;

    #[Url(as: 'periode')]
    public string $period = 'month';

    #[Url(as: 'mois')]
    public string $month = '';

    #[Url(as: 'agence')]
    public ?int $agency = null;

    #[Url(as: 'fournisseur')]
    public ?int $supplier = null;

    public function mount(): void
    {
        parent::mount();

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month) !== 1) {
            $this->month = CarbonImmutable::today((string) config('app.timezone'))->format('Y-m');
        }
    }

    public function getTitle(): string
    {
        return 'Dépenses par véhicule';
    }

    public function getSubheading(): string
    {
        return 'Suivi de gestion (G-04, G-08) · la comptabilisation reste faite par l\'expert-comptable à partir des exports';
    }

    /**
     * @return array<int, string>
     */
    public function getBreadcrumbs(): array
    {
        return ['Parc', 'Dépenses et fournisseurs'];
    }

    public function expensePeriod(): ExpensePeriod
    {
        return ExpensePeriod::of($this->period, $this->month);
    }

    public function setPeriod(string $period): void
    {
        $this->period = in_array($period, ExpensePeriod::KINDS, true) ? $period : 'month';
        $this->resetPage();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['month', 'agency', 'supplier'], true)) {
            $this->resetPage();
        }
    }

    public function table(Table $table): Table
    {
        return parent::table($table)->modifyQueryUsing(fn (Builder $query): Builder => app(ExpenseLedger::class)
            ->scope($query->with(['vehicle', 'supplier', 'agency', 'maintenanceOrder']), $this->expensePeriod(), $this->agency, $this->supplier));
    }

    /**
     * @return array{label: string, month: string, segments: array<string, string>, total: string}
     */
    public function summary(): array
    {
        $period = $this->expensePeriod();

        return [
            'label' => $period->label(),
            'month' => $period->reference->format('Y-m'),
            'segments' => [
                'month' => ucfirst(ExpensePeriod::of('month', $this->month)->label()),
                'quarter' => 'Trimestre',
                'year' => ExpensePeriod::of('year', $this->month)->label(),
            ],
            'total' => Format::money($this->report()['total']),
        ];
    }

    /**
     * Rapport de coûts de la période (G-08), calculé une fois par jeu de filtres.
     *
     * @return Report
     */
    private function report(): array
    {
        $key = implode('|', [$this->period, $this->month, $this->agency, $this->supplier]);

        if ($this->reportKey !== $key || $this->report === null) {
            $this->report = app(CostReport::class)->build($this->expensePeriod(), $this->agency, $this->supplier);
            $this->reportKey = $key;
        }

        return $this->report;
    }

    /**
     * Barres « par nature » : largeur relative à la plus forte nature.
     *
     * @return list<array{label: string, amount: string, percent: string, width: int}>
     */
    public function natureRows(): array
    {
        $natures = $this->report()['natures'];
        $max = array_reduce($natures, fn (Money $max, array $row): Money => $row['amount']->isGreaterThan($max) ? $row['amount'] : $max, Money::zero());

        return array_map(fn (array $row): array => [
            'label' => $row['label'],
            'amount' => Format::money($row['amount']),
            'percent' => $row['percent'].' %',
            'width' => $max->isZero() ? 0 : $row['amount']->toBigDecimal()->multipliedBy(100)->dividedBy($max->toBigDecimal(), 0, RoundingMode::HalfUp)->toInt(),
        ], $natures);
    }

    /**
     * Coût total par véhicule (G-08), du plus coûteux au moins coûteux.
     *
     * @return list<array{label: string, meta: string, image: array{kind: string, color: string, alt: string}, financing: string, maintenance: string, repairs: string, insurance: string, other: string, days: string, total: string, alert: bool, url: string}>
     */
    public function vehicleRows(): array
    {
        $amount = fn (Money $money): string => $money->isZero() ? '—' : str_replace(' DT', '', Format::money($money));

        return array_map(fn (array $row): array => [
            'label' => $row['vehicle']->brand.' '.$row['vehicle']->model,
            'meta' => $row['vehicle']->plate_number.' · '.($row['vehicle']->currentAgency->name ?? '—'),
            'image' => VehicleIllustration::for($row['vehicle']),
            'financing' => $amount($row['financing']),
            'maintenance' => $amount($row['maintenance']),
            'repairs' => $amount($row['repairs']),
            'insurance' => $amount($row['insurance']),
            'other' => $amount($row['other']),
            'days' => str_replace('.', ',', $row['days']).' j',
            'total' => Format::money($row['total']),
            'alert' => $row['alert'],
            'url' => VehicleResource::getUrl('view', ['record' => $row['vehicle']]),
        ], $this->report()['vehicles']);
    }

    public function unassignedTotal(): ?string
    {
        $unassigned = $this->report()['unassigned'];

        return $unassigned->isZero() ? null : Format::money($unassigned);
    }

    public function repairAlertEnabled(): bool
    {
        return is_numeric(app(StatisticsSettings::class)->repair_alert_threshold);
    }

    /**
     * @return array<int, string>
     */
    public function agencyOptions(): array
    {
        return Agency::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    public function supplierOptions(): array
    {
        return Supplier::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Fournisseurs actifs, et inactifs ayant des dépenses sur la période, avec leur total HT.
     *
     * @return list<array{id: int, name: string, tax_id: string, contact: string, type: string, total: string, active: bool}>
     */
    public function supplierRows(): array
    {
        $totals = app(ExpenseLedger::class)->bySupplier($this->expensePeriod(), $this->agency);

        return Supplier::query()->orderBy('name')->get()
            ->filter(fn (Supplier $supplier): bool => $supplier->is_active || isset($totals[$supplier->id]))
            ->map(fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'tax_id' => $supplier->tax_id !== null ? 'MF '.$supplier->tax_id : '—',
                'contact' => implode(' · ', array_filter([$supplier->address, $supplier->phone, $supplier->email])) ?: '—',
                'type' => Supplier::TYPES[$supplier->type] ?? $supplier->type,
                'total' => Format::money($totals[$supplier->id] ?? Money::zero()),
                'active' => $supplier->is_active,
            ])->values()->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportReport')->label('Exporter le rapport')->color('gray')
                ->visible(fn (): bool => auth()->user()?->can('viewAny', Expense::class) ?? false)
                ->action(function () {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $file = app(CostReportExport::class)->export($actor, $this->expensePeriod(), $this->agency, $this->supplier);

                    return response()->download($file['path'], $file['name'])->deleteFileAfterSend();
                }),
            Action::make('record')->label('+ Dépense')
                ->visible(fn (): bool => auth()->user()?->can('create', Expense::class) ?? false)
                ->modalHeading('Nouvelle dépense')
                ->modalDescription('Transcription de la pièce du fournisseur ; contrôle des doublons (fournisseur, n° de pièce, taux, montant).')
                ->fillForm(fn (): array => [
                    'spent_on' => CarbonImmutable::today()->toDateString(),
                    'charge_month' => CarbonImmutable::today()->startOfMonth()->toDateString(),
                    'agency_id' => $this->agency,
                    'supplier_id' => $this->supplier,
                ])
                ->schema(ExpenseForm::components())->modalWidth('3xl')
                ->action(function (array $data): void {
                    $expense = ExpenseForm::record($data);
                    Notification::make()->success()
                        ->title('Dépense enregistrée : '.Format::money($expense->amount_excl_tax).' HT, imputée sur '.$expense->charge_month->format('m/Y').'.')
                        ->send();
                }),
        ];
    }

    public function createSupplierAction(): Action
    {
        return Action::make('createSupplier')->label('+ Fournisseur')->color('gray')
            ->visible(fn (): bool => auth()->user()?->can('create', Supplier::class) ?? false)
            ->modalHeading('Nouveau fournisseur')
            ->schema(SupplierResource::formComponents())->modalWidth('2xl')
            ->action(function (array $data): void {
                SupplierResource::save(null, $data);
                Notification::make()->success()->title('Fournisseur enregistré.')->send();
            });
    }

    public function editSupplierAction(): Action
    {
        return Action::make('editSupplier')->label('Fiche fournisseur')
            ->modalHeading(fn (array $arguments): string => 'Fournisseur · '.(Supplier::query()->find($arguments['supplier'] ?? 0)->name ?? ''))
            ->visible(fn (): bool => auth()->user()?->can('create', Supplier::class) ?? false)
            ->fillForm(fn (array $arguments): array => Supplier::query()->findOrFail($arguments['supplier'] ?? 0)->only(['type', 'name', 'tax_id', 'phone', 'email', 'address', 'is_active']))
            ->schema(SupplierResource::formComponents())->modalWidth('2xl')
            ->action(function (array $data, array $arguments): void {
                SupplierResource::save(Supplier::query()->findOrFail($arguments['supplier'] ?? 0), $data);
                Notification::make()->success()->title('Fournisseur mis à jour.')->send();
            });
    }
}
