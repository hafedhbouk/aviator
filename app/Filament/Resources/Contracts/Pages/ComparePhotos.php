<?php

declare(strict_types=1);

namespace App\Filament\Resources\Contracts\Pages;

use App\Domain\Rental\PhotoComparison;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Contract;
use App\Models\InspectionPhoto;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Photos départ / retour d'un contrat, côte à côte par angle (avenant « Évolutions du parc »,
 * lot E4) : ouvert depuis la fiche du contrat et ses dossiers de dommage. Lecture seule ;
 * mêmes droits que la fiche du contrat ; photos servies par InspectionFileController.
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
     * @return list<array{angle: string, departure: list<InspectionPhoto>, return: list<InspectionPhoto>}>
     */
    public function rows(): array
    {
        return app(PhotoComparison::class)->for($this->contract());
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
