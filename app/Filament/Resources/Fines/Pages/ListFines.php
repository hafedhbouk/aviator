<?php

declare(strict_types=1);

namespace App\Filament\Resources\Fines\Pages;

use App\Domain\Fines\FineRegister;
use App\Domain\Fines\FineYearBoard;
use App\Filament\Resources\Fines\FineResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Settings\FleetSettings;
use App\Support\Authorization\Permission;
use App\Support\Ui\Format;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\Url;

/**
 * Registre des amendes (lot E6) : chiffres en sous-titre (FineRegister), tableau de l'année
 * (lot C4, FineYearBoard), puis tableau filtrable par état, recherche et agence. Clients
 * récidivistes : siège seulement (fleet.manage), et seulement si le paramètre est activé (Q149).
 */
class ListFines extends ListRecords
{
    protected static string $resource = FineResource::class;

    protected string $view = 'filament.fines.index';

    #[Url(as: 'annee')]
    public ?int $year = null;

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
     * @return list<int>
     */
    public function yearOptions(): array
    {
        return app(FineYearBoard::class)->years();
    }

    /**
     * Tableau de l'année choisie (année en cours par défaut ; une année hors liste revient à celle-ci).
     *
     * @return array{
     *     title: string,
     *     tiles: list<array{label: string, value: string, tone: string|null}>,
     *     agencies: list<array{agency: string, count: int, pending: int, due_soon: int, charged: string}>,
     *     repeat_offenders: list<array{customer: string, count: int, fines: list<string>}>|null,
     * }
     */
    public function board(): array
    {
        $years = $this->yearOptions();
        $year = in_array($this->year, $years, true) ? (int) $this->year : $years[0];
        $siege = auth()->user()?->can(Permission::FleetManage->value) ?? false;
        $board = app(FineYearBoard::class)->for($year, $siege);
        $days = app(FleetSettings::class)->fines_alert_days;

        return [
            'title' => 'Amendes · '.$year.' · '.($siege ? 'toutes agences' : 'vos agences'),
            'tiles' => [
                ['label' => 'Amendes de l’année', 'value' => (string) $board['total']['count'], 'tone' => null],
                ['label' => 'À traiter', 'value' => (string) $board['total']['pending'], 'tone' => $board['total']['pending'] > 0 ? 'info' : null],
                ['label' => '▲ Échéance proche ou dépassée ('.$days.' j)', 'value' => (string) $board['total']['due_soon'], 'tone' => $board['total']['due_soon'] > 0 ? 'warning' : null],
                ['label' => 'À la charge d’Aviator', 'value' => Format::money($board['total']['charged']), 'tone' => null],
            ],
            'agencies' => array_map(fn (array $row): array => ['charged' => Format::money($row['charged'])] + $row, $board['agencies']),
            'repeat_offenders' => $board['repeat_offenders'],
        ];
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
