<?php

declare(strict_types=1);

namespace App\Filament\Resources\Transfers\Pages;

use App\Domain\Transfers\TransferMonthBoard;
use App\Filament\Resources\Transfers\TransferResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\User;
use App\Support\Authorization\Permission;
use App\Support\Ui\Format;
use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\Url;

/**
 * Suivi des transferts (lot E7) : demandés, accordés, en route, reçus ; tableau du mois au-dessus
 * (complément « Évolutions du parc », lot C5f, TransferMonthBoard).
 */
class ListTransfers extends ListRecords
{
    protected static string $resource = TransferResource::class;

    protected string $view = 'filament.transfers.index';

    #[Url(as: 'mois')]
    public ?string $month = null;

    public function getTitle(): string
    {
        return 'Transferts entre agences';
    }

    /**
     * Mois proposés, du plus récent au plus ancien : valeur « AAAA-MM » ⇒ « décembre 2026 ».
     *
     * @return array<string, string>
     */
    public function monthOptions(): array
    {
        $options = [];

        foreach (app(TransferMonthBoard::class)->months($this->viewer()) as $month) {
            $options[$month] = CarbonImmutable::createFromFormat('!Y-m', $month)->locale('fr')->translatedFormat('F Y');
        }

        return $options;
    }

    /**
     * Tableau du mois choisi (mois en cours par défaut ; un mois hors liste revient à celui-ci).
     *
     * @return array{
     *     title: string,
     *     tiles: list<array{label: string, value: string, tone: string|null}>,
     *     note: string|null,
     *     agencies: list<array{agency: string, departures: int, arrivals: int, kilometres: string, costs: string|null}>,
     *     shows_costs: bool,
     * }
     */
    public function board(): array
    {
        $options = $this->monthOptions();
        $month = array_key_exists((string) $this->month, $options) ? (string) $this->month : (string) array_key_first($options);
        $viewer = $this->viewer();
        $board = app(TransferMonthBoard::class)->for($month, $viewer);
        $total = $board['total'];

        $tiles = [
            ['label' => 'Transferts partis', 'value' => (string) $total['count'], 'tone' => null],
            ['label' => '▶ Encore en route', 'value' => (string) $total['in_transit'], 'tone' => $total['in_transit'] > 0 ? 'info' : null],
            ['label' => 'Kilomètres', 'value' => Format::km($total['kilometres']), 'tone' => null],
        ];

        if ($total['costs'] !== null) {
            $tiles[] = ['label' => 'Frais du trajet (HT)', 'value' => Format::money($total['costs']), 'tone' => null];
        }

        return [
            'title' => 'Transferts · '.$options[$month].' · '.($viewer->can(Permission::FleetManage->value) ? 'toutes agences' : 'vos agences'),
            'tiles' => $tiles,
            'note' => $total['planned'] > 0
                ? 'Kilomètres relevés à l’arrivée ; distance prévue pour '.($total['planned'] === 1 ? 'le transfert encore en route' : 'les '.$total['planned'].' transferts encore en route').'.'
                : null,
            'agencies' => array_map(fn (array $row): array => [
                'kilometres' => Format::km($row['kilometres']),
                'costs' => $row['costs'] === null ? null : Format::money($row['costs']),
            ] + $row, $board['agencies']),
            'shows_costs' => $board['shows_costs'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [VehicleResource::getUrl() => 'Parc', 'Transferts'];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('+ Demander un transfert'),
        ];
    }

    private function viewer(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : abort(403);
    }
}
