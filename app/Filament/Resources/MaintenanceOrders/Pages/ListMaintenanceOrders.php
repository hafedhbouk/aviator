<?php

declare(strict_types=1);

namespace App\Filament\Resources\MaintenanceOrders\Pages;

use App\Domain\Maintenance\MaintenanceOverview;
use App\Domain\Maintenance\PreventiveDue;
use App\Enums\MaintenanceOrderStatus;
use App\Enums\MaintenanceType;
use App\Enums\UnavailabilityReason;
use App\Filament\Resources\Incidents\IncidentResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Models\Agency;
use App\Models\Incident;
use App\Models\MaintenanceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Ui\Format;
use App\Support\Ui\PresentsStatus;
use App\Support\Ui\Tone;
use App\Support\Ui\VehicleIllustration;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

/**
 * Maintenance et sinistres (BO-Maintenance, docs/ui/ecrans/16) : tuiles, véhicules
 * immobilisés (G-07), entretiens planifiés (G-01), interventions et sinistres filtrés par
 * pastille. Portée de l'utilisateur (AgencyScope, RG-13) ; tout est lu par
 * MaintenanceOverview, la page ne fait que mettre en forme.
 */
class ListMaintenanceOrders extends ListRecords
{
    protected static string $resource = MaintenanceOrderResource::class;

    protected string $view = 'filament.maintenance.overview';

    #[Url(as: 'onglet')]
    public string $kind = 'all';

    /** @var array<int, Vehicle>|null */
    private ?array $vehicles = null;

    public function getTitle(): string
    {
        return 'Maintenance et sinistres';
    }

    public function getSubheading(): string
    {
        $actor = auth()->user();
        $scope = $actor instanceof User && $actor->canActOnAllAgencies()
            ? Agency::query()->count().' agences'
            : 'Agence de '.implode(', ', Agency::query()->whereIn('id', $actor instanceof User ? $actor->authorizedAgencyIds() : [])->orderBy('name')->pluck('name')->all());

        return $scope.' · un véhicule en intervention n\'est pas réservable (G-03)';
    }

    /**
     * @return array<int, string>
     */
    public function getBreadcrumbs(): array
    {
        return ['Parc', 'Maintenance et sinistres'];
    }

    public function setKind(string $kind): void
    {
        $this->kind = in_array($kind, MaintenanceOverview::KINDS, true) ? $kind : 'all';
    }

    /**
     * @return array<int, Vehicle>
     */
    private function vehicles(): array
    {
        return $this->vehicles ??= app(MaintenanceOverview::class)->vehicles();
    }

    /**
     * @return list<array{label: string, value: string, note: string, tone: Tone}>
     */
    public function tiles(): array
    {
        $overview = app(MaintenanceOverview::class);
        $today = CarbonImmutable::today((string) config('app.timezone'));
        $immobilised = $overview->immobilised($this->vehicles());
        $plans = $overview->plans($this->vehicles(), $today);
        $overdue = array_values(array_filter($plans, fn (PreventiveDue $due): bool => $due->isOverdue()));
        $soon = array_filter($plans, fn (PreventiveDue $due): bool => $due->isSoon());
        $incidents = $overview->openIncidents();
        $month = ucfirst($today->locale('fr')->translatedFormat('F'));

        return [
            ['label' => 'Véhicules immobilisés', 'value' => (string) count($immobilised), 'note' => str_replace('.', ',', $overview->daysThisMonth($this->vehicles())).' jours cumulés en '.mb_strtolower($month), 'tone' => Tone::Warning],
            ['label' => count($overdue) > 1 ? 'Entretiens en retard' : 'Entretien en retard', 'value' => (string) count($overdue),
                'note' => $overdue !== [] ? $this->vehicles()[$overdue[0]->plan->vehicle_id]->label().' · '.$overdue[0]->gapLabel() : 'aucun', 'tone' => Tone::Danger],
            ['label' => 'Entretiens sous '.(int) config('aviator.maintenance.upcoming_days', 30).' jours', 'value' => (string) count($soon), 'note' => 'par kilométrage ou date', 'tone' => Tone::Info],
            ['label' => $incidents > 1 ? 'Sinistres ouverts' : 'Sinistre ouvert', 'value' => (string) $incidents, 'note' => 'expertise ou indemnisation attendue', 'tone' => Tone::Danger],
        ];
    }

