<?php

declare(strict_types=1);

namespace App\Filament\Resources\MaintenanceOrders\Pages;

use App\Domain\Maintenance\Actions\PlanMaintenanceOrder;
use App\Enums\MaintenanceType;
use App\Enums\VehicleStatus;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceScreens;
use App\Models\MaintenancePlan;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Nouvelle intervention (BO-Intervention, G-02) : véhicule parmi ceux que l'utilisateur
 * voit (localisés dans ses agences pour l'agent), type, fournisseur, dates, description.
 * Enregistrée par PlanMaintenanceOrder, qui occupe le véhicule dans le planning (G-03).
 */
class CreateMaintenanceOrder extends CreateRecord
{
    protected static string $resource = MaintenanceOrderResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string
    {
        return 'Nouvelle intervention';
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [MaintenanceOrderResource::getUrl() => 'Maintenance et sinistres', 'Nouvelle intervention'];
    }

    protected function fillForm(): void
    {
        $now = CarbonImmutable::now()->timezone((string) config('app.timezone'))->startOfHour()->addHour();

        $plan = $this->requestedPlan();

        $this->form->fill([
            'vehicle_id' => $plan !== null ? $plan->vehicle_id : (request()->integer('vehicle') ?: null),
            'type' => $plan !== null ? MaintenanceType::Preventive->value : MaintenanceType::Repair->value,
            'maintenance_plan_id' => $plan?->id,
            'planned_start_at' => $now->toDateTimeString(),
            'planned_end_at' => $now->addDay()->toDateTimeString(),
            'description' => $plan !== null ? "Entretien préventif : {$plan->label}" : null,
        ]);
    }

    /**
     * Intervention depuis une échéance (G-01, D77) : plan actif d'un véhicule visible.
     */
    private function requestedPlan(): ?MaintenancePlan
    {
        $id = request()->integer('plan');
        $plan = $id > 0 ? MaintenancePlan::query()->where('active', true)->find($id) : null;

        return $plan !== null && (auth()->user()?->can('view', $plan) ?? false) ? $plan : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Intervention (G-02)')->columnSpanFull()->columns(['default' => 1, 'md' => 2, 'xl' => 4])->schema([
                Select::make('vehicle_id')->label('Véhicule')->required()->searchable()->columnSpanFull()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('maintenance_plan_id', null))
                    ->options(fn (): array => Vehicle::query()
                        ->where('status', '!=', VehicleStatus::Retired->value)
                        ->orderBy('plate_number')
                        ->get()
                        ->filter(fn (Vehicle $vehicle): bool => auth()->user()?->can('view', $vehicle) ?? false)
                        ->mapWithKeys(fn (Vehicle $vehicle): array => [$vehicle->id => $vehicle->label()])
                        ->all()),
                Select::make('type')->label('Type')->required()->live()
                    ->options(collect(MaintenanceType::cases())->mapWithKeys(fn (MaintenanceType $type): array => [$type->value => $type->label()])->all()),
                Select::make('maintenance_plan_id')->label('Plan d’entretien (G-01)')
                    ->visible(fn (Get $get): bool => $get('type') === MaintenanceType::Preventive->value)
                    ->options(fn (Get $get): array => MaintenancePlan::query()
                        ->where('vehicle_id', (int) $get('vehicle_id'))->where('active', true)
                        ->orderBy('label')->pluck('label', 'id')->all())
                    ->helperText('À la fin de l’intervention, le plan repart de cet entretien.'),
                Select::make('supplier_id')->label('Fournisseur')->searchable()
                    ->options(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                DateTimePicker::make('planned_start_at')->label('Début')->required()->seconds(false),
                DateTimePicker::make('planned_end_at')->label('Fin prévue')->required()->seconds(false)->after('planned_start_at'),
                Textarea::make('description')->label('Description')->required()->minLength(PlanMaintenanceOrder::MIN_DESCRIPTION_LENGTH)->rows(3)->columnSpanFull(),
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        return MaintenanceScreens::run(fn () => app(PlanMaintenanceOrder::class)->handle($data, $actor)->order);
    }

    protected function getRedirectUrl(): string
    {
        return MaintenanceOrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Intervention enregistrée : le véhicule est retiré du planning sur la période (G-03).';
    }
}
