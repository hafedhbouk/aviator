<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Statistics\CustomersReport;
use App\Domain\Statistics\Profitability;
use App\Domain\Statistics\StatisticsBoard;
use App\Domain\Statistics\StatisticsExport;
use App\Domain\Statistics\StatisticsFilter;
use App\Domain\Statistics\StatisticsPeriod;
use App\Domain\Statistics\StatisticsTab;
use App\Enums\FinancingMode;
use App\Models\Agency;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Support\Authorization\Permission;
use App\Support\Ui\StatisticsView;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * « Statistiques » (module I, fiche UI 17, D79 à D84) : coque commune (onglets, filtres,
 * comparaison N-1, tuiles avec ⓘ, « Calculé le … », « Recalculer ») et quatre onglets.
 * Indicateurs lus par App\Domain\Statistics (StatisticsBoard) ; rien n'est calculé dans la
 * vue. Utilisateur d'agence : « Activité et agences » seul, limité à ses agences (D83) ;
 * un autre onglet demandé dans l'adresse est refusé (403).
 */
class StatisticsPage extends Page
{
    protected string $view = 'filament.pages.statistics';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Statistiques';

    protected static ?string $title = 'Statistiques';

    protected static ?string $slug = 'statistiques';

    #[Url]
    public ?string $tab = null;

    #[Url]
    public ?string $period = null;

    #[Url]
    public ?int $agency = null;

    #[Url]
    public ?int $category = null;

    #[Url]
    public ?int $vehicle = null;

    #[Url]
    public ?string $financing = null;

    #[Url]
    public bool $compare = true;

    #[Url]
    public string $sort = 'profitability';

    /** Indicateur de la comparaison des agences (I-14). */
    #[Url]
    public string $metric = 'utilisation';