    /**
     * @return list<array{label: string, meta: string, status: PresentsStatus, days: string, until: string, image: array{kind: string, color: string, alt: string}, url: string|null}>
     */
    public function immobilisedRows(): array
    {
        $rows = [];

        foreach (app(MaintenanceOverview::class)->immobilised($this->vehicles()) as $item) {
            $period = $item['period'];
            $vehicle = $item['vehicle'];
            $order = $item['order'];

            $meta = $order !== null
                ? implode(' · ', array_filter([$order->type->label(), Str::limit($order->description, 40), $order->supplier?->name]))
                : implode(' · ', array_filter([$period->reason->label(), $period->detail]));

            $rows[] = [
                'label' => $vehicle->label(),
                'meta' => $meta.' · '.($vehicle->currentAgency->name ?? '—'),
                'status' => $vehicle->status,
                'days' => str_replace('.', ',', $period->days).' j',
                'until' => $order !== null
                    ? 'retour prévu le '.Format::date($order->planned_end_at)
                    : ($period->reason === UnavailabilityReason::Incident ? 'jusqu\'à l\'expertise' : 'date de levée inconnue'),
                'image' => VehicleIllustration::for($vehicle),
                'url' => $order !== null ? MaintenanceOrderResource::getUrl('view', ['record' => $order]) : null,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{title: string, due: string, tone: Tone, percent: int, bar: string, meta: string}>
     */
    public function planRows(): array
    {
        $today = CarbonImmutable::today((string) config('app.timezone'));
        $rows = [];

        foreach (app(MaintenanceOverview::class)->plans($this->vehicles(), $today) as $due) {
            $vehicle = $this->vehicles()[$due->plan->vehicle_id];
            $tone = $due->isOverdue() ? Tone::Danger : ($due->isSoon() ? Tone::Warning : Tone::Success);
            $meta = array_filter([
                $due->dueMileage !== null ? 'Prévu à '.Format::km($due->dueMileage).' · actuel '.Format::km($vehicle->mileage) : 'Par date',
                $due->dueOn !== null && $due->dueMileage !== null ? 'ou le '.Format::date($due->dueOn) : null,
                $vehicle->currentAgency?->name,
            ]);

            $rows[] = [
                'title' => $vehicle->label().' · '.$due->plan->label,
                'due' => ($due->isOverdue() ? '! ' : '').$due->gapLabel(),
                'tone' => $tone,
                'percent' => $due->isOverdue() ? 100 : $due->progressPercent($today),
                'bar' => match ($tone) {
                    Tone::Danger => 'bg-danger',
                    Tone::Warning => 'bg-warning',
                    default => 'bg-success',
                },
                'meta' => implode(' · ', $meta),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{date: string, title: string, meta: string, amount: string, status: PresentsStatus, url: string}>
     */
    public function operationRows(): array
    {
        $rows = [];

        foreach (app(MaintenanceOverview::class)->operations($this->kind) as $item) {
            if ($item instanceof Incident) {
                $rows[] = [
                    'date' => Format::date($item->occurred_at),
                    'title' => $item->number.' · '.$item->vehicle->label(),
                    'meta' => implode(' · ', array_filter([$item->location, $item->insurer?->name, $item->agency->name ?? null])),
                    'amount' => $item->indemnified_amount !== null
                        ? Format::money($item->indemnified_amount).' / '.Format::money($item->estimated_amount)
                        : ($item->estimated_amount !== null ? 'estimé '.Format::money($item->estimated_amount) : '—'),
                    'status' => $item->status,
                    'url' => IncidentResource::getUrl('view', ['record' => $item]),
                ];

                continue;
            }

            /** @var MaintenanceOrder $item */
            $rows[] = [
                'date' => Format::date($item->started_at ?? $item->planned_start_at),
                'title' => $item->number.' · '.($item->plan !== null ? $item->plan->label : $item->type->label()).' · '.$item->vehicle->label(),
                'meta' => implode(' · ', array_filter([
                    $item->contract !== null ? 'Retour du contrat '.$item->contract->number : ($item->type === MaintenanceType::Preventive ? 'Entretien préventif' : null),
                    $item->supplier?->name,
                    $item->agency->name ?? null,
                ])),
                'amount' => $item->amount !== null
                    ? Format::money($item->amount)
                    : (in_array($item->status, [MaintenanceOrderStatus::Planned, MaintenanceOrderStatus::InProgress], true) ? 'devis attendu' : '—'),
                'status' => $item->status,
                'url' => MaintenanceOrderResource::getUrl('view', ['record' => $item]),
            ];
        }

        return $rows;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('incident')->label('Déclarer un sinistre')->color('gray')
                ->visible(fn (): bool => auth()->user()?->can('create', Incident::class) ?? false)
                ->url(IncidentResource::getUrl('create')),
            CreateAction::make()->label('+ Nouvelle intervention'),
        ];
    }
}
