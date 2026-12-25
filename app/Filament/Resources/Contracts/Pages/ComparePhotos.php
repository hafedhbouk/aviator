<?php

declare(strict_types=1);

namespace App\Filament\Resources\Contracts\Pages;

use App\Domain\Rental\InspectionDelta;
use App\Domain\Rental\PhotoComparison;
use App\Filament\Resources\Contracts\ContractCards;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Contract;
use App\Models\InspectionPhoto;
use App\Support\Ui\Format;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Photos départ / retour d'un contrat, côte à côte par angle (avenant « Évolutions du parc »,
 * lot E4) : ouvert depuis la fiche du contrat et ses dossiers de dommage. Lecture seule ;
 * mêmes droits que la fiche du contrat ; photos servies par InspectionFileController.
 * Complément, lot C2 : curseur qui superpose les deux photos d'un angle (C2b), bandeau
 * kilométrage, carburant et dommages, départ contre retour (C2c, InspectionDelta).
 */
class ComparePhotos extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ContractResource::class;

    protected string $view = 'filament.contracts.photos';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        abort_unless(auth()->user()?->can('view', $this->record) ?? false, 403);
    }

    public function contract(): Contract
    {
        /** @var Contract $contract */
        $contract = $this->getRecord();

        return $contract->loadMissing('vehicle');
    }

    public function getTitle(): string|Htmlable
    {
        return 'Photos départ / retour · '.$this->contract()->number;
    }

    /**
     * Dossier photo imprimable (lot C2d) : mêmes droits que la page, contrôlés de nouveau par la route.
     *
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('photoFile')
                ->label('Dossier photo (PDF)')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn (): string => route('filament.admin.documents.photo-file', ['contract' => $this->contract()->id])),
        ];
    }

    /**
     * @return list<array{angle: string, departure: list<InspectionPhoto>, return: list<InspectionPhoto>}>
     */
    public function rows(): array
    {
        return app(PhotoComparison::class)->for($this->contract());
    }

    /**
     * Bandeau départ contre retour (lot C2c) : valeurs mises en forme, écart signé.
     *
     * @return list<array{label: string, value: string, variation: ?string}>
     */
    public function banner(): array
    {
        $delta = app(InspectionDelta::class)->for($this->contract());
        $fuel = fn (?int $eighths): string => $eighths === null ? '—' : (ContractCards::FUEL[$eighths] ?? '—');
        $signed = fn (int $value, string $text): string => ($value > 0 ? '+' : ($value < 0 ? '−' : '')).$text;
        $damages = $delta['damages'];

        return [
            [
                'label' => 'Kilométrage',
                'value' => Format::km($delta['mileage']['departure']).' → '.Format::km($delta['mileage']['return']),
                'variation' => $delta['mileage']['difference'] === null ? null : $signed($delta['mileage']['difference'], Format::km(abs($delta['mileage']['difference']))).' parcourus',
            ],
            [
                'label' => 'Carburant',
                'value' => $fuel($delta['fuel']['departure']).' → '.$fuel($delta['fuel']['return']),
                'variation' => $delta['fuel']['difference'] === null ? null : ($delta['fuel']['difference'] === 0 ? 'Même niveau' : $signed($delta['fuel']['difference'], abs($delta['fuel']['difference']).'/8')),
            ],
            [
                'label' => 'Dommages',
                'value' => ($damages['departure'] ?? '—').' → '.($damages['return'] ?? '—'),
                'variation' => $damages['new'] === null ? null : match ($damages['new']) {
                    0 => 'Aucun nouveau dommage',
                    1 => '1 nouveau dommage',
                    default => $damages['new'].' nouveaux dommages',
                },
            ],
        ];
    }

    public function photoUrl(InspectionPhoto $photo): string
    {
        return route('filament.admin.private-files.inspection-photo', ['photo' => $photo->id]);
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            ContractResource::getUrl() => 'Contrats',
            ContractResource::getUrl('view', ['record' => $this->contract()]) => $this->contract()->number,
            'Photos départ / retour',
        ];
    }
}