    /** @var array<string, mixed>|null */
    private ?array $data = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && StatisticsTab::available($user) !== [];
    }

    public function mount(): void
    {
        $this->guardTab();
        $this->normaliseFilters();
    }

    public function updatedTab(): void
    {
        $this->guardTab();
    }

    public function updated(string $property): void
    {
        $this->data = null;

        if (in_array($property, ['agency', 'category', 'vehicle', 'financing', 'period', 'sort', 'metric'], true)) {
            $this->normaliseFilters();
        }
    }

    public function currentTab(): StatisticsTab
    {
        return StatisticsTab::from((string) $this->tab);
    }

    /** @return list<StatisticsTab> */
    public function tabs(): array
    {
        return StatisticsTab::available($this->actor());
    }

    public function statisticsPeriod(): StatisticsPeriod
    {
        return StatisticsPeriod::fromKey($this->period);
    }

    public function filter(): StatisticsFilter
    {
        return $this->statisticsPeriod()->filter($this->agency, $this->category, $this->vehicle, FinancingMode::tryFrom((string) $this->financing));
    }

    /**
     * Données de l'onglet affiché (une seule lecture par rendu).
     *
     * @return array<string, mixed>
     */
    public function data(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }

        $board = app(StatisticsBoard::class);
        $filter = $this->filter();

        return $this->data = match ($this->currentTab()) {
            StatisticsTab::Profitability => $board->profitability($filter, $this->compare, $this->sort),
            StatisticsTab::Activity => $board->activity($filter, $this->compare),
            StatisticsTab::Charges => $board->charges($filter, $this->compare),
            StatisticsTab::Customers => $board->customers($filter, $this->compare),
        };
    }

    public function computedAt(): ?CarbonImmutable
    {
        return app(StatisticsBoard::class)->computedAt($this->filter());
    }

    public function canRecompute(): bool
    {
        return $this->actor()->checkPermissionTo(Permission::StatisticsView->value);
    }

    /** « Recalculer » (D79) : un recalcul par mois de la période, traité par la file. */
    public function recompute(): void
    {
        try {
            $months = app(StatisticsBoard::class)->requestRecompute($this->actor(), $this->filter());
        } catch (AuthorizationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()
            ->title($months > 1 ? "Recalcul demandé pour {$months} mois." : 'Recalcul demandé pour 1 mois.')
            ->body('Il est traité par la file dans les prochaines minutes ; actualisez ensuite la page.')
            ->send();
    }

    /**
     * @return array<string, string>
     */
    public function periodOptions(): array
    {
        return StatisticsPeriod::options();
    }

    /**
     * Agences proposées : toutes pour le siège, les siennes pour l'utilisateur d'agence.
     *
     * @return array<int, string>
     */
    public function agencyOptions(): array
    {
        $user = $this->actor();

        return Agency::query()
            ->when(! $user->canActOnAllAgencies(), fn ($query) => $query->whereKey($user->authorizedAgencyIds()))
            ->orderBy('code')->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    public function categoryOptions(): array
    {
        return VehicleCategory::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Véhicules de la portée de l'utilisateur, de l'agence et de la catégorie choisies.
     *
     * @return array<int, string>
     */
    public function vehicleOptions(): array
    {
        return Vehicle::query()
            ->when($this->agency !== null, fn ($query) => $query->where('current_agency_id', $this->agency))
            ->when($this->category !== null, fn ($query) => $query->where('vehicle_category_id', $this->category))
            ->orderBy('plate_number')->get()
            ->mapWithKeys(fn (Vehicle $vehicle): array => [$vehicle->id => $vehicle->label()])->all();
    }

    /** @return array<string, string> */
    public function financingOptions(): array
    {
        return collect(FinancingMode::cases())->mapWithKeys(fn (FinancingMode $mode): array => [$mode->value => $mode->label()])->all();
    }

    public function getSubheading(): string|Htmlable|null
    {
        $period = $this->statisticsPeriod();
        $compared = $this->compare ? ' · comparé à '.$period->previousLabel() : '';

        return match ($this->currentTab()) {
            StatisticsTab::Profitability => 'Estimations de gestion, pas des résultats comptables · formule et source de chaque indicateur au survol de ⓘ',
            StatisticsTab::Activity => $period->label().$compared.' · un utilisateur d\'agence ne voit que les chiffres de son agence',
            StatisticsTab::Charges => 'Charges par véhicule et engagements de financement · chaque charge est comptée une seule fois, dans son mois (RG-17)',
            StatisticsTab::Customers => 'Agrégats de la période · le classement des meilleurs clients n\'affiche aucune coordonnée (D83)',
        };
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return ['Pilotage', 'Statistiques', $this->currentTab()->label()];
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportTopCustomers')->label('Exporter les meilleurs clients')->color('gray')
                ->visible(fn (): bool => $this->currentTab() === StatisticsTab::Customers
                    && $this->actor()->checkPermissionTo(Permission::StatisticsExportCustomers->value))
                ->requiresConfirmation()
                ->modalHeading('Exporter le classement nominatif ?')
                ->modalDescription('Le fichier contient le nom des clients : l\'export est inscrit au journal des accès aux données clients (D83).')
                ->modalSubmitActionLabel('Exporter')
                ->action(fn (): ?BinaryFileResponse => $this->download(fn (): array => app(CustomersReport::class)->exportTopCustomers($this->actor(), $this->filter()))),
            Action::make('export')->label('Exporter en Excel')->color('gray')
                ->visible(fn (): bool => $this->actor()->checkPermissionTo(Permission::StatisticsExport->value))
                ->action(fn (): ?BinaryFileResponse => $this->download(fn (): array => app(StatisticsExport::class)
                    ->export($this->actor(), $this->currentTab(), $this->statisticsPeriod(), $this->filter(), $this->compare, $this->sort))),
        ];
    }

    /**
     * @param  callable(): array{path: string, name: string}  $build
     */
    private function download(callable $build): ?BinaryFileResponse
    {
        try {
            $file = $build();
        } catch (AuthorizationException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return null;
        }

        return response()->download($file['path'], $file['name'])->deleteFileAfterSend();
    }

    /**
     * Onglet absent ou non autorisé : le premier onglet ouvert si aucun n'est demandé,
     * un refus (403) si l'adresse en demande un autre.
     */
    private function guardTab(): void
    {
        $tabs = $this->tabs();
        abort_if($tabs === [], 403);

        if ($this->tab === null || $this->tab === '') {
            $this->tab = $tabs[0]->value;

            return;
        }

        $tab = StatisticsTab::tryFrom($this->tab);
        abort_unless($tab !== null && in_array($tab, $tabs, true), 403);
    }

    /** Un filtre hors de la portée de l'utilisateur (agence, véhicule) est retiré. */
    private function normaliseFilters(): void
    {
        $this->period = $this->statisticsPeriod()->key();
        $this->sort = in_array($this->sort, Profitability::SORTS, true) ? $this->sort : 'profitability';
        $this->metric = array_key_exists($this->metric, StatisticsView::AGENCY_METRICS) ? $this->metric : 'utilisation';
        $this->financing = FinancingMode::tryFrom((string) $this->financing)?->value;

        if ($this->agency !== null && ! array_key_exists($this->agency, $this->agencyOptions())) {
            $this->agency = null;
        }

        if ($this->category !== null && ! array_key_exists($this->category, $this->categoryOptions())) {
            $this->category = null;
        }

        if ($this->vehicle !== null && ! array_key_exists($this->vehicle, $this->vehicleOptions())) {
            $this->vehicle = null;
        }

        $this->data = null;
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
