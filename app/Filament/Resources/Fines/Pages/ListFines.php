<?php

declare(strict_types=1);

namespace App\Filament\Resources\Fines\Pages;

use App\Domain\Fines\FineRegister;
use App\Filament\Resources\Fines\FineResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Settings\FleetSettings;
use App\Support\Ui\Format;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/**
 * Registre des amendes (lot E6) : chiffres en sous-titre (FineRegister), tableau filtrable
 * par état, recherche et agence.
 */
class ListFines extends ListRecords
{
    protected static string $resource = FineResource::class;

    public function getTitle(): string
    {
        return 'Amendes';
    }

    public function getSubheading(): string
    {
        $summary = app(FineRegister::class)->summary();
        $days = app(FleetSettings::class)->fines_alert_days;

        return $summary['pending'].' à traiter · '.$summary['due_soon'].' à échéance dans '.$days.' jours ou moins · '
            .Format::money($summary['charged']).' à la charge d’Aviator';
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Parc', 'Amendes'];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('+ Nouvelle amende'),
        ];
    }
}
