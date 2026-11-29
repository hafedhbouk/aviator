<?php

namespace App\Filament\Resources\Contracts\Pages;

use App\Enums\ContractStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Tables\StatusTabs;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ListContracts extends ListRecords
{
    protected static string $resource = ContractResource::class;

    public function getSubheading(): ?string
    {
        return 'Un contrat clôturé n’est plus modifiable : correction par avenant ou facture complémentaire (D-11).';
    }

    /**
     * Pastilles de BO-Contrat-Liste : Tous · Brouillons · En cours · En retard · Clôturés,
     * puis les statuts existants absents de la maquette (Restitué, Annulé, C4).
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = StatusTabs::make(ContractResource::getEloquentQuery(), 'status', [
            ContractStatus::Draft, ContractStatus::Active, ContractStatus::Closed,
            ContractStatus::Returned, ContractStatus::Cancelled,
        ]);

        $late = fn (Builder $query): Builder => $query->where('status', ContractStatus::Active->value)->where('ends_at', '<', Carbon::now());

        return [
            'all' => $tabs['all'],
            'draft' => $tabs['draft'],
            'active' => $tabs['active'],
            'late' => Tab::make('! Retour en retard')
                ->badge($late(ContractResource::getEloquentQuery())->count())
                ->modifyQueryUsing($late),
            'closed' => $tabs['closed'],
            'returned' => $tabs['returned'],
            'cancelled' => $tabs['cancelled'],
        ];
    }
}
