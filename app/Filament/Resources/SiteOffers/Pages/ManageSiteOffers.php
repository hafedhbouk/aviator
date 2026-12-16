<?php

namespace App\Filament\Resources\SiteOffers\Pages;

use App\Filament\Resources\SiteOffers\SiteOfferResource;
use App\Models\SiteOffer;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSiteOffers extends ManageRecords
{
    protected static string $resource = SiteOfferResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->createAnother(false)->using(fn (array $data): SiteOffer => SiteOfferResource::save(null, $data)),
        ];
    }
}
