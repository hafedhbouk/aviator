<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\AccountingExport\ExportOverview;
use App\Domain\Statistics\DashboardIndicators;
use App\Domain\Statistics\StatisticsFilter;
use App\Domain\Statistics\StatisticsTab;
use App\Filament\Pages\Dashboard\DashboardBoard;
use App\Filament\Widgets\ApprovalQueue;
use App\Models\User;
use App\Models\VehicleCategory;
use App\Support\Authorization\Role;
use Carbon\CarbonImmutable;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use Throwable;

/**
 * Tableau de bord du super admin (BO-Dashboard-SA, file d'approbations) et de l'admin du
 * siège (BO-Dashboard-Admin, « À traiter au siège »), avec les indicateurs du mois choisi
 * (fiche UI 10, phase 9 lot L8) : filtres Mois, Année, Catégorie, Comparer à N-1. Les
 * indicateurs viennent de App\Domain\Statistics\DashboardIndicators ; chaque carte est lue
 * à part et une erreur n'emporte que sa carte (« Indicateur indisponible · Réessayer »).
 */
class Dashboard extends BaseDashboard
{
    /** Années proposées dans le filtre, année en cours comprise (historique de l'agrégat, D79). */
    public const YEARS = 5;

    #[Url(as: 'mois')]
    public ?int $month = null;

    #[Url(as: 'annee')]
    public ?int $year = null;

    #[Url(as: 'categorie')]
    public ?int $category = null;

    #[Url(as: 'n1')]
    public bool $compare = true;

    private ?DashboardBoard $board = null;

    /** @var array<string, mixed> */
    private array $cards = [];

    public function mount(): void
    {
        $this->normaliseFilters();
    }

    public function updated(string $property): void
    {
        $this->normaliseFilters();
        $this->cards = [];
    }

    public function board(): DashboardBoard
    {
        return $this->board ??= new DashboardBoard;
    }

    public function selectedMonth(): CarbonImmutable
    {
        return CarbonImmutable::create((int) $this->year, (int) $this->month, 1, 0, 0, 0, (string) config('app.timezone'));
    }

    /** Filtre du mois choisi, toutes agences de la portée de l'utilisateur. */
    public function filter(): StatisticsFilter
    {
        $month = $this->selectedMonth();

        return new StatisticsFilter($month, $month, categoryId: $this->category);
    }

    public function getSubheading(): string|Htmlable|null
    {
        $month = $this->selectedMonth()->locale('fr');
        $label = 'Vue d’ensemble des agences · '.$month->isoFormat('MMMM YYYY');

        return $this->compare ? $label.', comparé à '.$month->subYear()->isoFormat('MMMM YYYY') : $label;
    }

    /**
     * Lecture d'une carte, une fois par rendu ; une exception est signalée (report) et la carte
     * affiche son état d'erreur, le reste de la page reste utilisable.
     */
    public function card(string $name): mixed
    {
        if (array_key_exists($name, $this->cards)) {
            return $this->cards[$name];
        }

        try {
            $value = $this->readCard($name);
        } catch (Throwable $exception) {
            report($exception);
            $value = null;
        }

        return $this->cards[$name] = $value;
    }

    /** « Réessayer » d'une carte en erreur : nouvelle lecture au prochain rendu. */
    public function retry(): void
    {
        $this->cards = [];
    }

    /** @return array<int, string> */
    public function monthOptions(): array
    {
        $options = [];
        for ($month = 1; $month <= 12; $month++) {
            $options[$month] = ucfirst((string) CarbonImmutable::create(2000, $month, 1)->locale('fr')->monthName);
        }

        return $options;
    }

    /** @return list<int> */
    public function yearOptions(): array
    {
        $current = $this->today()->year;

        return range($current, $current - self::YEARS + 1);
    }

    /** @return array<int, string> */
    public function categoryOptions(): array
    {
        return VehicleCategory::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Lien vers « Statistiques » sur le mois choisi (clic sur une tuile ou une agence), si
     * l'utilisateur y a accès.
     *
     * @param  array<string, mixed>  $query
     */
    public function statisticsUrl(StatisticsTab $tab, array $query = []): ?string
    {
        if (! StatisticsPage::canAccess()) {
            return null;
        }

        return StatisticsPage::getUrl([
            'tab' => $tab->value,
            'period' => 'm:'.$this->selectedMonth()->format('Y-m'),
            'category' => $this->category,
            'compare' => $this->compare,
            ...$query,
        ]);
    }

    /**
     * @return list<class-string>
     */
    public function getWidgets(): array
    {
        return [ApprovalQueue::class];
    }

    public function content(Schema $schema): Schema
    {
        $user = auth()->user();

        return $schema->components([
            View::make('filament.pages.dashboard-filters'),
            $this->getWidgetsContentComponent(),
            View::make('filament.pages.dashboard-cards')->viewData(fn (): array => [
                'board' => $this->board(),
                'page' => $this,
                'headOffice' => $user instanceof User && $user->profile() === Role::Admin,
            ]),
        ]);
    }

    private function readCard(string $name): mixed
    {
        $indicators = app(DashboardIndicators::class);
        $filter = $this->filter();

        return match ($name) {
            'summary' => $indicators->summary($filter, $this->compare),
            'revenue' => $indicators->monthlyRevenue($filter, $this->compare),
            'agencies' => $indicators->agencies($filter),
            'fleet' => $indicators->fleetToday($this->category),
            'profitability' => $indicators->profitability($filter),
            'deadlines' => $this->board()->deadlines(),
            'exports' => app(ExportOverview::class)->dashboard(),
            'installments' => $this->board()->monthInstallments(),
            'unpaid' => $this->board()->unpaidByAgency(),
            default => null,
        };
    }

    /** Mois et année valides, jamais dans le futur ; catégorie existante ou aucune. */
    private function normaliseFilters(): void
    {
        $today = $this->today();
        $years = $this->yearOptions();

        $this->year = in_array($this->year, $years, true) ? $this->year : $today->year;
        $this->month = $this->month !== null && $this->month >= 1 && $this->month <= 12 ? $this->month : $today->month;

        if ($this->selectedMonth()->greaterThan($today->startOfMonth())) {
            $this->month = $today->month;
        }

        if ($this->category !== null && ! VehicleCategory::query()->whereKey($this->category)->exists()) {
            $this->category = null;
        }
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('app.timezone'));
    }
}
