<?php

declare(strict_types=1);

namespace App\Filament\Resources\Vehicles\Pages;

use App\Domain\Fleet\Renewal\Actions\RecordResaleEstimate;
use App\Domain\Fleet\Renewal\FleetRenewal;
use App\Domain\Fleet\Renewal\RenewalDecision;
use App\Domain\Fleet\Renewal\RenewalReport;
use App\Domain\Statistics\VehicleProfitabilitySheet;
use App\Enums\FinancingMode;
use App\Enums\VehicleStatus;
use App\Filament\Forms\AmountField;
use App\Filament\Pages\FleetRenewalPage;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Filament\Resources\VehicleFinancings\VehicleFinancingResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\User;
use App\Models\Vehicle;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Fiche de décision « Quand céder » d'un véhicule (avenant « Évolutions du parc », lot E8,
 * D145) : seuils, tendance sur 24 mois et par année, « garder un an ou céder maintenant »
 * (véhicule acheté), fin de leasing (leasing en cours). Lecture seule, sauf la saisie des prix
 * de revente par le super admin (Q137). Réservée aux profils qui voient la rentabilité.
 * Données : FleetRenewal et RenewalDecision ; aucun calcul dans la vue.
 */
class VehicleRenewal extends Page
{
    use InteractsWithRecord;

    protected static string $resource = VehicleResource::class;

    protected string $view = 'filament.vehicles.renewal';

    /** @var array<string, mixed> */
    private array $cache = [];

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(VehicleProfitabilitySheet::visibleTo(auth()->user()) && (auth()->user()?->can('view', $this->record) ?? false), 403);
    }

    public function vehicle(): Vehicle
    {
        /** @var Vehicle $vehicle */
        $vehicle = $this->getRecord();

        return $vehicle->loadMissing(['currentAgency', 'category']);
    }

    public function getTitle(): string|Htmlable
    {
        $vehicle = $this->vehicle();
        $agency = $vehicle->currentAgency?->name;

        return trim($vehicle->brand.' '.$vehicle->model).' · '.$vehicle->plate_number.($agency !== null ? ' · agence de '.$agency : '');
    }

    public function report(): RenewalReport
    {
        return $this->cache['report'] ??= app(FleetRenewal::class)->for($this->vehicle());
    }

    /**
     * @return array<string, mixed>
     */
    public function trend(): array
    {
        return $this->cache['trend'] ??= app(RenewalDecision::class)->trend($this->vehicle());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function keepOrSell(): ?array
    {
        return $this->cache['keep'] ??= app(RenewalDecision::class)->keepOrSell($this->vehicle());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function leaseEnd(): ?array
    {
        return $this->cache['lease'] ??= app(RenewalDecision::class)->leaseEnd($this->vehicle());
    }

    public function financingUrl(): ?string
    {
        $leasing = $this->report()->leasing;

        return $leasing !== null && (auth()->user()?->can('view', $leasing) ?? false)
            ? VehicleFinancingResource::getUrl('view', ['record' => $leasing])
            : null;
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            VehicleResource::getUrl() => 'Véhicules',
            FleetRenewalPage::getUrl() => 'Renouvellement du parc',
            $this->vehicle()->plate_number,
        ];
    }

    protected function getHeaderActions(): array
    {
        $actor = function (): User {
            $user = auth()->user();
            abort_unless($user instanceof User, 403);

            return $user;
        };

        return [
            Action::make('resaleEstimate')->label('Saisir les prix de revente')->color('gray')
                ->visible(fn (): bool => RecordResaleEstimate::allowed(auth()->user())
                    && $this->vehicle()->status !== VehicleStatus::Retired
                    && $this->vehicle()->financing_mode !== FinancingMode::Leasing)
                ->modalDescription('Prix estimés par la direction, sans fiscalité de la cession. Chaque saisie est gardée ; la plus récente sert à la comparaison.')
                ->fillForm(function (): array {
                    $estimate = RenewalDecision::latestEstimate($this->vehicle());

                    return $estimate === null ? [] : [
                        'now_amount' => $estimate->now_amount->toDecimalString(),
                        'in_twelve_months_amount' => $estimate->in_twelve_months_amount->toDecimalString(),
                    ];
                })
                ->schema([
                    AmountField::make('now_amount')->label('Revente estimée aujourd\'hui')->required(),
                    AmountField::make('in_twelve_months_amount')->label('Revente estimée dans 12 mois')->required(),
                    Textarea::make('note')->label('Source ou précision')->maxLength(RecordResaleEstimate::MAX_NOTE_LENGTH)->rows(2),
                ])
                ->action(function (array $data) use ($actor): void {
                    MaintenanceScreens::run(fn () => app(RecordResaleEstimate::class)->handle($this->vehicle(), $data, $actor()));
                    $this->cache = [];
                    Notification::make()->success()->title('Prix de revente enregistrés.')->send();
                }),
            Action::make('vehicle')->label('Fiche du véhicule')->color('gray')
                ->url(fn (): string => VehicleResource::getUrl('view', ['record' => $this->vehicle()])),
        ];
    }
}
