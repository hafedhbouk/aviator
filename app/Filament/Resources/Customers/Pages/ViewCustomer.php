<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Models\Customer;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Fiche client. Accès contrôlé par CustomerPolicy::view (D60) : refus en 404, journalisé.
 */
class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    public function getTitle(): string|Htmlable
    {
        /** @var Customer $record */
        $record = $this->getRecord();

        return $record->displayName();
    }

    /**
     * Aucun lien vers la liste des clients : c'est le carnet d'adresses, réservé au super
     * admin (RG-14) et livré au lot L5.
     *
     * @return array<string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }
}
